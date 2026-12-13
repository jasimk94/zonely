<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\CloudflareConnection;
use App\Services\Audit\AuditLogger;
use App\Services\Cloudflare\CloudflareConnectionService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class CloudflareController extends Controller
{
    public function __construct(private CloudflareConnectionService $service, private AuditLogger $audit) {}

    public function index(): View
    {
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

        return back()->with('success', "{$zones} zone(s) synced, {$imported} new domain(s) listed.");
    }

    public function addZone(Request $request, CloudflareConnection $connection): RedirectResponse
    {
        abort_unless(config('services.cloudflare.driver') === 'fake', 404);
        $data = $request->validate(['name' => 'required|string|max:253']);
        $this->service->addLocalZone($connection, app(\App\Services\Domains\DomainNameNormalizer::class)->domain($data['name']));
        $this->service->importDomains($connection, $request->user());

        return back()->with('success', 'Local zone added (fake DNS mode).');
    }

    public function destroy(CloudflareConnection $connection): RedirectResponse
    {
        if ($connection->zones()->whereHas('domains')->exists()) {
            return back()->withErrors(['general' => 'Detach domains from this connection\'s zones first.']);
        }
        $this->audit->log('cloudflare.connection_deleted', $connection, ['name' => $connection->name]);
        $connection->delete();

        return back()->with('success', 'Connection removed.');
    }
}
