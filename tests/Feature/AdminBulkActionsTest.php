<?php

namespace Tests\Feature;

use App\Models\Subdomain;
use App\Models\User;
use App\Services\Domains\DomainCapabilityService;
use App\Services\Mail\MailboxService;
use Tests\TestCase;

/** Bulk pause/resume on customers, customer domains and email accounts. Nothing is ever deleted. */
class AdminBulkActionsTest extends TestCase
{
    public function test_bulk_pause_and_resume_customer_domains(): void
    {
        $domain = $this->domain('gamma.example.com');
        $user = $this->customer('starter');
        $subs = collect(['a', 'b'])->map(fn ($l) => Subdomain::create(['domain_id' => $domain->id, 'user_id' => $user->id, 'label' => $l, 'fqdn' => "$l.gamma.example.com", 'status' => 'active', 'record_type' => 'A', 'target' => '203.0.113.5']));
        $ids = $subs->pluck('id')->all();

        $this->actingAs($this->admin())->get(route('admin.subdomains'))->assertOk()->assertSee('a.gamma.example.com')->assertSee('Pause (suspend)');
        $this->actingAs($this->admin())->post(route('admin.subdomains.bulk'), ['ids' => $ids, 'action' => 'suspend', 'reason' => 'review'])
            ->assertSessionHas('success', 'Paused 2 domain(s).');
        $this->assertSame(['suspended', 'suspended'], $subs->map(fn ($s) => $s->fresh()->status)->all());

        $this->actingAs($this->admin())->post(route('admin.subdomains.bulk'), ['ids' => $ids, 'action' => 'resume'])->assertSessionHas('success');
        $this->assertNotContains('suspended', $subs->map(fn ($s) => $s->fresh()->status)->all());
        $this->assertSame(2, Subdomain::whereIn('id', $ids)->count(), 'nothing deleted');

        $this->actingAs($this->admin())->post(route('admin.subdomains.bulk'), ['ids' => [], 'action' => 'suspend'])->assertSessionHasErrors('ids');
        $this->actingAs($this->customer())->post(route('admin.subdomains.bulk'), ['ids' => $ids, 'action' => 'suspend'])->assertForbidden();
    }

    public function test_bulk_pause_and_resume_email_accounts(): void
    {
        $domain = $this->domain('gamma.example.com');
        app(DomainCapabilityService::class)->update($domain, ['mailbox_enabled' => true, 'forwarding_enabled' => true], [], $this->admin());
        $user = $this->customer('starter');
        [$box] = app(MailboxService::class)->create($user, $domain->refresh(), 'team');

        $this->actingAs($this->admin())->get(route('admin.mailboxes'))->assertOk()->assertSee($box->address);
        $this->actingAs($this->admin())->post(route('admin.mailboxes.bulk'), ['ids' => [$box->id], 'action' => 'suspend'])->assertSessionHas('success', 'Paused 1 email account(s).');
        $this->assertSame('suspended', $box->fresh()->status);
        $this->actingAs($this->admin())->post(route('admin.mailboxes.bulk'), ['ids' => [$box->id], 'action' => 'resume'])->assertSessionHas('success', 'Resumed 1 email account(s).');
        $this->assertSame('active', $box->fresh()->status);
    }

    public function test_bulk_suspend_customers_skips_self_and_super_admins(): void
    {
        $admin = $this->admin();
        $a = $this->customer();
        $b = $this->customer();
        $super = User::where('role', User::ROLE_SUPER_ADMIN)->first() ?? $admin;

        $this->actingAs($admin)->get(route('admin.customers'))->assertOk()->assertSee('Suspend accounts');
        $this->actingAs($admin)->post(route('admin.customers.bulk'), ['ids' => [$a->id, $b->id], 'action' => 'suspend'])->assertSessionHasErrors('reason');
        $this->actingAs($admin)->post(route('admin.customers.bulk'), ['ids' => [$a->id, $b->id, $admin->id, $super->id], 'action' => 'suspend', 'reason' => 'abuse'])
            ->assertSessionHas('success');
        $this->assertSame('suspended', $a->fresh()->status);
        $this->assertSame('suspended', $b->fresh()->status);
        $this->assertSame('active', $admin->fresh()->status);
        $this->assertSame('active', $super->fresh()->status);

        $this->actingAs($admin)->post(route('admin.customers.bulk'), ['ids' => [$a->id, $b->id], 'action' => 'reactivate'])->assertSessionHas('success', 'Reactivated 2 account(s).');
        $this->assertSame('active', $a->fresh()->status);
    }
}
