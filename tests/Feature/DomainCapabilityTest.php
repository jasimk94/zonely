<?php

namespace Tests\Feature;

use App\Models\Domain;
use App\Models\Mailbox;
use App\Models\Subdomain;
use App\Services\Domains\DomainCapabilityService;
use App\Services\Domains\DomainEligibilityService;
use App\Services\Subdomains\SubdomainService;
use App\Services\TemporaryMail\TempInboxService;
use Tests\TestCase;

/** Spec §5 / §22: Subdomain and Mail are independent per-domain switches enforced by the backend. */
class DomainCapabilityTest extends TestCase
{
    public function test_new_domains_default_to_both_services_off(): void
    {
        $domain = Domain::create(['name' => 'fresh.example.org', 'status' => 'active', 'verification_status' => 'verified', 'dns_mode' => 'manual']);

        $this->assertFalse($domain->capabilities->subdomain_enabled);
        $this->assertFalse($domain->capabilities->mail_enabled);
    }

    public function test_subdomain_only_domain_appears_only_in_subdomain_picker(): void
    {
        $user = $this->customer('starter');
        $eligibility = app(DomainEligibilityService::class);

        $sub = $eligibility->subdomainDomains($user)->pluck('name')->all();
        $mail = $eligibility->mailDomains($user)->pluck('name')->all();

        $this->assertContains('alpha.example.com', $sub);
        $this->assertNotContains('alpha.example.com', $mail);
        $this->assertContains('beta.example.com', $mail);
        $this->assertNotContains('beta.example.com', $sub);
        $this->assertContains('gamma.example.com', $sub);
        $this->assertContains('gamma.example.com', $mail);
        $this->assertNotContains('old.example.com', $sub);
        $this->assertNotContains('old.example.com', $mail);
    }

    public function test_pickers_on_web_and_api_are_separated(): void
    {
        $user = $this->customer('starter');

        $this->actingAs($user)->get('/dashboard/domains/create')->assertRedirect(route('dashboard.domains.search')); // search first
        $this->actingAs($user)->get('/dashboard/domains/search?q=shop')
            ->assertOk()->assertSee('alpha.example.com')->assertSee('gamma.example.com')
            ->assertDontSee('beta.example.com')->assertDontSee('old.example.com');

        $this->actingAs($user)->get('/dashboard/mail/temp/create')
            ->assertOk()->assertSee('beta.example.com')->assertSee('gamma.example.com')
            ->assertDontSee('alpha.example.com');

        \Laravel\Sanctum\Sanctum::actingAs($user);
        $names = collect($this->getJson('/api/v1/subdomain/domains')->assertOk()->json('data'))->pluck('name');
        $this->assertEqualsCanonicalizing(['alpha.example.com', 'gamma.example.com'], $names->all());
        $names = collect($this->getJson('/api/v1/mail/domains')->assertOk()->json('data'))->pluck('name');
        $this->assertEqualsCanonicalizing(['beta.example.com', 'gamma.example.com'], $names->all());
    }

    public function test_backend_rejects_subdomain_on_mail_only_domain_even_with_forged_request(): void
    {
        $user = $this->customer('starter');

        $this->actingAs($user)->post('/dashboard/domains', ['domain' => $this->domain('beta.example.com')->public_id, 'label' => 'sneaky'])
            ->assertSessionHasErrors();
        $this->assertDatabaseMissing('subdomains', ['fqdn' => 'sneaky.beta.example.com']);

        \Laravel\Sanctum\Sanctum::actingAs($user);
        $this->postJson('/api/v1/subdomains', ['domain_id' => $this->domain('old.example.com')->public_id, 'label' => 'sneaky'])
            ->assertStatus(403)->assertJsonPath('success', false)->assertJsonPath('error.code', 'service_disabled');
    }

    public function test_backend_rejects_mail_on_subdomain_only_domain(): void
    {
        $user = $this->customer('starter');
        \Laravel\Sanctum\Sanctum::actingAs($user);

        $this->postJson('/api/v1/mail/temp-inboxes', ['domain_id' => $this->domain('alpha.example.com')->public_id])
            ->assertStatus(403)->assertJsonPath('error.code', 'service_disabled');
        $this->assertDatabaseCount('temp_inboxes', 0);
    }

    public function test_turning_mail_off_does_not_affect_existing_subdomains(): void
    {
        $user = $this->customer('starter');
        $gamma = $this->domain('gamma.example.com');
        $sub = app(SubdomainService::class)->create($user, $gamma, 'keepme');
        $this->assertSame('active', $sub->refresh()->status);

        app(DomainCapabilityService::class)->update($gamma, ['mail_enabled' => false], ['mail_off_policy' => 'suspend'], $this->admin());

        $this->assertSame('active', $sub->refresh()->status);
        $this->assertTrue($gamma->refresh()->capabilities->subdomain_enabled);
        // New subdomains are still allowed; new mail is not.
        app(SubdomainService::class)->create($user, $gamma, 'another');
        $this->expectExceptionMessageMatches('/not (available|enabled)|disabled|turned off/i');
        app(TempInboxService::class)->create($user, $gamma, '127.0.0.1');
    }

    public function test_turning_subdomain_off_does_not_affect_mail(): void
    {
        $user = $this->customer('starter');
        $gamma = $this->domain('gamma.example.com');
        $inbox = app(TempInboxService::class)->create($user, $gamma, '127.0.0.1');

        app(DomainCapabilityService::class)->update($gamma, ['subdomain_enabled' => false], ['subdomain_off_policy' => 'suspend'], $this->admin());

        $this->assertTrue($inbox->refresh()->isLive());
        $this->assertTrue($gamma->refresh()->capabilities->mail_enabled);
        app(TempInboxService::class)->create($user, $gamma, '127.0.0.1');
        $this->assertSame(2, $user->tempInboxes()->count());
    }

    public function test_off_policy_keep_active_read_only_and_suspend(): void
    {
        $user = $this->customer('starter');
        $alpha = $this->domain('alpha.example.com');
        $svc = app(SubdomainService::class);
        $caps = app(DomainCapabilityService::class);

        $a = $svc->create($user, $alpha, 'one');
        $caps->update($alpha, ['subdomain_enabled' => false], ['subdomain_off_policy' => 'keep_active'], $this->admin());
        $this->assertSame('active', $a->refresh()->status);

        $caps->update($alpha, ['subdomain_enabled' => true], [], $this->admin());
        $caps->update($alpha, ['subdomain_enabled' => false], ['subdomain_off_policy' => 'read_only'], $this->admin());
        $this->assertSame('read_only', $a->refresh()->status);

        $caps->update($alpha, ['subdomain_enabled' => true], [], $this->admin());
        $b = $svc->create($user, $alpha->refresh(), 'two');
        $caps->update($alpha, ['subdomain_enabled' => false], ['subdomain_off_policy' => 'suspend'], $this->admin());
        $this->assertSame('suspended', $b->refresh()->status);
        // Nothing is ever silently deleted.
        $this->assertSame(2, Subdomain::where('domain_id', $alpha->id)->count());
    }

    public function test_migrate_policy_moves_subdomains_to_target_domain(): void
    {
        $user = $this->customer('starter');
        $alpha = $this->domain('alpha.example.com');
        $s = app(SubdomainService::class)->create($user, $alpha, 'moving');

        app(DomainCapabilityService::class)->update($alpha, ['subdomain_enabled' => false], [
            'subdomain_off_policy' => 'migrate', 'migrate_to_domain_id' => $this->domain('gamma.example.com')->id,
        ], $this->admin());

        $this->assertSame('moving.gamma.example.com', $s->refresh()->fqdn);
    }

    public function test_mail_policy_rejects_migrate(): void
    {
        $this->actingAs($this->admin())
            ->put('/admin/domains/'.$this->domain('beta.example.com')->public_id.'/capabilities', ['mail_enabled_present' => 1, 'mail_enabled' => 0, 'mail_off_policy' => 'migrate'])
            ->assertSessionHasErrors('mail_off_policy');
        $this->assertTrue($this->domain('beta.example.com')->capabilities->mail_enabled);
    }

    public function test_switch_changes_are_audited(): void
    {
        $beta = $this->domain('beta.example.com');
        $this->actingAs($this->admin())
            ->put('/admin/domains/'.$beta->public_id.'/capabilities', ['subdomain_enabled_present' => 1, 'subdomain_enabled' => 1])
            ->assertRedirect();

        $this->assertTrue($beta->refresh()->capabilities->subdomain_enabled);
        $this->assertTrue($beta->capabilities->mail_enabled, 'Mail switch must be untouched');
        $this->assertDatabaseHas('audit_logs', ['action' => 'domain.capabilities_updated', 'target_id' => $beta->id]);
    }

    public function test_bulk_preview_then_apply(): void
    {
        $ids = [$this->domain('alpha.example.com')->id, $this->domain('old.example.com')->id];
        $admin = $this->admin();

        $this->actingAs($admin)->post('/admin/domains/bulk/preview', ['domains' => $ids, 'action' => 'enable_mail'])
            ->assertOk()->assertSee('alpha.example.com')->assertSee('old.example.com');
        // Not applied until confirmed.
        $this->assertFalse($this->domain('alpha.example.com')->capabilities->mail_enabled);

        $this->actingAs($admin)->post('/admin/domains/bulk', ['domains' => $ids, 'action' => 'enable_mail'])->assertSessionHasErrors('confirmed');
        $this->actingAs($admin)->post('/admin/domains/bulk', ['domains' => $ids, 'action' => 'enable_mail', 'confirmed' => 1])->assertRedirect('/admin/domains');

        $this->assertTrue($this->domain('alpha.example.com')->capabilities->mail_enabled);
        $this->assertTrue($this->domain('alpha.example.com')->capabilities->subdomain_enabled);
        $this->assertTrue($this->domain('old.example.com')->capabilities->mail_enabled);
        $this->assertFalse($this->domain('old.example.com')->capabilities->subdomain_enabled);
    }

    public function test_customer_cannot_reach_admin_domain_controls(): void
    {
        $this->actingAs($this->customer())->get('/admin/domains')->assertForbidden();
        $this->actingAs($this->customer())
            ->put('/admin/domains/'.$this->domain('old.example.com')->public_id.'/capabilities', ['subdomain_enabled_present' => 1, 'subdomain_enabled' => 1])
            ->assertForbidden();
        $this->assertFalse($this->domain('old.example.com')->capabilities->subdomain_enabled);
    }
}
