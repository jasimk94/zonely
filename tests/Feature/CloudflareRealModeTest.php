<?php

namespace Tests\Feature;

use App\Models\CloudflareConnection;
use App\Models\CloudflareZone;
use App\Models\Domain;
use App\Services\Cloudflare\CloudflareSettings;
use App\Services\Domains\DomainHealthService;
use App\Services\Domains\DomainService;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** Switching from test mode to real Cloudflare replaces simulated zones and nameservers with the real ones. */
class CloudflareRealModeTest extends TestCase
{
    private const API = 'https://api.cloudflare.com/client/v4';

    public function test_switching_to_real_mode_replaces_test_zone_with_real_nameservers(): void
    {
        $c = CloudflareConnection::create(['name' => 'Main', 'type' => 'platform', 'auth_type' => 'api_token', 'api_token' => 'real-token', 'account_id' => 'acc1', 'status' => 'active']);
        $test = CloudflareZone::create(['cloudflare_connection_id' => $c->id, 'zone_id' => 'local-abc', 'name' => 'mine.com', 'status' => 'active', 'name_servers' => ['ada.ns.cloudflare.com', 'bob.ns.cloudflare.com']]);
        $domain = app(DomainService::class)->createPlatformDomain(['name' => 'mine.com', 'cloudflare_zone_id' => $test->id, 'status' => 'active'], $this->admin());

        $this->actingAs($this->admin())->get(route('admin.cloudflare'))->assertSee('Switch to Real Cloudflare');
        $this->actingAs($this->admin())->get(route('admin.domains.show', $domain))->assertSee('test-mode');

        Http::fake([self::API.'/zones*' => Http::response(['success' => true, 'errors' => [], 'result' => [
            ['id' => 'real-zone', 'name' => 'mine.com', 'status' => 'active', 'name_servers' => ['kim.ns.cloudflare.com', 'lee.ns.cloudflare.com'], 'account' => ['id' => 'acc1']],
        ], 'result_info' => ['total_pages' => 1]])]);
        $this->actingAs($this->admin())->put(route('admin.cloudflare.mode'), ['mode' => 'real'])->assertSessionHas('success');

        $this->assertSame('real', CloudflareSettings::mode());
        $this->assertSame('cloudflare', config('services.cloudflare.driver'));
        $zone = Domain::find($domain->id)->zone;
        $this->assertSame('real-zone', $zone->zone_id);
        $this->assertSame(['kim.ns.cloudflare.com', 'lee.ns.cloudflare.com'], $zone->name_servers);
        $this->assertNull(CloudflareZone::find($test->id), 'test zone removed');
        $this->actingAs($this->admin())->get(route('admin.cloudflare'))->assertSee('Real mode');
    }

    public function test_domain_test_in_test_mode_says_nameservers_are_simulated(): void
    {
        $c = CloudflareConnection::create(['name' => 'Main', 'type' => 'platform', 'auth_type' => 'api_token', 'api_token' => 'x', 'status' => 'active']);
        $zone = CloudflareZone::create(['cloudflare_connection_id' => $c->id, 'zone_id' => 'local-x', 'name' => 'sim.com', 'status' => 'active', 'name_servers' => ['ada.ns.cloudflare.com']]);
        $domain = app(DomainService::class)->createPlatformDomain(['name' => 'sim.com', 'cloudflare_zone_id' => $zone->id, 'status' => 'active'], $this->admin());

        $result = app(DomainHealthService::class)->run($domain);
        $ns = collect($result['checks'])->firstWhere('label', 'Nameservers');
        $this->assertSame('fail', $ns['status']);
        $this->assertStringContainsString('simulated', $ns['detail'] ?? $ns['message'] ?? json_encode($ns));
    }
}
