<?php

namespace Tests\Feature;

use App\Exceptions\ServiceException;
use App\Models\Subdomain;
use App\Services\Dns\FakeDnsProvider;
use App\Services\Subdomains\SubdomainService;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Spec §4, §22: subdomain creation rules, DNS provisioning, idempotency and provider failure. */
class SubdomainTest extends TestCase
{
    private function create($user, string $domain, string $label, ...$rest): Subdomain
    {
        return app(SubdomainService::class)->create($user, $this->domain($domain), $label, ...$rest);
    }

    private function assertRejected(string $code, callable $fn): void
    {
        try {
            $fn();
            $this->fail("Expected {$code}");
        } catch (ServiceException $e) {
            $this->assertSame($code, $e->errorCode, $e->getMessage());
        }
    }

    public function test_creates_subdomain_and_provisions_dns(): void
    {
        $user = $this->customer('starter');
        $s = $this->create($user, 'alpha.example.com', 'MyProject');

        $s->refresh();
        $this->assertSame('myproject.alpha.example.com', $s->fqdn);
        $this->assertSame('active', $s->status);
        $this->assertNotNull($s->cloudflare_record_id);
        $this->assertSame('edge.zonely-hosting.net', $s->target);
        $this->assertDatabaseHas('dns_records', ['subdomain_id' => $s->id, 'name' => 'myproject.alpha.example.com', 'status' => 'active']);
    }

    public function test_duplicate_label_is_rejected(): void
    {
        $this->create($this->customer('starter'), 'alpha.example.com', 'taken');
        $this->assertRejected('label_taken', fn () => $this->create($this->customer('starter'), 'alpha.example.com', 'taken'));
    }

    public function test_same_label_allowed_on_a_different_parent_domain(): void
    {
        $user = $this->customer('starter');
        $this->create($user, 'alpha.example.com', 'shared');
        $this->assertSame('shared.gamma.example.com', $this->create($user, 'gamma.example.com', 'shared')->fqdn);
    }

    public function test_reserved_and_invalid_labels_are_rejected(): void
    {
        $user = $this->customer('starter');
        foreach (['admin', 'www', 'mail', 'api'] as $label) {
            $this->assertRejected('reserved_label', fn () => $this->create($user, 'alpha.example.com', $label));
        }
        foreach (['-bad', 'bad-', 'a_b', str_repeat('a', 64), 'a.b', ''] as $label) {
            $this->assertRejected('invalid_label', fn () => $this->create($user, 'alpha.example.com', $label));
        }
    }

    public function test_domains_need_no_plan_but_admin_per_user_limit_is_enforced(): void
    {
        $user = $this->customer('free');
        $this->create($user, 'alpha.example.com', 'first');
        $this->create($user, 'gamma.example.com', 'second'); // a domain is its own product: no plan quota
        $this->domain('gamma.example.com')->update(['per_user_subdomain_limit' => 1]);
        $this->assertRejected('domain_quota_exceeded', fn () => $this->create($user, 'gamma.example.com', 'third'));

        Sanctum::actingAs($user);
        // API request without api.access is refused regardless.
        $this->postJson('/api/v1/subdomains', ['domain_id' => $this->domain('gamma.example.com')->public_id, 'label' => 'second'])
            ->assertStatus(403)->assertJsonPath('success', false);
    }

    public function test_domain_level_capacity_is_enforced(): void
    {
        $alpha = $this->domain('alpha.example.com');
        $alpha->update(['per_user_subdomain_limit' => 1]);
        $user = $this->customer('starter');
        $this->create($user, 'alpha.example.com', 'one');
        $this->assertRejected('domain_quota_exceeded', fn () => $this->create($user, 'alpha.example.com', 'two'));
    }

    public function test_custom_target_requires_plan_and_domain_permission_and_blocks_private_ips(): void
    {
        $free = $this->customer('free');
        $this->assertRejected('custom_target_not_allowed', fn () => $this->create($free, 'alpha.example.com', 'x', 'A', '203.0.113.10'));

        $this->domain('alpha.example.com')->update(['allow_custom_target' => true]);
        $pro = $this->customer('starter');
        foreach (['10.0.0.1', '127.0.0.1', '192.168.1.1', '169.254.169.254', '::1'] as $ip) {
            $type = str_contains($ip, ':') ? 'AAAA' : 'A';
            $this->assertRejected('prohibited_target', fn () => $this->create($pro, 'alpha.example.com', 'p'.random_int(1, 99999), $type, $ip));
        }
        $s = $this->create($pro, 'alpha.example.com', 'ok', 'A', '8.8.8.8');
        $this->assertSame('8.8.8.8', $s->target);
        $this->assertRejected('prohibited_target', fn () => $this->create($pro, 'alpha.example.com', 'doc', 'A', '203.0.113.10'));
    }

    public function test_idempotency_key_returns_the_original_subdomain(): void
    {
        $user = $this->customer('starter');
        $a = $this->create($user, 'alpha.example.com', 'idem', null, null, 'key-1');
        $b = $this->create($user, 'alpha.example.com', 'idem', null, null, 'key-1');
        $this->assertSame($a->id, $b->id);
        $this->assertSame(1, Subdomain::count() - Subdomain::where('user_id', '!=', $user->id)->count());
    }

    public function test_provider_failure_never_claims_success_and_recovers_on_retry(): void
    {
        $user = $this->customer('starter');
        FakeDnsProvider::$failNext = true; // transient 503 from Cloudflare
        $s = $this->create($user, 'alpha.example.com', 'flaky')->refresh();

        $this->assertSame('pending', $s->status, 'Retryable errors stay pending for automatic retry');
        $this->assertNull($s->cloudflare_record_id);
        $this->assertNotNull($s->last_error);

        \App\Jobs\ProvisionSubdomainDns::dispatchSync($s->id); // the queued retry
        $this->assertSame('active', $s->refresh()->status);

        // Manual retry of a failed subdomain.
        $s->update(['status' => 'failed']);
        app(SubdomainService::class)->retry($user, $s);
        $this->assertSame('active', $s->refresh()->status);
    }

    public function test_delete_removes_dns_record(): void
    {
        $user = $this->customer('starter');
        $s = $this->create($user, 'alpha.example.com', 'gone')->refresh();
        $zone = $this->domain('alpha.example.com')->zone->zone_id;
        $this->assertNotNull(app(FakeDnsProvider::class)->getRecord($zone, $s->cloudflare_record_id));

        app(SubdomainService::class)->delete($user, $s);
        $this->assertNull(app(FakeDnsProvider::class)->getRecord($zone, $s->cloudflare_record_id));
        $this->assertDatabaseMissing('subdomains', ['id' => $s->id, 'deleted_at' => null]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'subdomain.deleted', 'target_id' => $s->id]);
    }

    public function test_api_create_returns_envelope(): void
    {
        $user = $this->customer('starter');
        Sanctum::actingAs($user);

        $res = $this->postJson('/api/v1/subdomains', ['domain_id' => $this->domain('alpha.example.com')->public_id, 'label' => 'viaapi'], ['Idempotency-Key' => 'abc'])
            ->assertCreated()->assertJsonPath('success', true)->assertJsonPath('data.fqdn', 'viaapi.alpha.example.com');
        $this->getJson('/api/v1/subdomains')->assertOk()->assertJsonPath('meta.total', 1);

        $this->postJson('/api/v1/subdomains', ['domain_id' => $this->domain('alpha.example.com')->public_id, 'label' => 'admin'])
            ->assertStatus(422)->assertJson(['success' => false, 'error' => ['code' => 'reserved_label']]);
        $this->postJson('/api/v1/subdomains', [])->assertStatus(422)->assertJsonPath('success', false)->assertJsonStructure(['error' => ['code', 'message', 'fields']]);
    }

    public function test_suspended_account_cannot_create(): void
    {
        $user = $this->customer('starter');
        $user->forceFill(['status' => 'suspended'])->save();
        $this->actingAs($user)->post('/dashboard/domains', ['domain' => $this->domain('alpha.example.com')->public_id, 'label' => 'nope'])->assertSessionHasErrors();
        $this->assertDatabaseMissing('subdomains', ['label' => 'nope']);
    }
}
