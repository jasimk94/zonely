<?php

namespace App\Http\Controllers\Customer;

use App\Exceptions\ServiceException;
use App\Http\Controllers\Controller;
use App\Models\CloudflareConnection;
use App\Models\CloudflareZone;
use App\Models\Domain;
use App\Services\Audit\AuditLogger;
use App\Services\Cloudflare\CloudflareConnectionService;
use App\Services\Domains\DomainService;
use App\Services\Plans\EntitlementService;
use App\Services\Registrar\RegistrarInterface;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Customer-owned domains (spec §8): TXT ownership verification, manual or Cloudflare DNS mode. */
class CustomerDomainController extends Controller
{
    public function __construct(private DomainService $domains) {}

    public function index(Request $request, EntitlementService $entitlements): View
    {
        $user = $request->user();

        return view('customer.domains.index', [
            'domains' => Domain::where('owner_user_id', $user->id)->with('capabilities', 'zone')->latest()->get(),
            'connections' => CloudflareConnection::where('user_id', $user->id)->withCount('zones')->get(),
            'limit' => $entitlements->limit($user, 'mail_domain.custom_max'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate(['name' => 'required|string|max:253', 'zone' => 'nullable|integer']);
        $zone = null;
        if (! empty($data['zone'])) {
            $zone = CloudflareZone::whereKey($data['zone'])->whereHas('connection', fn ($q) => $q->where('user_id', $request->user()->id))->first()
                ?? throw ServiceException::make('zone_not_found', 'Choose a zone from your Cloudflare connection.', 'zone');
        }
        $domain = $this->domains->addCustomerDomain($request->user(), $data['name'], $zone ? 'cloudflare' : 'manual', $zone);

        return redirect()->route('dashboard.domains.show', $domain)->with('success', 'Domain added. Add the TXT record below to verify ownership.');
    }

    public function show(Request $request, Domain $domain, RegistrarInterface $registrar): View
    {
        $this->own($request, $domain);
        $domain->load('capabilities', 'zone', 'mailDomain.provider');

        return view('customer.domains.show', [
            'domain' => $domain,
            'verification' => $domain->verifications()->latest()->first(),
            'currentNameservers' => rescue(fn () => $registrar->getNameservers($domain->name), [], false),
            'registrarConnected' => $registrar->isAvailable(),
        ]);
    }

    public function verify(Request $request, Domain $domain): RedirectResponse
    {
        $this->own($request, $domain);
        $ok = $this->domains->checkVerification($domain, $request->user());

        return back()->with($ok ? 'success' : 'warning', $ok ? 'Domain verified.' : 'TXT record not found yet. DNS changes can take time to propagate.');
    }

    public function regenerate(Request $request, Domain $domain): RedirectResponse
    {
        $this->own($request, $domain);
        abort_if($domain->isVerified(), 409);
        $this->domains->startVerification($domain);

        return back()->with('success', 'A new verification token was generated.');
    }

    public function destroy(Request $request, Domain $domain, AuditLogger $audit): RedirectResponse
    {
        $this->own($request, $domain);
        if ($domain->subdomains()->exists() || $domain->mailDomain?->mailboxes()->exists()) {
            throw ServiceException::make('domain_in_use', 'Delete the subdomains and mailboxes on this domain first.', 'general', 409);
        }
        $audit->log('domain.customer_removed', $domain, ['name' => $domain->name], $request->user());
        $domain->forceDelete();

        return redirect()->route('dashboard.domains')->with('success', 'Domain removed.');
    }

    /** Customer-authorized Cloudflare connection with a scoped API token (never the global key). */
    public function connectCloudflare(Request $request, CloudflareConnectionService $service, AuditLogger $audit): RedirectResponse
    {
        $data = $request->validate([
            'name' => 'required|string|max:80',
            'api_token' => 'required|string|min:20|max:200',
            'account_id' => 'nullable|string|max:64|alpha_num',
        ]);
        $connection = CloudflareConnection::create([
            'user_id' => $request->user()->id, 'tenant_id' => $request->user()->tenant_id, 'name' => $data['name'], 'type' => 'customer',
            'auth_type' => 'api_token', 'account_id' => $data['account_id'] ?? null, 'api_token' => $data['api_token'],
        ]);
        $audit->log('cloudflare.customer_connected', $connection, ['name' => $data['name']], $request->user());
        if (! $service->verify($connection)) {
            return back()->withErrors(['api_token' => $connection->last_error ?? 'Token verification failed.']);
        }
        $count = $service->syncZones($connection);

        return back()->with('success', "Cloudflare connected. {$count} zone(s) found.");
    }

    private function own(Request $request, Domain $domain): void
    {
        abort_unless($domain->ownership === 'customer' && $domain->owner_user_id === $request->user()->id, 404);
    }
}
