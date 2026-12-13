<?php

namespace Tests\Feature;

use App\Exceptions\ProviderException;
use App\Services\Cloudflare\CloudflareClient;
use App\Services\Cloudflare\CloudflareDnsProvider;
use App\Services\Dns\DnsRecordData;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** Checks the exact HTTP requests sent to the Cloudflare API v4 and how its answers are handled. */
class CloudflareClientContractTest extends TestCase
{
    private const API = 'https://api.cloudflare.com/client/v4';

    private function ok(array $result, array $info = []): array
    {
        return ['success' => true, 'errors' => [], 'messages' => [], 'result' => $result] + ($info ? ['result_info' => $info] : []);
    }

    private function provider(): CloudflareDnsProvider
    {
        return new CloudflareDnsProvider(new CloudflareClient('test-token-123', 'acc_1'));
    }

    public function test_create_record_request_shape(): void
    {
        Http::fake([self::API.'/zones/z1/dns_records' => Http::response($this->ok(['id' => 'r1', 'type' => 'CNAME', 'name' => 'Shop.Alpha.Example.com', 'content' => 'edge.example.net', 'ttl' => 1, 'proxied' => true, 'comment' => 'c']))]);

        $rec = $this->provider()->createRecord('z1', new DnsRecordData('CNAME', 'shop.alpha.example.com', 'edge.example.net', 1, true, null, null, str_repeat('x', 150)));

        $this->assertSame('r1', $rec->id);
        $this->assertSame('shop.alpha.example.com', $rec->name);
        Http::assertSent(function (Request $r) {
            $b = $r->data();

            return $r->method() === 'POST' && $r->url() === self::API.'/zones/z1/dns_records'
                && $r->hasHeader('Authorization', 'Bearer test-token-123')
                && $b['type'] === 'CNAME' && $b['name'] === 'shop.alpha.example.com' && $b['content'] === 'edge.example.net'
                && $b['ttl'] === 1 && $b['proxied'] === true && strlen($b['comment']) === 100 && ! isset($b['priority']);
        });
    }

    public function test_mx_and_ns_records_are_never_sent_with_proxied(): void
    {
        Http::fake(['*' => Http::response($this->ok(['id' => 'r2', 'type' => 'MX', 'name' => 'a.example.com', 'content' => 'mx.example.net', 'ttl' => 3600, 'priority' => 10]))]);
        $this->provider()->createRecord('z1', new DnsRecordData('MX', 'a.example.com', 'mx.example.net', 3600, true, 10));
        $this->provider()->createRecord('z1', new DnsRecordData('NS', 'a.example.com', 'ns1.host.example', 3600, true));
        Http::assertSent(fn (Request $r) => $r->data()['type'] === 'MX' && $r->data()['priority'] === 10 && ! array_key_exists('proxied', $r->data()));
        Http::assertSent(fn (Request $r) => $r->data()['type'] === 'NS' && ! array_key_exists('proxied', $r->data()));
    }

    public function test_update_uses_put_and_delete_tolerates_missing_record(): void
    {
        Http::fake([
            self::API.'/zones/z1/dns_records/r1' => Http::sequence()
                ->push($this->ok(['id' => 'r1', 'type' => 'A', 'name' => 'a.example.com', 'content' => '203.0.113.9', 'ttl' => 1]))
                ->push(['success' => false, 'errors' => [['code' => 81044, 'message' => 'Record does not exist.']]], 404),
        ]);
        $this->provider()->updateRecord('z1', 'r1', new DnsRecordData('A', 'a.example.com', '203.0.113.9'));
        $this->provider()->deleteRecord('z1', 'r1'); // already gone: no exception
        Http::assertSent(fn (Request $r) => $r->method() === 'PUT' && $r->data()['content'] === '203.0.113.9');
        Http::assertSent(fn (Request $r) => $r->method() === 'DELETE');
    }

    public function test_zone_listing_follows_pages_and_filters_by_account(): void
    {
        Http::fake([
            self::API.'/zones?page=1*' => Http::response($this->ok([['id' => 'z1', 'name' => 'a.example.com']], ['page' => 1, 'total_pages' => 2])),
            self::API.'/zones?page=2*' => Http::response($this->ok([['id' => 'z2', 'name' => 'b.example.com']], ['page' => 2, 'total_pages' => 2])),
        ]);
        $zones = (new CloudflareClient('t', 'acc_1'))->listZones();
        $this->assertSame(['z1', 'z2'], array_column($zones, 'id'));
        Http::assertSent(fn (Request $r) => str_contains($r->url(), 'account.id=acc_1') && str_contains($r->url(), 'per_page=50'));
    }

    public function test_errors_become_safe_messages_and_retryability(): void
    {
        $cases = [
            [403, [['code' => 10000, 'message' => 'Authentication error']], 'is missing the permission “Zone → DNS → Edit”', false],
            [400, [['code' => 81053, 'message' => 'An A, AAAA, or CNAME record with that host already exists.']], 'conflicting DNS record', false],
            [429, [['code' => 971, 'message' => 'Please wait']], 'rate limit', true],
            [502, [], 'temporarily unavailable', true],
        ];
        foreach ($cases as [$status, $errors, $text, $retry]) {
            Http::swap(new Factory);
            Http::fake(['*' => Http::response(['success' => false, 'errors' => $errors], $status)]);
            try {
                $this->provider()->createRecord('z1', new DnsRecordData('A', 'x.example.com', '203.0.113.1'));
                $this->fail("HTTP {$status} must throw");
            } catch (ProviderException $e) {
                $this->assertStringContainsString($text, $e->safeMessage);
                $this->assertSame($retry, $e->retryable, "retryable for {$status}");
                $this->assertStringNotContainsString('test-token', $e->safeMessage);
            }
        }
    }

    public function test_network_failure_is_retryable(): void
    {
        Http::fake(fn () => throw new ConnectionException('timeout'));
        try {
            $this->provider()->createRecord('z1', new DnsRecordData('A', 'x.example.com', '203.0.113.1'));
            $this->fail('must throw');
        } catch (ProviderException $e) {
            $this->assertTrue($e->retryable);
        }
    }

    public function test_token_verification_endpoint(): void
    {
        // User token: verified on /user/tokens/verify even when the account id is known.
        Http::fake([self::API.'/user/tokens/verify' => Http::response($this->ok(['id' => 'tok', 'status' => 'active']))]);
        $this->assertSame('active', (new CloudflareClient('t', 'acc_1'))->verifyToken()['status']);
        Http::swap(new Factory);
        // Account-owned token: the user endpoint refuses it, the account endpoint accepts it.
        Http::fake([
            self::API.'/user/tokens/verify' => Http::response(['success' => false, 'errors' => [['code' => 1000, 'message' => 'Invalid API Token']]], 401),
            self::API.'/accounts/acc_1/tokens/verify' => Http::response($this->ok(['id' => 'tok', 'status' => 'active'])),
        ]);
        $this->assertSame('active', (new CloudflareClient('t', 'acc_1'))->verifyToken()['status']);
        Http::swap(new Factory);
        Http::fake([self::API.'/user/tokens/verify' => Http::response($this->ok(['id' => 'tok', 'status' => 'active']))]);
        $this->assertSame('active', (new CloudflareClient('t'))->verifyToken()['status']);
    }
}
