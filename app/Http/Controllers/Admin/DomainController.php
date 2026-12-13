<?php

namespace App\Http\Controllers\Admin;

use App\Exceptions\ServiceException;
use App\Http\Controllers\Controller;
use App\Jobs\CheckMailDns;
use App\Jobs\PublishMailDnsRecords;
use App\Models\AuditLog;
use App\Models\CloudflareConnection;
use App\Models\CloudflareZone;
use App\Models\Domain;
use App\Models\Mailbox;
use App\Models\Plan;
use App\Models\Subdomain;
use App\Models\Tenant;
use App\Services\Audit\AuditLogger;
use App\Services\Cloudflare\CloudflareDomainManager;
use App\Services\Dns\TargetValidator;
use App\Services\Domains\DomainCapabilityService;
use App\Services\Domains\DomainHealthService;
use App\Services\Domains\DomainNameNormalizer;
use App\Services\Domains\DomainService;
use App\Services\Mail\BuiltInMail;
use App\Services\Mail\MailDomainService;
use App\Support\Background;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Domain inventory with independent Subdomain / Mail switches and bulk actions (spec §4). */
class DomainController extends Controller
{
    public function __construct(
        private DomainService $domains,
        private DomainCapabilityService $capabilities,
        private TargetValidator $targets,
    ) {}

    public function index(Request $request): View
    {
        Background::autoSync(); // keep domains in step with Cloudflare even without cron
        $q = Domain::query()->with(['capabilities', 'zone', 'tenant', 'owner', 'mailDomain'])
            ->withCount(['subdomains' => fn ($s) => $s->whereIn('status', Subdomain::COUNTED_STATUSES)])
            ->when($request->query('q'), fn ($q, $s) => $q->whereLike('name', '%'.addcslashes($s, '%_').'%'))
            ->when($request->query('status'), fn ($q, $s) => $q->where('status', $s))
            ->when($request->query('ownership'), fn ($q, $s) => $q->where('ownership', $s))
            ->when($request->query('service') === 'subdomain', fn ($q) => $q->whereHas('capabilities', fn ($c) => $c->where('subdomain_enabled', true)))
            ->when($request->query('service') === 'mail', fn ($q) => $q->whereHas('capabilities', fn ($c) => $c->where('mail_enabled', true)))
            ->when($request->query('service') === 'both', fn ($q) => $q->whereHas('capabilities', fn ($c) => $c->where('mail_enabled', true)->where('subdomain_enabled', true)))
            ->when($request->query('service') === 'none', fn ($q) => $q->whereHas('capabilities', fn ($c) => $c->where('mail_enabled', false)->where('subdomain_enabled', false)))
            ->orderBy('name');

        return view('admin.domains.index', ['domains' => $q->paginate(50)->withQueryString(), 'plans' => Plan::orderBy('sort_order')->get()]);
    }

    public function create(): View
    {
        return view('admin.domains.create', $this->formData());
    }

    public function store(Request $request, AuditLogger $audit): RedirectResponse
    {
        $data = $this->validated($request, true);
        // "Create in Cloudflare": add the zone directly in the chosen account when no zone was picked.
        $connectionId = $request->validate(['cloudflare_connection_id' => 'nullable|exists:cloudflare_connections,id'])['cloudflare_connection_id'] ?? null;
        if (empty($data['cloudflare_zone_id']) && $connectionId) {
            $name = app(DomainNameNormalizer::class)->domain($data['name']);
            $zone = app(CloudflareDomainManager::class)->ensureZone(CloudflareConnection::findOrFail($connectionId), $name, $request->user());
            $data['cloudflare_zone_id'] = $zone->id;
            $data['status'] ??= $zone->isActive() ? 'active' : 'pending';
        }
        $domain = $this->domains->restoreOrCreatePlatformDomain($data, $request->user());
        if (! empty($data['plan_ids'])) {
            $domain->plans()->sync($data['plan_ids']);
        }
        // Optional initial switches (both default OFF).
        $this->capabilities->update($domain, [
            'subdomain_enabled' => $request->boolean('subdomain_enabled'),
            'mail_enabled' => $request->boolean('mail_enabled'),
        ], [], $request->user());

        return redirect()->route('admin.domains.show', $domain)->with('success', "{$domain->name} added.");
    }

    public function show(Domain $domain, MailDomainService $mailDomains): View
    {
        $domain->load(['capabilities', 'zone.connection', 'mailDomain.provider', 'plans', 'tenant', 'owner', 'parentDomain']);

        return view('admin.domains.show', $this->formData() + [
            'domain' => $domain,
            'stats' => [
                'subdomains' => $domain->subdomains()->whereIn('status', Subdomain::COUNTED_STATUSES)->count(),
                'mailboxes' => $domain->mailDomain ? $domain->mailDomain->mailboxes()->whereIn('status', Mailbox::COUNTED_STATUSES)->count() : 0,
                'temp_inboxes' => $domain->mailDomain ? $domain->mailDomain->tempInboxes()->where('status', 'active')->count() : 0,
            ],
            'mailRecords' => $domain->mailDomain ? rescue(fn () => $mailDomains->requiredRecords($domain->mailDomain), [], false) : [],
            'verification' => $domain->verifications()->latest()->first(),
            'otherDomains' => Domain::where('id', '!=', $domain->id)->whereHas('capabilities', fn ($q) => $q->where('subdomain_enabled', true))->orderBy('name')->get(),
            'history' => AuditLog::with('actor')->where('target_type', 'Domain')->where('target_id', $domain->id)->latest('created_at')->limit(25)->get(),
        ]);
    }

    public function update(Request $request, Domain $domain): RedirectResponse
    {
        $data = $this->validated($request, false);
        $this->domains->updateSettings($domain, $data, $request->user());

        return back()->with('success', 'Domain settings saved.');
    }

    /** Independent switches. Turning one off applies the chosen retention policy and never touches the other. */
    public function capabilities(Request $request, Domain $domain): RedirectResponse
    {
        $data = $request->validate([
            'subdomain_off_policy' => 'nullable|in:'.implode(',', DomainCapabilityService::SUBDOMAIN_POLICIES),
            'mail_off_policy' => 'nullable|in:'.implode(',', DomainCapabilityService::MAIL_POLICIES),
            'migrate_to_domain_id' => 'nullable|integer',
        ]);
        $changes = [];
        foreach (['subdomain_enabled', 'mail_enabled', 'temp_mail_enabled', 'mailbox_enabled', 'forwarding_enabled'] as $flag) {
            if ($request->has($flag.'_present')) {
                $changes[$flag] = $request->boolean($flag);
            }
        }
        $summary = $this->capabilities->update($domain, $changes, $data, $request->user());
        $affected = collect($summary['affected'])->map(fn ($a, $k) => "{$a['count']} existing {$k} → {$a['policy']}")->implode('; ');

        return back()->with('success', 'Service switches saved.'.($affected ? ' '.$affected.'.' : ''));
    }

    public function pricing(Request $request, Domain $domain): RedirectResponse
    {
        $data = $request->validate([
            'domain_price_yearly' => 'nullable|numeric|min:0|max:1000000',
            'mailbox_price_yearly' => 'nullable|numeric|min:0|max:1000000',
        ]);
        $caps = $domain->capabilities;
        $before = $caps->only(['domain_price_yearly', 'mailbox_price_yearly']);
        $caps->update([
            'domain_price_yearly' => ($data['domain_price_yearly'] ?? null) !== null && (float) $data['domain_price_yearly'] > 0 ? number_format((float) $data['domain_price_yearly'], 2, '.', '') : '0.00',
            'mailbox_price_yearly' => ($data['mailbox_price_yearly'] ?? null) !== null && (float) $data['mailbox_price_yearly'] > 0 ? number_format((float) $data['mailbox_price_yearly'], 2, '.', '') : '0.00',
        ]);
        app(AuditLogger::class)->log('domain.pricing_updated', $domain, ['before' => $before, 'after' => $caps->only(['domain_price_yearly', 'mailbox_price_yearly'])]);

        return back()->with('success', 'Pricing saved. New registrations and renewals use these prices.');
    }

    public function bulkPreview(Request $request): View
    {
        $data = $this->validatedBulk($request);

        return view('admin.domains.bulk-confirm', [
            'preview' => $this->capabilities->previewBulk($data['domains'], $data['action']),
            'data' => $data,
            'plans' => Plan::whereIn('id', $data['plan_ids'] ?? [])->get(),
            'otherDomains' => Domain::whereHas('capabilities', fn ($q) => $q->where('subdomain_enabled', true))->whereNotIn('id', $data['domains'])->orderBy('name')->get(),
        ]);
    }

    /** The bulk pages are reached by POST only; opening them directly goes back to the list. */
    public function bulkRedirect(): RedirectResponse
    {
        session()->reflash(); // keep validation errors from the confirm step

        return redirect()->route('admin.domains')->with('warning', 'Select domains and a bulk action, then click Preview.');
    }

    public function bulk(Request $request): RedirectResponse
    {
        $data = $this->validatedBulk($request);
        $request->validate(['confirmed' => 'accepted']);
        $results = $this->capabilities->bulk($data['domains'], $data['action'], [
            'subdomain_off_policy' => $request->input('subdomain_off_policy'),
            'mail_off_policy' => $request->input('mail_off_policy'),
            'migrate_to_domain_id' => $request->input('migrate_to_domain_id'),
            'plan_ids' => $data['plan_ids'] ?? [],
        ], $request->user());

        return redirect()->route('admin.domains')->with('success', 'Bulk action applied to '.count($results).' domain(s).');
    }

    /** Attach the built-in mail server and (re)run the automatic Cloudflare mail setup. */
    public function setupMail(Request $request, Domain $domain): RedirectResponse
    {
        abort_unless($domain->capabilities?->mail_enabled, 422, 'Turn on Mail for this domain first.');
        $md = BuiltInMail::enableForDomain($domain, $request->user())->refresh();

        return back()->with($md->routing_status === 'failed' ? 'warning' : 'success', $md->routing_status === 'failed' ? 'Mail setup failed: '.$md->routing_error : 'Mail setup started.');
    }

    public function publishMailDns(Domain $domain): RedirectResponse
    {
        abort_unless($domain->mailDomain && $domain->zone, 404);
        Background::dispatch(new PublishMailDnsRecords($domain->mailDomain->id));

        return back()->with('success', 'Publishing provider DNS records through Cloudflare.');
    }

    public function checkMailDns(Domain $domain): RedirectResponse
    {
        abort_unless($domain->mailDomain, 404);
        Background::dispatch(new CheckMailDns($domain->mailDomain->id));

        return back()->with('success', 'Mail DNS check queued.');
    }

    public function verify(Request $request, Domain $domain): RedirectResponse
    {
        if ($request->boolean('manual')) {
            $request->validate(['reason' => 'required|string|max:255']);
            $domain->update(['verification_status' => 'verified', 'verified_at' => now()]);
            app(AuditLogger::class)->log('domain.verified_manually', $domain, ['reason' => $request->input('reason')]);

            return back()->with('success', 'Domain marked as verified.');
        }
        if (! $domain->verifications()->where('status', 'pending')->exists()) {
            $this->domains->startVerification($domain);
        }
        $ok = $this->domains->checkVerification($domain, $request->user());

        return back()->with($ok ? 'success' : 'warning', $ok ? 'Verified.' : 'Verification TXT not found.');
    }

    /** "Test domain": live checks of the zone, nameservers, Domain service and mail path. */
    public function test(Domain $domain, DomainHealthService $health): RedirectResponse
    {
        $result = $health->run($domain);
        $msg = ['ok' => 'Test passed: everything works.', 'warn' => 'Test finished with warnings. See the results below.', 'fail' => 'Test found problems. See the results below.'][$result['summary']];

        return back()->with($result['summary'] === 'ok' ? 'success' : 'warning', $msg);
    }

    /** Delete a domain directly after typing its name. Customers' services on it are suspended, not erased. */
    public function destroy(Request $request, Domain $domain, CloudflareDomainManager $manager): RedirectResponse
    {
        CloudflareDomainManager::assertConfirmed($request->input('confirm'), $domain->name);
        $impact = $manager->deleteDomain($domain, $request->boolean('delete_zone'), $request->user());

        return redirect()->route('admin.domains')->with('success', "{$domain->name} deleted"
            .($request->boolean('delete_zone') ? ' (and removed from Cloudflare)' : '')
            .". {$impact['subdomains']} domain(s) and {$impact['mailboxes']} email account(s) of customers were suspended.");
    }

    public function archive(Request $request, Domain $domain): RedirectResponse
    {
        $this->domains->updateSettings($domain, ['status' => 'archived'], $request->user());

        return back()->with('success', 'Domain archived. Existing resources were not deleted.');
    }

    private function formData(): array
    {
        return [
            'zones' => CloudflareZone::with('connection')->orderBy('name')->get(),
            'connections' => CloudflareConnection::where('status', 'active')->orderBy('name')->get(),
            'plans' => Plan::orderBy('sort_order')->get(),
            'tenants' => Tenant::orderBy('name')->get(),
        ];
    }

    private function validated(Request $request, bool $creating): array
    {
        $data = $request->validate([
            'name' => $creating ? 'required|string|max:253' : 'prohibited',
            'cloudflare_zone_id' => 'nullable|exists:cloudflare_zones,id',
            'tenant_id' => 'nullable|exists:tenants,id',
            'status' => 'nullable|in:'.implode(',', Domain::STATUSES),
            'customer_creation_enabled' => 'boolean',
            'max_subdomains' => 'nullable|integer|min:0',
            'max_mailboxes' => 'nullable|integer|min:0',
            'per_user_subdomain_limit' => 'nullable|integer|min:0',
            'per_user_mailbox_limit' => 'nullable|integer|min:0',
            'per_tenant_subdomain_limit' => 'nullable|integer|min:0',
            'per_tenant_mailbox_limit' => 'nullable|integer|min:0',
            'reserved_labels' => 'nullable|string|max:5000',
            'subdomain_record_type' => 'required|in:A,AAAA,CNAME',
            'subdomain_default_target' => 'nullable|string|max:253',
            'subdomain_proxied' => 'boolean',
            'subdomain_ttl' => 'required|integer|in:1,60,120,300,600,1800,3600,86400',
            'allow_custom_target' => 'boolean',
            'plan_ids' => 'nullable|array',
            'plan_ids.*' => 'integer|exists:plans,id',
            'tagline' => 'nullable|string|max:120',
            'notes' => 'nullable|string|max:2000',
        ]);
        foreach (['customer_creation_enabled', 'subdomain_proxied', 'allow_custom_target'] as $b) {
            $data[$b] = $request->boolean($b);
        }
        if (! empty($data['subdomain_default_target'])) {
            $data['subdomain_default_target'] = $this->targets->validate($data['subdomain_record_type'], $data['subdomain_default_target']);
        }
        $data['plan_ids'] = $data['plan_ids'] ?? [];

        return $data;
    }

    private function validatedBulk(Request $request): array
    {
        $data = $request->validate([
            'domains' => 'required|array|min:1', 'domains.*' => 'integer|exists:domains,id',
            'action' => 'required|in:'.implode(',', array_merge(array_keys(DomainCapabilityService::BULK_ACTIONS), ['pause', 'reactivate', 'assign_plans'])),
            'plan_ids' => 'nullable|array', 'plan_ids.*' => 'integer|exists:plans,id',
        ]);
        if ($data['action'] === 'assign_plans' && empty($data['plan_ids'])) {
            throw ServiceException::make('plans_required', 'Choose at least one plan to assign (or none for all plans).', 'plan_ids');
        }

        return $data;
    }
}
