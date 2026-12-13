<?php

namespace Tests\Feature;

use App\Models\CloudflareConnection;
use App\Models\Domain;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class CloudflareAutoConnectTest extends TestCase
{
    private const API = 'https://api.cloudflare.com/client/v4';

    private function ok(array $result, array $info = []): array
    {
        return ['success' => true, 'errors' => [], 'messages' => [], 'result' => $result] + ($info ? ['result_info' => $info] : []);
    }

    public function test_connect_verifies_token_imports_every_zone_and_remembers_account(): void
    {
        config(['services.cloudflare.driver' => 'cloudflare']);
        Http::fake([
            self::API.'/user/tokens/verify' => Http::response($this->ok(['id' => 't', 'status' => 'active'])),
            self::API.'/zones*' => Http::response($this->ok([
                ['id' => 'z-new', 'name' => 'NewShop.com', 'status' => 'active', 'name_servers' => ['a.ns.cloudflare.com'], 'account' => ['id' => 'acc123']],
                ['id' => 'z-pending', 'name' => 'waiting.net', 'status' => 'pending', 'name_servers' => [], 'account' => ['id' => 'acc123']],
                ['id' => 'z-alpha', 'name' => 'alpha.example.com', 'status' => 'active', 'name_servers' => [], 'account' => ['id' => 'acc123']],
            ], ['total_pages' => 1])),
        ]);
        $existing = Domain::where('name', 'alpha.example.com')->first();
        $before = Domain::count();

        $this->actingAs($this->admin())->post('/admin/cloudflare', ['api_token' => str_repeat('t', 40)])
            ->assertRedirect(route('admin.domains'))->assertSessionHas('success');

        $c = CloudflareConnection::latest('id')->first();
        $this->assertSame('active', $c->status);
        $this->assertSame('acc123', $c->account_id);
        $this->assertSame($before + 2, Domain::count(), 'two new zones listed, the existing domain is not duplicated');

        $new = Domain::where('name', 'newshop.com')->with('capabilities', 'zone')->first();
        $this->assertSame('active', $new->status);
        $this->assertSame('z-new', $new->zone->zone_id);
        $this->assertSame('verified', $new->verification_status);
        $this->assertFalse((bool) $new->capabilities->subdomain_enabled, 'services stay off until the admin enables them');
        $this->assertFalse((bool) $new->capabilities->mail_enabled);
        $this->assertSame('pending', Domain::where('name', 'waiting.net')->first()->status);
        if ($existing && ! $existing->cloudflare_zone_id) {
            $this->assertNotNull($existing->fresh()->cloudflare_zone_id);
        }

        // Running the sync again is idempotent.
        $this->artisan('cloudflare:sync')->assertSuccessful();
        $this->assertSame($before + 2, Domain::count());
        $this->actingAs($this->admin())->get('/admin/cloudflare')->assertOk()->assertSee('newshop.com')->assertSee('Sync domains now');
    }

    public function test_bad_token_is_saved_as_invalid_without_importing(): void
    {
        config(['services.cloudflare.driver' => 'cloudflare']);
        Http::fake([self::API.'/*' => Http::response(['success' => false, 'errors' => [['code' => 1000, 'message' => 'Invalid API Token']]], 401)]);
        $before = Domain::count();

        $this->actingAs($this->admin())->post('/admin/cloudflare', ['api_token' => str_repeat('x', 40)])
            ->assertRedirect()->assertSessionHas('warning');

        $this->assertSame('invalid', CloudflareConnection::latest('id')->first()->status);
        $this->assertSame($before, Domain::count());
    }

    public function test_test_mode_zone_is_listed_as_domain_immediately(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin)->post('/admin/cloudflare', ['api_token' => str_repeat('f', 40), 'name' => 'Test']);
        $c = CloudflareConnection::latest('id')->first();

        $this->actingAs($admin)->post(route('admin.cloudflare.zones.store', $c), ['name' => 'brand-new.test'])->assertRedirect();

        $this->assertDatabaseHas('domains', ['name' => 'brand-new.test', 'ownership' => 'platform']);
    }
}
