<?php

namespace App\Http\Controllers\Customer;

use App\Exceptions\ServiceException;
use App\Http\Controllers\Controller;
use App\Jobs\VerifySubdomainDns;
use App\Models\AuditLog;
use App\Models\DnsRecord;
use App\Models\Domain;
use App\Models\Subdomain;
use App\Services\Customer\SubdomainDnsService;
use App\Services\Domains\DomainEligibilityService;
use App\Services\Plans\EntitlementService;
use App\Services\Subdomains\DomainLifecycleService;
use App\Services\Subdomains\LabelValidator;
use App\Services\Subdomains\SubdomainService;
use App\Services\Wallet\WalletService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Customer "Domain" section: search, create, list and manage names registered under
 * platform domains. Kept completely separate from the Mail section.
 */
class DomainController extends Controller
{
    public function __construct(
        private SubdomainService $service,
        private DomainLifecycleService $lifecycle,
        private DomainEligibilityService $eligibility,
        private EntitlementService $entitlements,
        private WalletService $wallet,
    ) {}

    /** "Domain": search a name across every domain the platform currently offers. */
    public function search(Request $request, LabelValidator $labels): View
    {
        $user = $request->user();
        $domains = $this->eligibility->subdomainDomains($user)->load('capabilities');
        $q = trim((string) $request->query('q', ''));
        $results = [];
        $error = null;
        if ($q !== '') {
            $q = strtolower(preg_replace('/\..*$/', '', $q)); // "name.example.com" -> "name"
            foreach ($domains as $d) {
                try {
                    $label = $labels->validate($q, $d);
                    $taken = Subdomain::withTrashed()->where('fqdn', $label.'.'.$d->name)->exists();
                    $results[] = ['domain' => $d, 'fqdn' => $label.'.'.$d->name, 'label' => $label, 'available' => ! $taken, 'reason' => $taken ? 'Already registered' : null, 'price' => DomainLifecycleService::yearlyPrice($d)];
                } catch (ServiceException $e) {
                    $error ??= $e->getMessage();
                    $results[] = ['domain' => $d, 'fqdn' => $q.'.'.$d->name, 'label' => $q, 'available' => false, 'reason' => $e->getMessage(), 'price' => DomainLifecycleService::yearlyPrice($d)];
                }
            }
        }

        return view('customer.domains.search', ['domains' => $domains, 'q' => $q, 'results' => $results, 'error' => $error]);
    }

    public function index(Request $request): View
    {
        $user = $request->user();
        $domains = Subdomain::ownedBy($user)->with('domain')
            ->when($request->query('q'), fn ($q, $s) => $q->whereLike('fqdn', '%'.addcslashes($s, '%_').'%'))
            ->when($request->query('status'), function ($q, $s) {
                return $s === 'inactive' ? $q->where('status', '!=', 'active') : $q->where('status', $s);
            })
            ->orderBy(in_array($request->query('sort'), ['fqdn', 'created_at', 'expires_at'], true) ? $request->query('sort') : 'created_at', $request->query('dir') === 'asc' ? 'asc' : 'desc')
            ->paginate(20)->withQueryString();

        return view('customer.domains.index', [
            'items' => $domains,
        ]);
    }

    public function create(Request $request): View|RedirectResponse
    {
        $user = $request->user();
        // Search first: the name must be checked for availability before the registration form.
        if (! $request->filled('label') || ! $request->filled('domain')) {
            return redirect()->route('dashboard.domains.search', array_filter(['q' => $request->query('label')]))
                ->with('info', 'Search for the name you want first, then click Register on an available result.');
        }

        $available = $this->eligibility->subdomainDomains($user)->load('capabilities');

        return view('customer.domains.create', [
            'domains' => $available,
            'selected' => $request->query('domain'),
            'label' => $request->query('label'),
            'customTargetPlan' => $available->contains(fn ($d) => (bool) $d->allow_custom_target),
            'balance' => $this->wallet->balance($user),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'domain' => 'required|string',
            'label' => 'required|string|max:63',
            'years' => 'nullable|integer|min:1|max:5',
            'record_type' => 'nullable|in:A,AAAA,CNAME',
            'target' => 'nullable|string|max:253',
            'idempotency_key' => 'nullable|string|max:64',
        ]);
        $domain = Domain::where('public_id', $data['domain'])->first()
            ?? throw ServiceException::make('domain_not_found', 'Choose an available domain extension.', 'domain');
        $item = $this->service->create($request->user(), $domain, $data['label'], $data['record_type'] ?? null, $data['target'] ?? null, $data['idempotency_key'] ?? null, (int) ($data['years'] ?? 1));

        return redirect()->route('dashboard.domains.show', $item)->with('success', "{$item->fqdn} is registered and being set up.");
    }

    public function show(Request $request, Subdomain $subdomain): View
    {
        $this->authorize('view', $subdomain);
        $user = $request->user();
        $subdomain->load('domain.capabilities', 'domain.zone');
        $tab = in_array($request->query('tab'), ['overview', 'dns', 'nameservers', 'configuration', 'renewal', 'activity'], true) ? $request->query('tab') : 'overview';

        return view('customer.domains.show', [
            'item' => $subdomain,
            'tab' => $tab,
            'records' => DnsRecord::where('subdomain_id', $subdomain->id)->whereIn('purpose', ['custom', 'subdomain'])->where('status', '!=', 'deleted')->orderBy('purpose', 'desc')->orderBy('name')->get(),
            'canManageDns' => $subdomain->status === 'active' && $subdomain->domain->subdomainEnabled() && $subdomain->nameserver_mode !== 'custom',
            'dnsPlan' => true,
            'canCustomTarget' => \App\Services\Subdomains\SubdomainService::customTargetAllowed($subdomain->domain),
            'serviceOn' => $subdomain->domain->subdomainEnabled(),
            'yearlyPrice' => DomainLifecycleService::yearlyPrice($subdomain->domain),
            'balance' => $this->wallet->balance($user),
            'history' => AuditLog::where('target_type', 'Subdomain')->where('target_id', $subdomain->id)->latest('created_at')->limit(50)->get(),
            'platformNameservers' => $subdomain->domain->zone?->name_servers ?? [],
        ]);
    }

    public function update(Request $request, Subdomain $subdomain): RedirectResponse
    {
        $this->authorize('update', $subdomain);
        $data = $request->validate(['record_type' => 'nullable|in:A,AAAA,CNAME', 'target' => 'required|string|max:253']);
        $this->service->updateTarget($request->user(), $subdomain, $data['record_type'] ?? null, $data['target']);

        return back()->with('success', 'Settings saved. DNS is being updated.');
    }

    public function renew(Request $request, Subdomain $subdomain): RedirectResponse
    {
        $this->authorize('update', $subdomain);
        $data = $request->validate(['years' => 'required|integer|min:1|max:5', 'idempotency_key' => 'nullable|string|max:64']);
        $item = $this->lifecycle->renew($request->user(), $subdomain, (int) $data['years'], $data['idempotency_key'] ?? null);

        return back()->with('success', "{$item->fqdn} renewed until {$item->expires_at->toFormattedDateString()}.");
    }

    public function autoRenew(Request $request, Subdomain $subdomain): RedirectResponse
    {
        $this->authorize('update', $subdomain);
        $on = $request->boolean('auto_renew');
        $this->lifecycle->setAutoRenew($request->user(), $subdomain, $on);

        return back()->with('success', 'Auto-renew turned '.($on ? 'on' : 'off').'.');
    }

    public function nameservers(Request $request, Subdomain $subdomain): RedirectResponse
    {
        $this->authorize('update', $subdomain);
        $data = $request->validate(['mode' => 'required|in:platform,custom', 'nameservers' => 'array|max:6', 'nameservers.*' => 'nullable|string|max:253', 'confirm' => 'nullable|accepted']);
        if ($data['mode'] === 'custom' && empty($data['confirm'])) {
            throw ServiceException::make('confirm_required', 'Using custom nameservers removes the DNS records managed here. Tick the confirmation box to continue.', 'confirm');
        }
        $this->lifecycle->setNameservers($request->user(), $subdomain, $data['mode'] === 'custom' ? array_values($data['nameservers'] ?? []) : null);

        return back()->with('success', $data['mode'] === 'custom' ? 'Custom nameservers are being applied.' : 'Switching back to platform DNS.');
    }

    public function retry(Request $request, Subdomain $subdomain): RedirectResponse
    {
        $this->authorize('update', $subdomain);
        $this->service->retry($request->user(), $subdomain);

        return back()->with('success', 'Setup retried.');
    }

    public function verify(Request $request, Subdomain $subdomain): RedirectResponse
    {
        $this->authorize('view', $subdomain);
        VerifySubdomainDns::dispatch($subdomain->id, 6);

        return back()->with('success', 'DNS check queued. Refresh in a moment.');
    }

    public function suspend(Request $request, Subdomain $subdomain): RedirectResponse
    {
        $this->authorize('update', $subdomain);
        $this->service->suspend($request->user(), $subdomain, 'Suspended by owner');

        return back()->with('success', 'Domain paused. Its DNS records have been withdrawn.');
    }

    public function resume(Request $request, Subdomain $subdomain): RedirectResponse
    {
        $this->authorize('update', $subdomain);
        if ($subdomain->status === 'suspended' && ! str_starts_with((string) $subdomain->last_error, 'Suspended by owner') && ! $request->user()->isStaff()) {
            throw ServiceException::make('admin_suspended', 'This domain was suspended by an administrator. Contact support.', 'general', 403);
        }
        $this->service->resume($request->user(), $subdomain);

        return back()->with('success', 'Domain resumed.');
    }

    public function destroy(Request $request, Subdomain $subdomain): RedirectResponse
    {
        $this->authorize('delete', $subdomain);
        $request->validate(['confirm_name' => 'required|in:'.$subdomain->fqdn], ['confirm_name.in' => 'Type the full domain name to confirm.']);
        $this->service->delete($request->user(), $subdomain);

        return redirect()->route('dashboard.domains')->with('success', "{$subdomain->fqdn} is being deleted.");
    }

    public function storeRecord(Request $request, Subdomain $subdomain, SubdomainDnsService $dns): RedirectResponse
    {
        $this->authorize('update', $subdomain);
        $dns->add($request->user(), $subdomain, $this->recordData($request, true));

        return back()->with('success', 'DNS record added.');
    }

    public function updateRecord(Request $request, Subdomain $subdomain, DnsRecord $record, SubdomainDnsService $dns): RedirectResponse
    {
        $this->authorize('update', $subdomain);
        abort_unless($record->subdomain_id === $subdomain->id && $record->purpose === 'custom', 404);
        $dns->update($request->user(), $subdomain, $record, $this->recordData($request, false));

        return back()->with('success', 'DNS record updated.');
    }

    public function destroyRecord(Request $request, Subdomain $subdomain, DnsRecord $record, SubdomainDnsService $dns): RedirectResponse
    {
        $this->authorize('update', $subdomain);
        abort_unless($record->subdomain_id === $subdomain->id && $record->purpose === 'custom', 404);
        $dns->remove($request->user(), $subdomain, $record, (bool) $request->boolean('confirm_critical'));

        return back()->with('success', 'DNS record deleted.');
    }

    private function recordData(Request $request, bool $new): array
    {
        return $request->validate(array_filter([
            'type' => $new ? 'required|in:'.implode(',', config('platform.subdomain.customer_dns_record_types')) : null,
            'name' => $new ? 'nullable|string|max:63' : null,
            'content' => 'required|string|max:2048',
            'ttl' => 'nullable|integer|in:1,60,300,600,1800,3600,86400',
            'priority' => 'nullable|integer|min:0|max:65535',
            'confirm_critical' => 'nullable|boolean',
        ]));
    }
}
