<?php

namespace Tests\Feature;

use App\Models\CloudflareConnection;
use App\Models\CloudflareZone;
use App\Models\DnsRecord;
use App\Models\Subdomain;
use App\Services\Cloudflare\CloudflareClient;
use App\Services\Domains\DomainService;
use App\Services\Mail\BuiltInMail;
use App\Services\Mail\MailRoutingService;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class CloudflareTokenFixesTest extends TestCase
{
    private const API = 'https://api.cloudflare.com/client/v4';

    private function setup_(): array
    {
        $c = CloudflareConnection::create(['name' => 'Main', 'type' => 'platform', 'auth_type' => 'api_token', 'api_token' => 'old-token-0123456789abcdef', 'account_id' => 'acc1', 'status' => 'active']);
        $zone = CloudflareZone::create(['cloudflare_connection_id' => $c->id, 'zone_id' => 'z1', 'name' => 'quickly.test', 'status' => 'active', 'name_servers' => ['riya.ns.cloudflare.com']]);
        $domain = app(DomainService::class)->createPlatformDomain(['name' => 'quickly.test', 'cloudflare_zone_id' => $zone->id, 'status' => 'active'], $this->admin());

        return [$c, $zone, $domain];
    }

    public function test_permission_error_names_the_missing_permission(): void
    {
        $this->assertSame('Zone → DNS → Edit', CloudflareClient::permissionFor('/zones/z1/dns_records'));
        $this->assertSame('Account → Workers KV Storage → Edit', CloudflareClient::permissionFor('/accounts/a/storage/kv/namespaces'));
        Http::fake(['*' => Http::response(['success' => false, 'errors' => [['code' => 10000, 'message' => 'Authentication error']]], 403)]);
        try {
            (new CloudflareClient('t', 'acc1'))->createDnsRecord('z1', ['type' => 'A', 'name' => 'x', 'content' => '1.1.1.1']);
            $this->fail('expected an error');
        } catch (\App\Exceptions\ProviderException $e) {
            $this->assertStringContainsString('Zone → DNS → Edit', $e->safeMessage);
        }
    }

    public function test_check_permissions_and_replace_token_retries_failed_setups(): void
    {
        [$c, , $domain] = $this->setup_();
        config(['services.cloudflare.driver' => 'cloudflare']);
        $sub = Subdomain::create(['domain_id' => $domain->id, 'user_id' => $this->customer()->id, 'label' => 'vdvv', 'fqdn' => 'vdvv.quickly.test', 'status' => 'failed', 'record_type' => 'CNAME', 'target' => 'quickly.test', 'last_error' => 'Cloudflare rejected the API token']);

        $fixed = false;
        Http::fake(function (\Illuminate\Http\Client\Request $r) use (&$fixed) {
            if (! $fixed && str_contains($r->url(), '/dns_records')) {
                return Http::response(['success' => false, 'errors' => [['code' => 10000, 'message' => 'Authentication error']]], 403);
            }

            $list = $r->method() === 'GET' && (str_contains($r->url(), '/dns_records') || preg_match('#/zones(\?|$)#', $r->url()));
            $record = ['id' => 'rec1', 'type' => 'CNAME', 'name' => 'vdvv.quickly.test', 'content' => 'quickly.test', 'ttl' => 1, 'proxied' => false];

            return Http::response(['success' => true, 'errors' => [], 'result' => $list ? [] : (str_contains($r->url(), '/dns_records') ? $record : ['status' => 'active', 'id' => 'rec1'])]);
        });
        $this->actingAs($this->admin())->post(route('admin.cloudflare.permissions', $c))->assertSessionHas('cf_permissions');
        $checks = collect(session('cf_permissions')['checks'])->pluck('ok', 'permission');
        $this->assertFalse($checks['Zone → DNS → Edit']);
        $this->assertTrue($checks['Zone → Zone (read)']);

        $fixed = true;
        $this->actingAs($this->admin())->put(route('admin.cloudflare.token', $c), ['api_token' => 'new-token-0123456789abcdef'])->assertSessionHas('success');
        $this->assertSame('new-token-0123456789abcdef', $c->fresh()->api_token);
        $this->assertNotSame('failed', $sub->fresh()->status, 'failed customer domain is set up again');
    }

    public function test_placeholder_mx_is_removed_and_never_published(): void
    {
        [, , $domain] = $this->setup_();
        BuiltInMail::profile()->update(['dns_records' => [['type' => 'MX', 'name' => '@', 'content' => 'mx.mail-server.example', 'priority' => 10, 'purpose' => 'mail_mx']]]);
        $this->assertSame([], BuiltInMail::profile()->dns_records, 'MX stripped from the built-in profile');

        $md = BuiltInMail::enableForDomain($domain, $this->admin());
        $row = DnsRecord::create(['mail_domain_id' => $md->id, 'domain_id' => $domain->id, 'type' => 'MX', 'name' => 'quickly.test', 'content' => 'mx.mail-server.example', 'priority' => 10, 'purpose' => 'mail_mx', 'is_critical' => true, 'status' => 'active', 'ttl' => 1]);
        $this->assertSame(1, app(MailRoutingService::class)->removePlaceholderMx($md->fresh()));
        $this->assertSame('deleted', $row->fresh()->status);

        $this->actingAs($this->admin())->get(route('admin.mail-server'))->assertOk()->assertSee('*@quickly.test')->assertDontSee('$md->domain', false);
    }

    public function test_bulk_addresses_opened_directly_go_back_to_the_list(): void
    {
        $this->actingAs($this->admin())->get('/admin/domains/bulk')->assertRedirect(route('admin.domains'));
        $this->actingAs($this->admin())->get('/admin/domains/bulk/preview')->assertRedirect(route('admin.domains'));
    }
}
