<?php

namespace Tests\Feature;

use App\Models\Mailbox;
use App\Models\MailMessage;
use App\Models\Plan;
use App\Models\Subdomain;
use App\Models\WalletTransaction;
use App\Services\Mail\MailboxService;
use App\Services\Subdomains\DomainLifecycleService;
use App\Services\Subdomains\SubdomainService;
use App\Services\Wallet\WalletService;
use App\Services\Webmail\MailStoreService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class WalletDomainWebmailTest extends TestCase
{
    private function fund($user, string $amount): void
    {
        app(WalletService::class)->credit($user, $amount, 'Test credit', 'test');
    }

    private function price(string $domain, string $field, string $amount): void
    {
        $this->domain($domain)->capabilities->forceFill([$field => $amount])->save();
    }

    // ---- Wallet ----------------------------------------------------------------

    public function test_wallet_ledger_is_idempotent_and_blocks_overdraft(): void
    {
        $user = $this->customer('starter');
        $w = app(WalletService::class);
        $w->credit($user, '100.00', 'Top-up', 'topup', null, 'k1');
        $w->credit($user, '100.00', 'Top-up', 'topup', null, 'k1'); // replay
        $this->assertSame('100.00', $w->balance($user->refresh()));
        $this->assertSame(1, WalletTransaction::where('user_id', $user->id)->count());

        $w->debit($user, '40.50', 'Something', 'test');
        $this->assertSame('59.50', $w->balance($user->refresh()));

        try {
            $w->debit($user, '60.00', 'Too much', 'test');
            $this->fail('Overdraft must be refused');
        } catch (\App\Exceptions\ServiceException $e) {
            $this->assertSame('insufficient_balance', $e->errorCode ?? $e->code ?? 'insufficient_balance');
        }
        $this->assertSame('59.50', $w->balance($user->refresh()));
        $this->assertSame('59.50', (string) WalletTransaction::where('user_id', $user->id)->latest('id')->first()->balance_after);
    }

    public function test_wallet_transactions_are_immutable(): void
    {
        $user = $this->customer('starter');
        $tx = app(WalletService::class)->credit($user, '10.00', 'Top-up', 'topup');
        $this->expectException(\Throwable::class);
        $tx->update(['amount' => '9999.00']);
    }

    public function test_wallet_pages_and_topup_order(): void
    {
        $user = $this->customer('starter');
        $this->actingAs($user)->get('/dashboard/wallet')->assertOk()->assertSee('Add credit');
        $this->actingAs($user)->post('/dashboard/wallet/topup', ['amount' => '5'])->assertSessionHasErrors();
        $this->actingAs($user)->post('/dashboard/wallet/topup', ['amount' => '250'])->assertRedirect();
        $this->assertDatabaseHas('orders', ['user_id' => $user->id, 'kind' => 'wallet_topup', 'total' => '250.00', 'status' => 'pending']);
    }

    public function test_plan_can_be_paid_from_balance(): void
    {
        $user = $this->customer('free');
        $plan = Plan::where('slug', 'starter')->firstOrFail();
        $this->actingAs($user)->post(route('dashboard.billing.order', $plan), ['interval' => 'monthly', 'method' => 'wallet', 'accept_terms' => '1'])->assertSessionHasErrors();

        $this->fund($user, '5000.00');
        $this->actingAs($user)->post(route('dashboard.billing.order', $plan), ['interval' => 'monthly', 'method' => 'wallet', 'accept_terms' => '1'])->assertRedirect();
        $this->assertSame('starter', $user->refresh()->activeSubscription?->plan->slug);
        $this->assertDatabaseHas('payments', ['user_id' => $user->id, 'gateway' => 'wallet', 'status' => 'completed']);
        $this->assertLessThan(5000, (float) $user->balance);
    }

    // ---- Domains ---------------------------------------------------------------

    public function test_priced_domain_debits_balance_and_requires_funds(): void
    {
        $user = $this->customer('starter');
        $this->price('alpha.example.com', 'domain_price_yearly', '150.00');

        $this->actingAs($user)->post('/dashboard/domains', ['domain' => $this->domain('alpha.example.com')->public_id, 'label' => 'paid', 'years' => 2])->assertSessionHasErrors();
        $this->assertDatabaseMissing('subdomains', ['label' => 'paid']);

        $this->fund($user, '500.00');
        $this->actingAs($user)->post('/dashboard/domains', ['domain' => $this->domain('alpha.example.com')->public_id, 'label' => 'paid', 'years' => 2])->assertRedirect();
        $sub = Subdomain::where('label', 'paid')->firstOrFail();
        $this->assertSame('200.00', (string) $user->refresh()->balance);
        $this->assertTrue($sub->expires_at->between(now()->addYears(2)->subDay(), now()->addYears(2)->addDay()));
        $this->assertNotNull($sub->purchased_at);

        $this->actingAs($user)->get('/dashboard/domains')->assertOk()->assertSee('paid.alpha.example.com')->assertSee('Manage Domain')->assertDontSee('Subdomain');
        foreach (['overview', 'dns', 'nameservers', 'configuration', 'renewal', 'activity'] as $tab) {
            $this->actingAs($user)->get('/dashboard/domains/'.$sub->public_id.'?tab='.$tab)->assertOk()->assertDontSee('Subdomain');
        }
    }

    public function test_domain_renewal_and_expiry_without_deletion(): void
    {
        $user = $this->customer('starter');
        $this->price('alpha.example.com', 'domain_price_yearly', '100.00');
        $this->fund($user, '100.00');
        $sub = app(SubdomainService::class)->create($user, $this->domain('alpha.example.com'), 'renewme')['subdomain'] ?? Subdomain::where('label', 'renewme')->firstOrFail();
        $sub = Subdomain::where('label', 'renewme')->firstOrFail();
        $before = $sub->expires_at;

        $this->actingAs($user)->post('/dashboard/domains/'.$sub->public_id.'/renew', ['years' => 1])->assertSessionHasErrors();
        $this->fund($user, '100.00');
        $this->actingAs($user)->post('/dashboard/domains/'.$sub->public_id.'/renew', ['years' => 1])->assertRedirect();
        $this->assertTrue($sub->refresh()->expires_at->greaterThan($before->copy()->addMonths(11)));

        // Expire it: no balance, no auto-renew → status expired, row kept.
        $sub->forceFill(['expires_at' => now()->subMinute(), 'auto_renew' => false])->save();
        app(DomainLifecycleService::class)->processExpirations();
        $this->assertSame('expired', $sub->refresh()->status);
        $this->assertDatabaseHas('subdomains', ['id' => $sub->id, 'deleted_at' => null]);
    }

    public function test_custom_nameservers_validation(): void
    {
        $user = $this->customer('starter');
        app(SubdomainService::class)->create($user, $this->domain('alpha.example.com'), 'nsdemo');
        $sub = Subdomain::where('label', 'nsdemo')->firstOrFail();
        $url = '/dashboard/domains/'.$sub->public_id.'/nameservers';

        $this->actingAs($user)->post($url, ['mode' => 'custom', 'nameservers' => ['ns1.host.example', 'ns2.host.example']])->assertSessionHasErrors('confirm');
        $this->actingAs($user)->post($url, ['mode' => 'custom', 'nameservers' => ['ns1.host.example'], 'confirm' => '1'])->assertSessionHasErrors();
        $this->actingAs($user)->post($url, ['mode' => 'custom', 'nameservers' => ['ns1.host.example', 'ns2.host.example'], 'confirm' => '1'])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('custom', $sub->refresh()->nameserver_mode);
        $this->assertSame(['ns1.host.example', 'ns2.host.example'], $sub->nameservers);
    }

    public function test_other_customer_cannot_manage_domain(): void
    {
        $owner = $this->customer('starter');
        app(SubdomainService::class)->create($owner, $this->domain('alpha.example.com'), 'mine');
        $sub = Subdomain::where('label', 'mine')->firstOrFail();
        $other = $this->customer('starter');
        $this->actingAs($other)->get('/dashboard/domains/'.$sub->public_id)->assertForbidden();
        $this->actingAs($other)->post('/dashboard/domains/'.$sub->public_id.'/renew', ['years' => 1])->assertForbidden();
    }

    public function test_customers_cannot_add_parent_domains(): void
    {
        $user = $this->customer('business');
        $this->actingAs($user)->get('/admin/domains/create')->assertForbidden();
        $this->actingAs($user)->post('/admin/domains', ['name' => 'mine.example.org'])->assertForbidden();
    }

    // ---- Mail + webmail ----------------------------------------------------------

    private function mailbox($user, string $local = 'hello', string $password = 'Secret12345'): Mailbox
    {
        app(MailboxService::class)->create($user, $this->domain('beta.example.com'), $local, 'mailbox', null, $password);

        return Mailbox::where('address', $local.'@beta.example.com')->firstOrFail();
    }

    public function test_customer_creates_mailbox_and_signs_in_to_webmail(): void
    {
        $user = $this->customer('starter');
        $this->actingAs($user)->post('/dashboard/mail', [
            'domain' => $this->domain('beta.example.com')->public_id, 'local_part' => 'team', 'type' => 'mailbox',
            'password' => 'Secret12345', 'password_confirmation' => 'Secret12345',
        ])->assertRedirect()->assertSessionHasNoErrors();
        $box = Mailbox::where('address', 'team@beta.example.com')->firstOrFail();
        $this->assertSame('active', $box->status);
        $this->actingAs($user)->get('/dashboard/mail')->assertOk()->assertSee('team@beta.example.com')->assertSee('Manage Mail');

        // Password sign-in (separate guard)
        auth('web')->logout();
        $this->post('/webmail/login', ['email' => 'team@beta.example.com', 'password' => 'wrong'])->assertSessionHasErrors();
        $this->post('/webmail/login', ['email' => 'team@beta.example.com', 'password' => 'Secret12345'])->assertRedirect('/webmail');
        $this->get('/webmail/folder/inbox')->assertOk()->assertSee('team@beta.example.com');
        foreach (['starred', 'important', 'sent', 'drafts', 'all', 'archive', 'spam', 'trash'] as $f) {
            $this->get('/webmail/folder/'.$f)->assertOk();
        }
        $this->get('/webmail/compose')->assertOk();
        $this->get('/webmail/settings')->assertOk();
    }

    public function test_sso_link_only_works_for_owner(): void
    {
        $owner = $this->customer('starter');
        $box = $this->mailbox($owner);
        $url = URL::temporarySignedRoute('webmail.sso', now()->addMinutes(2), ['mailbox' => $box->public_id]);
        $this->actingAs($this->customer('starter'))->get($url)->assertForbidden();
        $this->actingAs($owner)->get($url)->assertRedirect('/webmail');
        $this->actingAs($owner)->get('/dashboard/mail/accounts/'.$box->public_id.'/open')->assertRedirect();
    }

    public function test_local_delivery_reply_forward_labels_and_trash(): void
    {
        Storage::fake('local');
        $user = $this->customer('starter');
        $a = $this->mailbox($user, 'alice');
        $b = $this->mailbox($user, 'bob');

        $this->actingAs($a, 'webmail');
        $this->post('/webmail/send', [
            'to' => 'bob@beta.example.com', 'subject' => 'Plan', 'html' => '<p>Hi <b>Bob</b><script>x()</script></p>',
            'attachments' => [UploadedFile::fake()->create('notes.pdf', 12, 'application/pdf')],
        ])->assertRedirect()->assertSessionHasNoErrors();

        $this->assertSame(1, MailMessage::where('mailbox_id', $a->id)->where('folder', 'sent')->count());
        $in = MailMessage::where('mailbox_id', $b->id)->where('folder', 'inbox')->firstOrFail();
        $this->assertStringNotContainsString('<script', (string) $in->body_html);
        $this->assertTrue($in->has_attachments);

        // Bob reads, replies, labels, stars, trashes and restores.
        $this->actingAs($b, 'webmail');
        $this->get('/webmail/message/'.$in->public_id)->assertOk()->assertSee('Plan')->assertSee('notes.pdf');
        $this->get('/webmail/message/'.$in->public_id.'/body')->assertOk()->assertHeader('Content-Security-Policy');
        $this->assertTrue($in->refresh()->is_read);
        $this->get('/webmail/compose?reply='.$in->public_id)->assertOk()->assertSee('Re: Plan');
        $this->get('/webmail/compose?forward='.$in->public_id)->assertOk()->assertSee('Fwd: Plan');
        $this->post('/webmail/send', ['to' => 'alice@beta.example.com', 'subject' => 'Re: Plan', 'html' => '<p>OK</p>', 'in_reply_to' => $in->public_id])->assertRedirect();
        $reply = MailMessage::where('mailbox_id', $a->id)->where('folder', 'inbox')->firstOrFail();
        $this->assertSame($in->thread_key, MailMessage::where('mailbox_id', $b->id)->where('folder', 'sent')->first()->thread_key);
        $this->assertSame('Re: Plan', $reply->subject);

        $this->post('/webmail/labels', ['name' => 'Projects', 'color' => 'sky'])->assertRedirect();
        $label = $b->labels()->firstOrFail();
        $this->post('/webmail/actions', ['ids' => [$in->public_id], 'action' => 'label', 'label' => $label->public_id])->assertRedirect();
        $this->get('/webmail/label/'.$label->public_id)->assertOk()->assertSee('Plan');
        $this->postJson('/webmail/message/'.$in->public_id.'/star')->assertJson(['starred' => true]);
        $this->get('/webmail/folder/starred')->assertSee('Plan');
        $this->get('/webmail/folder/inbox?q=from:alice')->assertSee('Plan');
        $this->get('/webmail/folder/inbox?q=has:attachment')->assertSee('Plan');

        $this->post('/webmail/actions', ['ids' => [$in->public_id], 'action' => 'trash'])->assertRedirect();
        $this->assertSame('trash', $in->refresh()->folder);
        $this->post('/webmail/actions', ['ids' => [$in->public_id], 'action' => 'restore'])->assertRedirect();
        $this->assertSame('inbox', $in->refresh()->folder);

        // Drafts
        $this->postJson('/webmail/send', ['intent' => 'draft', 'subject' => 'Later', 'html' => '<p>wip</p>'])->assertOk()->assertJsonStructure(['draft']);
        $this->assertSame(1, MailMessage::where('mailbox_id', $b->id)->where('folder', 'drafts')->count());

        // Mailbox isolation
        $this->get('/webmail/message/'.$reply->public_id)->assertNotFound();
    }

    public function test_external_send_without_smtp_is_saved_and_marked_failed(): void
    {
        $user = $this->customer('starter');
        $a = $this->mailbox($user, 'alice');
        $this->actingAs($a, 'webmail')->post('/webmail/send', ['to' => 'someone@example.net', 'subject' => 'Hi', 'html' => '<p>x</p>'])->assertRedirect();
        $m = MailMessage::where('mailbox_id', $a->id)->where('folder', 'sent')->firstOrFail();
        $this->assertSame('failed', $m->delivery_status);
        $this->assertStringContainsString('outgoing mail server is not configured', (string) $m->delivery_error);
    }

    public function test_priced_mailbox_debits_balance(): void
    {
        $user = $this->customer('starter');
        $this->price('beta.example.com', 'mailbox_price_yearly', '75.00');
        $this->actingAs($user)->post('/dashboard/mail', [
            'domain' => $this->domain('beta.example.com')->public_id, 'local_part' => 'paid', 'type' => 'mailbox',
            'password' => 'Secret12345', 'password_confirmation' => 'Secret12345',
        ])->assertSessionHasErrors();
        $this->fund($user, '80.00');
        $this->actingAs($user)->post('/dashboard/mail', [
            'domain' => $this->domain('beta.example.com')->public_id, 'local_part' => 'paid', 'type' => 'mailbox',
            'password' => 'Secret12345', 'password_confirmation' => 'Secret12345',
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('5.00', (string) $user->refresh()->balance);
    }

    public function test_admin_sets_prices_and_adjusts_balance(): void
    {
        $admin = $this->admin();
        $d = $this->domain('alpha.example.com');
        $this->actingAs($admin)->put('/admin/domains/'.$d->public_id.'/pricing', ['domain_price_yearly' => '120', 'mailbox_price_yearly' => ''])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('120.00', (string) $d->capabilities->refresh()->domain_price_yearly);
        $this->assertSame('0.00', (string) $d->capabilities->mailbox_price_yearly);

        $user = $this->customer('starter');
        $this->actingAs($admin)->get('/admin/customers/'.$user->public_id)->assertOk()->assertSee('Apply adjustment');
        $this->actingAs($admin)->post('/admin/customers/'.$user->public_id.'/wallet', ['direction' => 'credit', 'amount' => '300', 'reason' => 'Goodwill'])->assertRedirect()->assertSessionHasNoErrors();
        $this->actingAs($admin)->post('/admin/customers/'.$user->public_id.'/wallet', ['direction' => 'debit', 'amount' => '500', 'reason' => 'Too much'])->assertSessionHasErrors();
        $this->assertSame('300.00', (string) $user->refresh()->balance);
        $this->assertDatabaseHas('audit_logs', ['action' => 'wallet.adjusted']);
        $this->actingAs($this->customer('starter'))->post('/admin/customers/'.$user->public_id.'/wallet', ['direction' => 'credit', 'amount' => '1', 'reason' => 'self'])->assertForbidden();
    }
}
