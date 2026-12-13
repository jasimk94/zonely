<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\CloudflareConnection;
use App\Models\Domain;
use App\Services\Audit\AuditLogger;
use App\Services\Cloudflare\CloudflareConnectionService;
use App\Services\Cloudflare\CloudflareDomainManager;
use App\Services\Domains\DomainCapabilityService;
use App\Services\Domains\DomainNameNormalizer;
use App\Services\Domains\DomainService;
use App\Support\Background;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class CloudflareController extends Controller
{
    public function __construct(private CloudflareConnectionService $service, private AuditLogger $audit) {}

    public function index(): View
    {
        Background::autoSync(); // keep domains in step with Cloudflare even without cron

        return view('admin.cloudflare.index', [
            'connections' => CloudflareConnection::with(['zones' => fn ($q) => $q->with('domains:id,cloudflare_zone_id,name,public_id,status')->orderBy('name')])->latest()->get(),
            'fake' => config('services.cloudflare.driver') === 'fake',
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => 'nullable|string|max:80',
            'api_token' => 'required|string|min:20|max:200',
        ]);
        [$connection, $ok, $zones, $imported] = $this->service->connect($data['api_token'], $data['name'] ?? null, $request->user());
        if (! $ok) {
            return back()->with('warning', 'Saved, but Cloudflare did not accept the token: '.$connection->last_error.' Check the token and click Verify.');
        }

        return redirect()->route('admin.domains')->with('success', "Cloudflare connected. {$zones} zone(s) found, {$imported} new domain(s) listed. Turn on Domain or Mail service for the ones you want to sell.");
    }

    public function verify(CloudflareConnection $connection): RedirectResponse
    {
        $ok = $this->service->verify($connection);

        return back()->with($ok ? 'success' : 'warning', $ok ? 'Token is valid.' : 'Token invalid: '.$connection->last_error);
    }

    public function sync(CloudflareConnection $connection): RedirectResponse
    {
        [$zones, $imported] = $this->service->syncAndImport($connection, request()->user());
        [$checked, $repaired] = \App\Support\Background::verifyDnsRecords();

        return back()->with('success', "{$zones} zone(s) synced, {$imported} new domain(s) listed. Checked {$checked} customer domain(s) in Cloudflare; {$repaired} missing record(s) are being added again.");
    }

    public function addZone(Request $request, CloudflareConnection $connection): RedirectResponse
    {
        abort_unless(config('services.cloudflare.driver') === 'fake', 404);
        $data = $request->validate(['name' => 'required|string|max:253']);
        $this->service->addLocalZone($connection, app(DomainNameNormalizer::class)->domain($data['name']));
        $this->service->importDomains($connection, $request->user());

        return back()->with('success', 'Local zone added (fake DNS mode).');
    }

    /** Delete a connection directly after typing DELETE. Its domains stay, unlinked from Cloudflare. */
    public function destroy(Request $request, CloudflareConnection $connection, CloudflareDomainManager $manager): RedirectResponse
    {
        CloudflareDomainManager::assertConfirmed($request->input('confirm'), 'DELETE');
        $unlinked = $manager->deleteConnection($connection, $request->user());

        return redirect()->route('admin.cloudflare')->with('success', "Connection removed. {$unlinked} domain(s) stay on the platform without a Cloudflare zone; nothing was deleted at Cloudflare.");
    }

    /** Add a domain directly: creates the zone in Cloudflare, lists it, and optionally turns services on. */
    public function addDomain(Request $request, CloudflareConnection $connection, CloudflareDomainManager $manager, DomainService $domains, DomainCapabilityService $caps): RedirectResponse
    {
        $data = $request->validate(['name' => 'required|string|max:253', 'subdomain_enabled' => 'boolean', 'mail_enabled' => 'boolean']);
        $name = app(DomainNameNormalizer::class)->domain($data['name']);
        $zone = $manager->ensureZone($connection, $name, $request->user());
        $domain = Domain::where('name', $zone->name)->first()
            ?? $domains->restoreOrCreatePlatformDomain(['name' => $zone->name, 'cloudflare_zone_id' => $zone->id, 'status' => $zone->isActive() ? 'active' : 'pending'], $request->user());
        if (! $domain->cloudflare_zone_id) {
            $domains->updateSettings($domain, ['cloudflare_zone_id' => $zone->id], $request->user());
        }
        $caps->update($domain->refresh(), array_filter([
            'subdomain_enabled' => $request->boolean('subdomain_enabled') ?: null,
            'mail_enabled' => $request->boolean('mail_enabled') ?: null,
        ]), [], $request->user());

        $ns = implode(', ', $zone->name_servers ?? []);

        return redirect()->route('admin.domains.show', $domain)->with('success', $zone->isActive()
            ? "{$domain->name} added and active in Cloudflare."
            : "{$domain->name} added to Cloudflare. Set its nameservers at the registrar to: {$ns}");
    }

    /** Real Cloudflare or test simulator; real mode syncs at once so real zones and nameservers replace test ones. */
    public function mode(Request $request): RedirectResponse
    {
        $data = $request->validate(['mode' => 'required|in:real,test']);
        \App\Services\Cloudflare\CloudflareSettings::setMode($data['mode']);
        // Old test results (e.g. simulated nameservers) no longer apply.
        Domain::pluck('id')->each(fn ($id) => \Illuminate\Support\Facades\Cache::forget('domain-health:'.$id));
        $this->audit->log('cloudflare.mode_changed', null, ['mode' => $data['mode']]);
        if ($data['mode'] === 'test') {
            return back()->with('warning', 'Test mode on: nothing is sent to Cloudflare.');
        }
        $synced = 0;
        $errors = [];
        foreach (CloudflareConnection::all() as $connection) {
            try {
                [$zones] = $this->service->syncAndImport($connection, $request->user());
                $synced += $zones;
            } catch (\App\Exceptions\ProviderException $e) {
                $connection->update(['last_error' => $e->safeMessage]);
                $errors[] = $connection->name.': '.$e->safeMessage;
            }
        }

        return back()->with($errors ? 'warning' : 'success', 'Real Cloudflare mode on. '.$synced.' zone(s) loaded from Cloudflare with their real nameservers.'.($errors ? ' Problems: '.implode(' ', $errors) : ''));
    }

    /** Shows which token permissions work, probing one zone of this connection. */
    public function permissions(CloudflareConnection $connection): RedirectResponse
    {
        if (config('services.cloudflare.driver') === 'fake') {
            return back()->with('warning', 'Test mode: switch to Real Cloudflare to check the token.');
        }
        // Prefer a zone where a customer domain failed, else any active real zone.
        $failedZoneIds = \App\Models\Domain::whereIn('id', \App\Models\Subdomain::where('status', 'failed')->select('domain_id'))->pluck('cloudflare_zone_id');
        $zones = $connection->zones()->where('zone_id', 'not like', 'local-%');
        $zone = (clone $zones)->whereIn('id', $failedZoneIds)->first() ?? $zones->orderByRaw("case when status = 'active' then 0 else 1 end")->orderBy('name')->first();
        $client = app(\App\Services\Dns\DnsProviderFactory::class)->client($connection);

        return back()->with('cf_permissions', [
            'connection' => $connection->id,
            'zone' => $zone?->name,
            'checks' => $client->checkPermissions($zone?->zone_id, $zone?->name),
        ]);
    }

    /** Replace the API token (e.g. one with more permissions), then sync and retry everything that failed. */
    public function updateToken(Request $request, CloudflareConnection $connection): RedirectResponse
    {
        $data = $request->validate(['api_token' => 'required|string|min:20|max:255']);
        $connection->update(['api_token' => trim($data['api_token']), 'status' => 'pending', 'last_error' => null]);
        $this->audit->log('cloudflare.token_replaced', $connection);
        if (! $this->service->verify($connection)) {
            return back()->withErrors(['api_token' => 'Cloudflare did not accept the new token: '.$connection->last_error]);
        }
        try {
            [$zones] = $this->service->syncAndImport($connection, $request->user());
        } catch (\App\Exceptions\ProviderException $e) {
            return back()->with('warning', 'Token saved, but syncing failed: '.$e->safeMessage);
        }
        $retried = Background::retryFailed();

        return back()->with('success', "Token replaced. {$zones} zone(s) synced; setup started again for {$retried} failed item(s).");
    }

    /** Retry every failed customer domain and mail setup (after fixing the token). */
    public function retryFailed(): RedirectResponse
    {
        return back()->with('success', 'Setup started again for '.Background::retryFailed().' failed item(s).');
    }
}
