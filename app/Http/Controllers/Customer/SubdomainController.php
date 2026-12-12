<?php

namespace App\Http\Controllers\Customer;

use App\Exceptions\ServiceException;
use App\Http\Controllers\Controller;
use App\Jobs\VerifySubdomainDns;
use App\Models\DnsRecord;
use App\Models\Domain;
use App\Models\Subdomain;
use App\Services\Customer\SubdomainDnsService;
use App\Services\Domains\DomainEligibilityService;
use App\Services\Plans\EntitlementService;
use App\Services\Subdomains\SubdomainService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Subdomain product section — never mixed with Mail (spec §3.2, §14). */
class SubdomainController extends Controller
{
    public function __construct(
        private SubdomainService $service,
        private DomainEligibilityService $eligibility,
        private EntitlementService $entitlements,
    ) {}

    public function index(Request $request): View
    {
        $user = $request->user();
        $subdomains = Subdomain::visibleTo($user)->with('domain')
            ->when($request->query('q'), fn ($q, $s) => $q->where('fqdn', 'ilike', '%'.addcslashes($s, '%_').'%'))
            ->when($request->query('status'), fn ($q, $s) => $q->where('status', $s))
            ->when($request->query('domain'), fn ($q, $d) => $q->whereHas('domain', fn ($dq) => $dq->where('public_id', $d)))
            ->orderBy(in_array($request->query('sort'), ['fqdn', 'created_at', 'status'], true) ? $request->query('sort') : 'created_at', $request->query('dir') === 'asc' ? 'asc' : 'desc')
            ->paginate(20)->withQueryString();

        return view('customer.subdomains.index', [
            'subdomains' => $subdomains,
            'limit' => $this->entitlements->limit($user, 'subdomain.max'),
            'used' => $this->entitlements->usage($user, 'subdomain.max'),
            'enabled' => $this->entitlements->allows($user, 'subdomain.enabled'),
        ]);
    }

    public function domains(Request $request): View
    {
        return view('customer.subdomains.domains', ['domains' => $this->eligibility->subdomainDomains($request->user())]);
    }

    public function create(Request $request): View
    {
        $user = $request->user();

        return view('customer.subdomains.create', [
            'domains' => $this->eligibility->subdomainDomains($user),
            'selected' => $request->query('domain'),
            'customTargetPlan' => $this->entitlements->allows($user, 'subdomain.custom_target'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'domain' => 'required|string',
            'label' => 'required|string|max:63',
            'record_type' => 'nullable|in:A,AAAA,CNAME',
            'target' => 'nullable|string|max:253',
            'idempotency_key' => 'nullable|string|max:64',
        ]);
        $domain = Domain::where('public_id', $data['domain'])->first()
            ?? throw ServiceException::make('domain_not_found', 'Choose an available parent domain.', 'domain');
        $subdomain = $this->service->create($request->user(), $domain, $data['label'], $data['record_type'] ?? null, $data['target'] ?? null, $data['idempotency_key'] ?? null);

        return redirect()->route('dashboard.subdomains.show', $subdomain)->with('success', "{$subdomain->fqdn} is being provisioned.");
    }

    public function show(Request $request, Subdomain $subdomain): View
    {
        $this->authorize('view', $subdomain);
        $user = $request->user();
        $subdomain->load('domain.capabilities');

        return view('customer.subdomains.show', [
            'subdomain' => $subdomain,
            'records' => DnsRecord::where('subdomain_id', $subdomain->id)->where('purpose', 'custom')->where('status', '!=', 'deleted')->orderBy('name')->get(),
            'canManageDns' => $this->entitlements->allows($user, 'dns.manage') && $subdomain->status === 'active' && $subdomain->domain->subdomainEnabled(),
            'canCustomTarget' => $subdomain->domain->allow_custom_target && $this->entitlements->allows($user, 'subdomain.custom_target'),
            'history' => \App\Models\AuditLog::where('target_type', 'Subdomain')->where('target_id', $subdomain->id)->latest('created_at')->limit(20)->get(),
        ]);
    }

    public function update(Request $request, Subdomain $subdomain): RedirectResponse
    {
        $this->authorize('update', $subdomain);
        $data = $request->validate(['record_type' => 'nullable|in:A,AAAA,CNAME', 'target' => 'required|string|max:253']);
        $this->service->updateTarget($request->user(), $subdomain, $data['record_type'] ?? null, $data['target']);

        return back()->with('success', 'Target updated. DNS is being updated.');
    }

    public function retry(Request $request, Subdomain $subdomain): RedirectResponse
    {
        $this->authorize('update', $subdomain);
        $this->service->retry($request->user(), $subdomain);

        return back()->with('success', 'Provisioning retried.');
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

        return back()->with('success', 'Subdomain suspended. Its DNS record has been removed.');
    }

    public function resume(Request $request, Subdomain $subdomain): RedirectResponse
    {
        $this->authorize('update', $subdomain);
        if ($subdomain->status === 'suspended' && str_starts_with((string) $subdomain->last_error, 'Suspended by owner') === false && ! $request->user()->isStaff()) {
            throw ServiceException::make('admin_suspended', 'This subdomain was suspended by an administrator. Contact support.', 'general', 403);
        }
        $this->service->resume($request->user(), $subdomain);

        return back()->with('success', 'Subdomain resumed.');
    }

    public function destroy(Request $request, Subdomain $subdomain): RedirectResponse
    {
        $this->authorize('delete', $subdomain);
        $this->service->delete($request->user(), $subdomain);

        return redirect()->route('dashboard.subdomains')->with('success', "{$subdomain->fqdn} is being deleted.");
    }

    public function storeRecord(Request $request, Subdomain $subdomain, SubdomainDnsService $dns): RedirectResponse
    {
        $this->authorize('update', $subdomain);
        $data = $request->validate([
            'type' => 'required|in:'.implode(',', config('platform.subdomain.customer_dns_record_types')),
            'name' => 'nullable|string|max:63',
            'content' => 'required|string|max:2048',
            'ttl' => 'nullable|integer|in:1,60,300,600,1800,3600,86400',
            'priority' => 'nullable|integer|min:0|max:65535',
            'confirm_critical' => 'nullable|boolean',
        ]);
        $dns->add($request->user(), $subdomain, $data);

        return back()->with('success', 'DNS record added.');
    }

    public function destroyRecord(Request $request, Subdomain $subdomain, DnsRecord $record, SubdomainDnsService $dns): RedirectResponse
    {
        $this->authorize('update', $subdomain);
        abort_unless($record->subdomain_id === $subdomain->id && $record->purpose === 'custom', 404);
        $dns->remove($request->user(), $subdomain, $record, (bool) $request->boolean('confirm_critical'));

        return back()->with('success', 'DNS record deleted.');
    }
}
