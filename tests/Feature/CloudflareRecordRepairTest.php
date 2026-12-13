<?php

namespace Tests\Feature;

use App\Models\CloudflareConnection;
use App\Models\CloudflareZone;
use App\Models\Subdomain;
use App\Services\Domains\DomainService;
use App\Support\Background;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** Records made while a zone was simulated (test mode) are really created in Cloudflare later. */
class CloudflareRecordRepairTest extends TestCase
{
    public function test_simulated_record_is_created_in_cloudflare_and_zone_made_real(): void
    {
        $c = CloudflareConnection::create(['name' => 'Main', 'type' => 'platform', 'auth_type' => 'api_token', 'api_token' => 'real-token', 'account_id' => 'acc1', 'status' => 'active']);
        $zone = CloudflareZone::create(['cloudflare_connection_id' => $c->id, 'zone_id' => 'local-q', 'name' => 'quickly.test', 'status' => 'active', 'name_servers' => ['ada.ns.cloudflare.com']]);
        $domain = app(DomainService::class)->createPlatformDomain(['name' => 'quickly.test', 'cloudflare_zone_id' => $zone->id, 'status' => 'active'], $this->admin());
        $sub = Subdomain::create(['domain_id' => $domain->id, 'user_id' => $this->customer()->id, 'label' => 'vdvv', 'fqdn' => 'vdvv.quickly.test', 'status' => 'active', 'record_type' => 'CNAME', 'target' => 'quickly.test', 'cloudflare_record_id' => 'fake-rec-1']);
        config(['services.cloudflare.driver' => 'cloudflare']);

        $created = [];
        Http::fake(function (Request $r) use (&$created) {
            $url = $r->url();
            if (preg_match('#/zones\?#', $url)) {
                return Http::response(['success' => true, 'errors' => [], 'result' => [['id' => 'realzone', 'name' => 'quickly.test', 'status' => 'active', 'name_servers' => ['kim.ns.cloudflare.com']]]]);
            }
            if ($r->method() === 'POST' && str_contains($url, '/zones/realzone/dns_records')) {
                $created[] = $r->data();

                return Http::response(['success' => true, 'errors' => [], 'result' => ['id' => str_repeat('a', 32), 'type' => 'CNAME', 'name' => 'vdvv.quickly.test', 'content' => 'quickly.test', 'ttl' => 1, 'proxied' => false]]);
            }

            return Http::response(['success' => true, 'errors' => [], 'result' => []]);
        });

        [$checked, $repaired] = Background::verifyDnsRecords();

        $this->assertSame([1, 1], [$checked, $repaired]);
        $this->assertSame('realzone', $zone->fresh()->zone_id, 'test zone switched to the real zone in place');
        $this->assertSame(['kim.ns.cloudflare.com'], $zone->fresh()->name_servers);
        $this->assertCount(1, $created, 'CNAME really sent to Cloudflare');
        $this->assertSame('vdvv.quickly.test', $created[0]['name']);
        $this->assertSame(str_repeat('a', 32), $sub->fresh()->cloudflare_record_id);
        $this->assertSame('active', $sub->fresh()->status);
    }

    public function test_existing_record_is_left_alone(): void
    {
        $c = CloudflareConnection::create(['name' => 'Main', 'type' => 'platform', 'auth_type' => 'api_token', 'api_token' => 'real-token', 'account_id' => 'acc1', 'status' => 'active']);
        $zone = CloudflareZone::create(['cloudflare_connection_id' => $c->id, 'zone_id' => 'realzone', 'name' => 'ok.test', 'status' => 'active']);
        $domain = app(DomainService::class)->createPlatformDomain(['name' => 'ok.test', 'cloudflare_zone_id' => $zone->id, 'status' => 'active'], $this->admin());
        $id = str_repeat('b', 32);
        Subdomain::create(['domain_id' => $domain->id, 'user_id' => $this->customer()->id, 'label' => 'a', 'fqdn' => 'a.ok.test', 'status' => 'active', 'record_type' => 'CNAME', 'target' => 'ok.test', 'cloudflare_record_id' => $id]);
        config(['services.cloudflare.driver' => 'cloudflare']);
        Http::fake(['*' => Http::response(['success' => true, 'errors' => [], 'result' => ['id' => $id, 'type' => 'CNAME', 'name' => 'a.ok.test', 'content' => 'ok.test', 'ttl' => 1, 'proxied' => false]])]);

        $this->assertSame([1, 0], Background::verifyDnsRecords());
        Http::assertNotSent(fn (Request $r) => $r->method() === 'POST');
    }

    public function test_demo_connection_stays_simulated(): void
    {
        $c = CloudflareConnection::create(['name' => 'Demo', 'type' => 'platform', 'auth_type' => 'api_token', 'api_token' => 'local-demo', 'status' => 'active']);
        $zone = CloudflareZone::create(['cloudflare_connection_id' => $c->id, 'zone_id' => 'local-d', 'name' => 'demo.test', 'status' => 'active']);
        config(['services.cloudflare.driver' => 'cloudflare']);
        Http::fake();

        $this->assertInstanceOf(\App\Services\Dns\FakeDnsProvider::class, app(\App\Services\Dns\DnsProviderFactory::class)->forZone($zone));
        Http::assertNothingSent();
    }

    public function test_settings_tab_lets_customer_change_target_when_platform_has_none(): void
    {
        config(['platform.subdomain.default_target' => '']);
        $user = $this->customer('starter');
        $domain = $this->domain('gamma.example.com');
        $domain->update(['subdomain_default_target' => null, 'allow_custom_target' => false]);
        $sub = app(\App\Services\Subdomains\SubdomainService::class)->create($user, $domain->fresh(), 'me');

        $this->assertTrue(\App\Services\Subdomains\SubdomainService::customTargetAllowed($domain->fresh()));
        $this->actingAs($user)->get(route('dashboard.domains.show', [$sub, 'tab' => 'configuration']))
            ->assertOk()->assertSee('Settings')->assertSee('Where '.$sub->fqdn.' points')->assertSee('name="target"', false);

        $domain->update(['subdomain_default_target' => 'host.platform.test']);
        $this->assertFalse(\App\Services\Subdomains\SubdomainService::customTargetAllowed($domain->fresh()));
    }
}
