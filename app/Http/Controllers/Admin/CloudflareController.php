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
            'connections' => CloudflareConnection::with(['zones' => fn ($q) => $q->withCount('domains')->orderBy('name')])->latest()->get(),
            'fake' => config('services.cloudflare.driver') === 'fake',
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => 'required|string|max:80',
            'account_id' => 'nullable|string|max:64|alpha_num',
            'api_token' => 'required|string|min:20|max:200',
        ]);
        $connection = CloudflareConnection::create($data + ['type' => 'platform', 'auth_type' => 'api_token']);
        $this->audit->log('cloudflare.connection_created', $connection, ['name' => $data['name']]);
        $ok = $this->service->verify($connection);

        return back()->with($ok ? 'success' : 'warning', $ok ? 'Connection verified. Sync zones to discover domains.' : 'Saved, but the token could not be verified: '.$connection->last_error);
    }

    public function verify(CloudflareConnection $connection): RedirectResponse
    {
        $ok = $this->service->verify($connection);

        return back()->with($ok ? 'success' : 'warning', $ok ? 'Token is valid.' : 'Token invalid: '.$connection->last_error);
    }

    public function sync(CloudflareConnection $connection): RedirectResponse
    {
        $count = $this->service->syncZones($connection);

        return back()->with('success', "{$count} zone(s) synced.");
    }

    public function addZone(Request $request, CloudflareConnection $connection): RedirectResponse
    {
        abort_unless(config('services.cloudflare.driver') === 'fake', 404);
        $data = $request->validate(['name' => 'required|string|max:253']);
        $this->service->addLocalZone($connection, app(\App\Services\Domains\DomainNameNormalizer::class)->domain($data['name']));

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
