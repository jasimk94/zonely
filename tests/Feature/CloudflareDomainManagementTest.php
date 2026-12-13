<?php

namespace Tests\Feature;

use App\Models\CloudflareConnection;
use App\Models\CloudflareZone;
use App\Models\Domain;
use App\Models\Subdomain;
use App\Services\Domains\DomainHealthService;
use App\Services\Domains\DomainService;
use App\Support\Background;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class CloudflareDomainManagementTest extends TestCase
{
    private const API = 'https://api.cloudflare.com/client/v4';

    private function connection(array $attrs = []): CloudflareConnection
    {
        return CloudflareConnection::create($attrs + ['name' => 'Main', 'type' => 'platform', 'auth_type' => 'api_token', 'api_token' => 'cf-test-token', 'account_id' => 'acc1', 'status' => 'active']);
    }

    private function ok(mixed $result): array
    {
        return ['success' => true, 'errors' => [], 'messages' => [], 'result' => $result];
    }

    public function test_connection_is_deleted_directly_after_typing_delete_and_domains_stay(): void
    {
        $c = $this->connection();
        $zone = CloudflareZone::create(['cloudflare_connection_id' => $c->id, 'zone_id' => 'z1', 'name' => 'keep.test', 'status' => 'active', 'name_servers' => []]);
        $domain = app(DomainService::class)->createPlatformDomain(['name' => 'keep.test', 'cloudflare_zone_id' => $zone->id, 'status' => 'active'], $this->admin());

        $this->actingAs($this->admin())->delete(route('admin.cloudflare.destroy', $c), ['confirm' => 'delete'])->assertSessionHasErrors('confirm');
        $this->assertNotNull($c->fresh());

        $this->actingAs($this->admin())->delete(route('admin.cloudflare.destroy', $c), ['confirm' => 'DELETE'])->assertRedirect(route('admin.cloudflare'))->assertSessionHas('success');
        $this->assertNull($c->fresh());
        $this->assertNull(CloudflareZone::find($zone->id));
        $this->assertNotNull($domain->fresh(), 'the domain itself is kept');
        $this->assertNull($domain->fresh()->cloudflare_zone_id);
    }

    public function test_admin_adds_domain_directly_and_services_are_set_up(): void
    {
        $c = $this->connection();
        $this->actingAs($this->admin())->post(route('admin.cloudflare.domains.store', $c), ['name' => 'NewShop.test', 'subdomain_enabled' => 1, 'mail_enabled' => 1])
            ->assertRedirect()->assertSessionHas('success');

        $domain = Domain::where('name', 'newshop.test')->with('capabilities', 'zone', 'mailDomain.provider')->firstOrFail();
        $this->assertNotNull($domain->zone);
        $this->assertNotEmpty($domain->zone->name_servers);
        $this->assertTrue($domain->capabilities->subdomain_enabled);
        $this->assertTrue($domain->capabilities->mail_enabled);
        $this->assertSame('local_mail', $domain->mailDomain->provider->driver);
        $this->assertSame('active', $domain->mailDomain->routing_status);

        $page = $this->actingAs($this->admin())->get(route('admin.domains.show', $domain))->assertOk();
        foreach ($domain->zone->name_servers as $ns) {
            $page->assertSee($ns);
        }
    }

    public function test_real_api_creates_the_zone_and_shows_assigned_nameservers(): void
    {
        $c = $this->connection();
        config(['services.cloudflare.driver' => 'cloudflare']);
        Http::fake([
            self::API.'/zones?*' => Http::response($this->ok([])),
            self::API.'/zones' => Http::response($this->ok(['id' => 'zone-new', 'name' => 'brandnew.com', 'status' => 'pending', 'name_servers' => ['ada.ns.cloudflare.com', 'bob.ns.cloudflare.com']])),
        ]);

        $this->actingAs($this->admin())->post(route('admin.domains.store'), [
            'name' => 'brandnew.com', 'cloudflare_connection_id' => $c->id, 'subdomain_record_type' => 'A', 'subdomain_ttl' => 1,
        ])->assertRedirect()->assertSessionHasNoErrors();

        Http::assertSent(fn (Request $r) => $r->method() === 'POST' && str_ends_with($r->url(), '/zones')
            && $r['name'] === 'brandnew.com' && $r['account'] === ['id' => 'acc1'] && $r['type'] === 'full');
        $domain = Domain::where('name', 'brandnew.com')->with('zone')->firstOrFail();
        $this->assertSame('zone-new', $domain->zone->zone_id);
        $this->assertSame('pending', $domain->status, 'pending until the nameservers are changed at the registrar');
        $this->assertSame(['ada.ns.cloudflare.com', 'bob.ns.cloudflare.com'], $domain->zone->name_servers);
    }

    public function test_domain_is_deleted_after_typing_its_name_and_customer_names_are_suspended(): void
    {
        $c = $this->connection();
        $zone = CloudflareZone::create(['cloudflare_connection_id' => $c->id, 'zone_id' => 'zone-del', 'name' => 'gone.com', 'status' => 'active', 'name_servers' => []]);
        $domain = app(DomainService::class)->createPlatformDomain(['name' => 'gone.com', 'cloudflare_zone_id' => $zone->id, 'status' => 'active'], $this->admin());
        $sub = Subdomain::create(['domain_id' => $domain->id, 'user_id' => $this->customer()->id, 'label' => 'shop', 'fqdn' => 'shop.gone.com', 'status' => 'active', 'record_type' => 'A', 'target' => '203.0.113.5']);

        $this->actingAs($this->admin())->delete(route('admin.domains.destroy', $domain), ['confirm' => 'wrong.com'])->assertSessionHasErrors('confirm');
        $this->assertNotNull($domain->fresh());

        config(['services.cloudflare.driver' => 'cloudflare']);
        Http::fake([self::API.'/zones/zone-del' => Http::response($this->ok(['id' => 'zone-del']))]);
        $this->actingAs($this->admin())->delete(route('admin.domains.destroy', $domain), ['confirm' => 'gone.com', 'delete_zone' => 1])
            ->assertRedirect(route('admin.domains'))->assertSessionHas('success');

        Http::assertSent(fn (Request $r) => $r->method() === 'DELETE' && str_ends_with($r->url(), '/zones/zone-del'));
        $this->assertSoftDeleted('domains', ['id' => $domain->id]);
        $this->assertSame('suspended', $sub->fresh()->status, 'customer names are suspended, never erased');
        $this->assertNull(CloudflareZone::find($zone->id));
    }

    public function test_domain_test_reports_zone_nameservers_and_mail(): void
    {
        $c = $this->connection();
        $this->actingAs($this->admin())->post(route('admin.cloudflare.domains.store', $c), ['name' => 'checkme.test', 'mail_enabled' => 1]);
        $domain = Domain::where('name', 'checkme.test')->firstOrFail();

        $this->actingAs($this->admin())->post(route('admin.domains.test', $domain))->assertRedirect();
        $result = DomainHealthService::cached($domain);
        $labels = collect($result['checks'])->pluck('status', 'label');
        $this->assertSame('ok', $labels['Cloudflare zone']);
        $this->assertArrayHasKey('Nameservers', $labels->all());
        $this->assertSame('ok', $labels['Mail']);
        $this->assertSame('fail', $labels['Inbound address'], 'http://localhost cannot be reached by Cloudflare');
        $this->actingAs($this->admin())->get(route('admin.domains.show', $domain))->assertSee('Last test')->assertSee('Inbound address');
    }

    public function test_jobs_run_directly_when_no_queue_worker_is_alive(): void
    {
        DirectModeProbe::$ran = false;
        config(['queue.default' => 'database']);
        Cache::forget(Background::QUEUE_HEARTBEAT);
        $this->assertFalse(Background::queueAlive());

        Background::dispatch(new DirectModeProbe);
        $this->assertFalse(DirectModeProbe::$ran, 'not before the response is sent');
        $this->app->terminate();
        $this->assertTrue(DirectModeProbe::$ran);

        Background::queueBeat();
        $this->assertTrue(Background::queueAlive());
    }

    public function test_sync_reactivates_a_connection_and_finishes_pending_mail_setup(): void
    {
        $c = $this->connection(['status' => 'invalid', 'last_error' => 'old error']);
        $zone = CloudflareZone::create(['cloudflare_connection_id' => $c->id, 'zone_id' => 'z-mail', 'name' => 'mailme.test', 'status' => 'active', 'name_servers' => []]);
        $domain = app(DomainService::class)->createPlatformDomain(['name' => 'mailme.test', 'cloudflare_zone_id' => $zone->id, 'status' => 'active'], $this->admin());
        $domain->capabilities->update(['mail_enabled' => true, 'mailbox_enabled' => true]); // switched on without setup

        $this->artisan('cloudflare:sync')->assertSuccessful();

        $this->assertSame('active', $c->fresh()->status);
        $this->assertNull($c->fresh()->last_error);
        $this->assertSame('active', $domain->fresh()->mailDomain->routing_status);
    }
}

class DirectModeProbe implements ShouldQueue
{
    use Dispatchable, \Illuminate\Bus\Queueable, \Illuminate\Queue\InteractsWithQueue;

    public static bool $ran = false;

    public function handle(): void
    {
        self::$ran = true;
    }
}
