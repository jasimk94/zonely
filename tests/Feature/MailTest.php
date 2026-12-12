<?php

namespace Tests\Feature;

use App\Exceptions\ServiceException;
use App\Models\Domain;
use App\Models\EmailMessage;
use App\Models\Mailbox;
use App\Models\MailProviderProfile;
use App\Models\TempInbox;
use App\Services\Domains\DomainCapabilityService;
use App\Services\Mail\MailboxService;
use App\Services\Mail\MailDomainService;
use App\Services\TemporaryMail\TempInboxService;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Spec §6, §7, §22: temp mail, inbound processing, mailboxes through a replaceable provider. */
class MailTest extends TestCase
{
    private int $providerStatus = 200;

    private function inbound(string $recipient, array $extra = [], ?int $ts = null, ?string $secret = null)
    {
        $profile = MailProviderProfile::where('driver', 'local_inbound')->firstOrFail();
        $body = json_encode(['recipient' => $recipient, 'from' => 'sender@example.net', 'subject' => 'Hello', 'text' => 'Code 1234', 'message_id' => uniqid()] + $extra);
        $ts ??= time();
        $sig = hash_hmac('sha256', $ts.'.'.$body, $secret ?? $profile->credentials['inbound_secret']);

        return $this->call('POST', '/api/v1/inbound/mail/'.$profile->public_id, [], [], [], [
            'CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json',
            'HTTP_X_ZONELY_TIMESTAMP' => (string) $ts, 'HTTP_X_ZONELY_SIGNATURE' => $sig,
        ], $body);
    }

    public function test_customer_creates_temp_inbox_and_receives_mail(): void
    {
        $user = $this->customer('free');
        $inbox = app(TempInboxService::class)->create($user, $this->domain('beta.example.com'), '127.0.0.1');
        $this->assertStringEndsWith('@beta.example.com', $inbox->address);
        $this->assertTrue($inbox->expires_at->between(now()->addMinutes(55), now()->addMinutes(65)), 'Free plan lifetime is 1 hour');

        $this->inbound($inbox->address, ['html' => '<p>Hi</p><script>alert(1)</script><a href="javascript:x">x</a>'])->assertStatus(202);
        $this->assertSame(1, $inbox->messages()->count());

        $msg = $inbox->messages()->first();
        $this->actingAs($user)->getJson('/dashboard/mail/temp/'.$inbox->public_id.'/messages')->assertOk()->assertJsonPath('data.0.subject', 'Hello');
        $body = $this->actingAs($user)->get('/dashboard/mail/temp/'.$inbox->public_id.'/messages/'.$msg->public_id.'/body');
        $body->assertOk()->assertHeader('Content-Security-Policy');
        $this->assertStringNotContainsString('<script', $body->getContent());
        $this->assertStringNotContainsString('javascript:', $body->getContent());
    }

    public function test_inbound_rejects_bad_signature_and_stale_timestamp(): void
    {
        $inbox = app(TempInboxService::class)->create($this->customer(), $this->domain('beta.example.com'), '127.0.0.1');

        $this->inbound($inbox->address, [], null, 'wrong-secret-wrong-secret-wrong')->assertStatus(401)->assertJsonPath('error.code', 'invalid_signature');
        $this->inbound($inbox->address, [], time() - 3600)->assertStatus(401);
        $this->assertSame(0, EmailMessage::count());
    }

    public function test_inbound_drops_mail_for_unknown_or_expired_inbox(): void
    {
        // Reported as accepted so senders cannot probe which addresses exist; nothing is stored.
        $this->inbound('nobody@beta.example.com')->assertStatus(202)->assertJsonPath('data.result', 'accepted');

        $inbox = app(TempInboxService::class)->create($this->customer(), $this->domain('beta.example.com'), '127.0.0.1');
        $inbox->update(['expires_at' => now()->subMinute()]);
        $this->inbound($inbox->address)->assertJsonPath('data.result', 'accepted');
        $this->assertSame(0, EmailMessage::count());
    }

    public function test_temp_inbox_limit_per_plan(): void
    {
        $user = $this->customer('free'); // 2 active temp inboxes
        $svc = app(TempInboxService::class);
        $svc->create($user, $this->domain('beta.example.com'), '127.0.0.1');
        $svc->create($user, $this->domain('gamma.example.com'), '127.0.0.1');
        $this->expectException(ServiceException::class);
        $svc->create($user, $this->domain('beta.example.com'), '127.0.0.1');
    }

    public function test_guest_flow_with_per_ip_limit_and_token_access(): void
    {
        $beta = $this->domain('beta.example.com');
        $res = $this->post('/temp-mail', ['domain' => $beta->public_id, 'accept_aup' => 1]);
        $inbox = TempInbox::whereNull('user_id')->firstOrFail();
        $res->assertRedirect(route('temp-mail.inbox', $inbox->access_token));
        $this->get(route('temp-mail.inbox', $inbox->access_token))->assertOk()->assertSee($inbox->address);
        $this->get('/temp-mail/inbox/'.str_repeat('x', 40))->assertNotFound();

        config(['platform.temp_mail.guest_max_per_ip' => 1]);
        $this->post('/temp-mail', ['domain' => $beta->public_id, 'accept_aup' => 1])->assertSessionHasErrors();
        $this->assertSame(1, TempInbox::whereNull('user_id')->count());
    }

    public function test_guest_creation_can_be_disabled(): void
    {
        config(['platform.temp_mail.guest_enabled' => false]);
        $this->post('/temp-mail', ['domain' => $this->domain('beta.example.com')->public_id, 'accept_aup' => 1])->assertSessionHasErrors();
        $this->assertSame(0, TempInbox::count());
    }

    public function test_cleanup_deletes_expired_inboxes_and_messages(): void
    {
        $inbox = app(TempInboxService::class)->create($this->customer(), $this->domain('beta.example.com'), '127.0.0.1');
        $this->inbound($inbox->address);
        $inbox->update(['expires_at' => now()->subDay()]);

        $this->artisan('temp-mail:cleanup')->assertSuccessful();
        $this->assertSame(0, EmailMessage::count());
    }

    private function mailboxDomain(): Domain
    {
        Http::fake(['mail-api.example.net/*' => fn () => Http::response($this->providerStatus === 200 ? ['id' => 'prov-1'] : ['error' => 'down'], $this->providerStatus)]);
        $profile = MailProviderProfile::create([
            'name' => 'Hosted provider', 'driver' => 'http_api', 'capabilities' => ['mailbox', 'forwarding'], 'is_active' => true,
            'settings' => ['base_url' => 'https://mail-api.example.net/v1', 'imap_host' => 'imap.mail-api.example.net', 'imap_port' => 993],
            'credentials' => ['api_token' => 'test-token'],
            'dns_records' => [['type' => 'MX', 'name' => '@', 'content' => 'mx1.mail-api.example.net', 'priority' => 10, 'purpose' => 'mail_mx'],
                ['type' => 'TXT', 'name' => '@', 'content' => 'v=spf1 include:spf.mail-api.example.net -all', 'purpose' => 'mail_spf']],
        ]);
        $domain = $this->domain('gamma.example.com');
        app(DomainCapabilityService::class)->update($domain, ['mailbox_enabled' => true, 'forwarding_enabled' => true], [], $this->admin());
        app(MailDomainService::class)->configure($domain, $profile, $this->admin());

        return $domain->refresh();
    }

    public function test_mailbox_created_through_provider_with_one_time_password(): void
    {
        $domain = $this->mailboxDomain();
        $user = $this->customer('starter');
        [$mailbox, $password] = app(MailboxService::class)->create($user, $domain, 'Hello');

        $this->assertSame('hello@gamma.example.com', $mailbox->address);
        $this->assertSame('active', $mailbox->refresh()->status);
        $this->assertGreaterThanOrEqual(16, strlen($password));
        $this->assertDatabaseMissing('mailboxes', ['id' => $mailbox->id, 'provider_mailbox_id' => $password]);
        Http::assertSent(fn ($r) => str_ends_with($r->url(), '/mailboxes') && $r['address'] === 'hello@gamma.example.com' && $r->hasHeader('Authorization', 'Bearer test-token'));
    }

    public function test_mail_dns_records_come_only_from_provider_profile(): void
    {
        $domain = $this->mailboxDomain();
        $records = app(MailDomainService::class)->requiredRecords($domain->mailDomain->load('provider'));
        $contents = collect($records)->pluck('content')->all();
        $this->assertSame(['mx1.mail-api.example.net', 'v=spf1 include:spf.mail-api.example.net -all'], $contents);
    }

    public function test_free_plan_cannot_create_mailbox_and_reserved_names_blocked(): void
    {
        $domain = $this->mailboxDomain();
        try {
            app(MailboxService::class)->create($this->customer('free'), $domain, 'hello');
            $this->fail('Free plan must not create mailboxes');
        } catch (ServiceException $e) {
            $this->assertContains($e->errorCode, ['quota_exceeded', 'plan_not_permitted', 'product_disabled']);
        }
        $this->expectException(ServiceException::class);
        app(MailboxService::class)->create($this->customer('starter'), $domain, 'postmaster');
    }

    public function test_mailbox_provider_failure_is_reported_not_faked(): void
    {
        $domain = $this->mailboxDomain();
        $this->providerStatus = 500;
        $user = $this->customer('starter');
        try {
            [$mailbox] = app(MailboxService::class)->create($user, $domain, 'broken');
        } catch (\Throwable) {
        }
        $mailbox = Mailbox::where('address', 'broken@gamma.example.com')->first();
        $this->assertTrue($mailbox === null || $mailbox->status !== 'active', 'A provider failure must never show as active');
    }

    public function test_temp_inbox_api_and_ownership(): void
    {
        $owner = $this->customer('starter');
        Sanctum::actingAs($owner);
        $id = $this->postJson('/api/v1/mail/temp-inboxes', ['domain_id' => $this->domain('beta.example.com')->public_id])
            ->assertCreated()->assertJsonPath('success', true)->json('data.id');

        Sanctum::actingAs($this->customer('starter'));
        $res = $this->getJson('/api/v1/mail/temp-inboxes/'.$id)->assertJsonPath('success', false);
        $this->assertContains($res->status(), [403, 404]);
        $this->assertContains($this->deleteJson('/api/v1/mail/temp-inboxes/'.$id)->status(), [403, 404]);
        $this->assertDatabaseHas('temp_inboxes', ['public_id' => $id]);
    }
}
