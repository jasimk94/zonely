<?php

namespace Tests\Feature;

use App\Models\CloudflareConnection;
use App\Models\CloudflareZone;
use App\Models\Domain;
use App\Models\MailDomain;
use App\Services\Domains\DomainCapabilityService;
use App\Services\Domains\DomainService;
use App\Services\Mail\BuiltInMail;
use App\Services\Mail\MailboxService;
use App\Services\Mail\MailRoutingService;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class BuiltInMailTest extends TestCase
{
    private const API = 'https://api.cloudflare.com/client/v4';

    /** A domain linked to an active Cloudflare zone, with Mail off and no mail domain yet. */
    private function zonedDomain(string $status = 'active'): Domain
    {
        $connection = CloudflareConnection::create(['name' => 'Main', 'type' => 'platform', 'auth_type' => 'api_token', 'api_token' => 'cf-test-token', 'account_id' => 'acc1', 'status' => 'active']);
        $zone = CloudflareZone::create(['cloudflare_connection_id' => $connection->id, 'zone_id' => 'zone-mail', 'name' => 'mailzone.test', 'status' => $status, 'name_servers' => []]);
        $domain = app(DomainService::class)->createPlatformDomain([
            'name' => 'mailzone.test', 'cloudflare_zone_id' => $zone->id, 'status' => 'active',
        ], $this->admin());

        return Domain::with('capabilities')->findOrFail($domain->id);
    }

    private function ok(array $result = []): array
    {
        return ['success' => true, 'errors' => [], 'messages' => [], 'result' => $result];
    }

    public function test_turning_mail_on_attaches_built_in_server_and_sets_up_cloudflare(): void
    {
        $domain = $this->zonedDomain();

        $this->actingAs($this->admin())->put(route('admin.domains.capabilities', $domain), ['mail_enabled_present' => 1, 'mail_enabled' => 1])->assertRedirect();

        $domain->refresh()->load('capabilities', 'mailDomain.provider');
        $this->assertTrue($domain->capabilities->mail_enabled);
        $this->assertTrue($domain->capabilities->mailbox_enabled, 'email accounts are offered by default');
        $this->assertTrue($domain->capabilities->forwarding_enabled);
        $this->assertSame('local_mail', $domain->mailDomain->provider->driver);
        $this->assertSame('active', $domain->mailDomain->routing_status);

        $this->actingAs($this->admin())->get(route('admin.domains.show', $domain))->assertOk()->assertSee('Receiving mail')->assertSee('Run mail setup again');
        $this->actingAs($this->admin())->get(route('admin.mail-server'))->assertOk()->assertSee('mailzone.test')->assertSee('Receiving');
    }

    public function test_setup_fails_clearly_without_an_active_zone(): void
    {
        $domain = $this->zonedDomain('pending');
        $md = BuiltInMail::enableForDomain($domain, $this->admin())->refresh();

        $this->assertSame('failed', $md->routing_status);
        $this->assertStringContainsString('not active yet', $md->routing_error);
    }

    public function test_real_cloudflare_calls_deploy_worker_enable_routing_and_catch_all(): void
    {
        $domain = $this->zonedDomain();
        BuiltInMail::enableForDomain($domain, $this->admin()); // fake driver during setup
        $md = MailDomain::where('domain_id', $domain->id)->firstOrFail();
        $md->domain->zone->connection->update(['settings' => []]);

        config(['services.cloudflare.driver' => 'cloudflare']);
        Http::fake([
            self::API.'/accounts/acc1/storage/kv/namespaces?*' => Http::response($this->ok([])),
            self::API.'/accounts/acc1/storage/kv/namespaces' => Http::response($this->ok(['id' => 'kv-1', 'title' => BuiltInMail::KV_TITLE])),
            self::API.'/accounts/acc1/workers/scripts/zonely-mail' => Http::response($this->ok(['id' => 'zonely-mail'])),
            self::API.'/zones/zone-mail/email/routing/dns' => Http::response($this->ok()),
            self::API.'/zones/zone-mail/email/routing/rules/catch_all' => Http::response($this->ok(['enabled' => true])),
            self::API.'/zones/zone-mail/email/routing' => Http::response($this->ok(['enabled' => false])),
        ]);

        $routing = app(MailRoutingService::class);
        $this->assertSame('active', $routing->setup($md->fresh())->routing_status);

        Http::assertSent(function (Request $r) {
            return $r->method() === 'PUT' && str_ends_with($r->url(), '/workers/scripts/zonely-mail')
                && str_contains($r->body(), 'ZONELY_SECRET') && str_contains($r->body(), 'secret_text')
                && str_contains($r->body(), BuiltInMail::inboundUrl())
                // http://localhost is not public: pull mode through the KV namespace.
                && str_contains($r->body(), '"name":"MAIL_QUEUE"') && str_contains($r->body(), 'kv-1')
                && str_contains($r->body(), '"name":"ZONELY_PUSH","text":"0"');
        });
        $this->assertSame('kv-1', $md->domain->zone->connection->fresh()->settings['mail_kv_namespace']);
        Http::assertSent(fn (Request $r) => $r->method() === 'POST' && str_ends_with($r->url(), '/email/routing/dns'));
        Http::assertSent(fn (Request $r) => $r->method() === 'PUT' && str_ends_with($r->url(), '/rules/catch_all')
            && $r['matchers'] === [['type' => 'all']] && $r['actions'] === [['type' => 'worker', 'value' => ['zonely-mail']]]);
        Http::assertNotSent(fn (Request $r) => str_contains($r->url(), 'cf-test-token') || str_contains($r->body(), 'cf-test-token'));

        // A second run does not upload the unchanged Worker again.
        $uploads = fn () => collect(Http::recorded())->filter(fn ($p) => str_contains($p[0]->url(), '/workers/scripts/'))->count();
        $before = $uploads();
        $routing->setup($md->fresh());
        $this->assertSame($before, $uploads());
    }

    public function test_without_kv_permission_cloudflare_part_is_still_set_up(): void
    {
        $domain = $this->zonedDomain();
        BuiltInMail::enableForDomain($domain, $this->admin());
        $md = MailDomain::where('domain_id', $domain->id)->firstOrFail();
        $md->domain->zone->connection->update(['settings' => []]);

        config(['services.cloudflare.driver' => 'cloudflare']);
        Http::fake([
            self::API.'/accounts/acc1/storage/kv/*' => Http::response(['success' => false, 'errors' => [['code' => 10000, 'message' => 'Authentication error']]], 403),
            self::API.'/accounts/acc1/workers/scripts/zonely-mail' => Http::response($this->ok(['id' => 'zonely-mail'])),
            self::API.'/zones/zone-mail/email/routing/dns' => Http::response($this->ok()),
            self::API.'/zones/zone-mail/email/routing/rules/catch_all' => Http::response($this->ok(['enabled' => true])),
            self::API.'/zones/zone-mail/email/routing' => Http::response($this->ok(['enabled' => false])),
        ]);

        $md = app(MailRoutingService::class)->setup($md->fresh());

        $this->assertSame('failed', $md->routing_status);
        $this->assertStringContainsString('One step left', $md->routing_error);
        $this->assertStringContainsString('Workers KV Storage', $md->routing_error);
        Http::assertSent(fn (Request $r) => $r->method() === 'POST' && str_ends_with($r->url(), '/email/routing/dns'));
        Http::assertSent(fn (Request $r) => $r->method() === 'PUT' && str_ends_with($r->url(), '/rules/catch_all'));
    }

    public function test_cloudflare_error_is_shown_without_the_token(): void
    {
        $domain = $this->zonedDomain();
        BuiltInMail::enableForDomain($domain, $this->admin());
        $md = MailDomain::where('domain_id', $domain->id)->firstOrFail();
        $md->domain->zone->connection->update(['settings' => []]);

        config(['services.cloudflare.driver' => 'cloudflare']);
        Http::fake(['*' => Http::response(['success' => false, 'errors' => [['code' => 10000, 'message' => 'Authentication error']], 'result' => null], 403)]);

        $md = app(MailRoutingService::class)->setup($md->fresh());
        $this->assertSame('failed', $md->routing_status);
        $this->assertNotEmpty($md->routing_error);
        $this->assertStringNotContainsString('cf-test-token', $md->routing_error);
    }

    public function test_creating_an_email_account_runs_setup_when_routing_is_not_ready(): void
    {
        $domain = $this->zonedDomain();
        BuiltInMail::enableForDomain($domain, $this->admin());
        $domain->refresh()->load('capabilities');
        app(DomainCapabilityService::class)->update($domain, ['mail_enabled' => true, 'mailbox_enabled' => true], [], $this->admin());
        $md = MailDomain::where('domain_id', $domain->id)->firstOrFail();
        $md->update(['routing_status' => 'failed', 'routing_error' => 'old']);

        [$mailbox] = app(MailboxService::class)->create($this->customer(), $domain->refresh(), 'hello');

        $this->assertSame('hello@mailzone.test', $mailbox->address);
        $this->assertSame('active', $mailbox->status);
        $this->assertSame('active', $md->fresh()->routing_status, 'mail routing was set up again');
        $this->assertSame(BuiltInMail::storageMb(), $mailbox->quota_mb);
    }

    public function test_admin_mail_server_settings(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin)->get(route('admin.mail-server'))->assertOk()->assertSee('Mail server')->assertDontSee('Mail providers');

        $this->actingAs($admin)->put(route('admin.mail-server.update'), [
            'storage_mb' => 2048,
            'worker_name' => 'my-mail',
            'records' => [
                ['purpose' => 'mail_dkim', 'type' => 'TXT', 'name' => 'mail._domainkey', 'content' => 'v=DKIM1; p=abc'],
                ['purpose' => 'mail_other', 'type' => 'MX', 'name' => '@', 'content' => 'mx.example.net'],
                ['purpose' => 'mail_dkim', 'type' => '', 'name' => '', 'content' => ''],
            ],
        ])->assertRedirect()->assertSessionHas('success');

        $this->assertSame(2048, BuiltInMail::storageMb());
        $this->assertSame('my-mail', BuiltInMail::workerName());
        $records = BuiltInMail::profile()->dns_records;
        $this->assertCount(1, $records, 'MX is managed by Cloudflare Email Routing; empty rows skipped');
        $this->assertSame('mail._domainkey', $records[0]['name']);

        $old = BuiltInMail::inboundSecret();
        $this->actingAs($admin)->post(route('admin.mail-server.secret'))->assertRedirect();
        $this->assertNotSame($old, BuiltInMail::inboundSecret());

        $this->actingAs($this->customer())->get(route('admin.mail-server'))->assertForbidden();
    }

    public function test_pull_mode_fetches_mail_stored_in_cloudflare_and_delivers_it(): void
    {
        $domain = $this->zonedDomain();
        BuiltInMail::enableForDomain($domain, $this->admin());
        app(DomainCapabilityService::class)->update($domain->refresh()->load('capabilities'), ['mail_enabled' => true, 'mailbox_enabled' => true], [], $this->admin());
        [$mailbox] = app(MailboxService::class)->create($this->customer(), $domain->refresh(), 'inbox');
        $domain->zone->connection->update(['settings' => ['mail_kv_namespace' => 'kv-1']]);

        config(['services.cloudflare.driver' => 'cloudflare']);
        $raw = "From: Sender <sender@outside.example>\r\nTo: inbox@mailzone.test\r\nSubject: Pulled from Cloudflare\r\nMessage-ID: <p1@outside.example>\r\n\r\nHello from KV.\r\n";
        $base = self::API.'/accounts/acc1/storage/kv/namespaces/kv-1';
        Http::fake([
            $base.'/keys*' => Http::response($this->ok([['name' => 'msg:1:a', 'metadata' => ['to' => 'inbox@mailzone.test']]])),
            $base.'/values/*' => fn (Request $r) => $r->method() === 'DELETE' ? Http::response($this->ok()) : Http::response($raw, 200, ['Content-Type' => 'application/octet-stream']),
        ]);

        $this->assertSame(1, BuiltInMail::pull());
        $this->assertTrue(\App\Models\MailMessage::where('mailbox_id', $mailbox->id)->where('subject', 'Pulled from Cloudflare')->exists());
        Http::assertSent(fn (Request $r) => $r->method() === 'DELETE' && str_contains($r->url(), '/values/msg%3A1%3Aa'));
        $this->assertSame('pull', BuiltInMail::deliveryMode());

        BuiltInMail::saveSettings(['public_url' => 'https://mail.example.com']);
        $this->assertSame('push', BuiltInMail::deliveryMode());
        $this->assertStringStartsWith('https://mail.example.com/api/v1/inbound/raw/', BuiltInMail::inboundUrl());
    }
}
