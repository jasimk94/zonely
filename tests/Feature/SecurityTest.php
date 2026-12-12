<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\CloudflareConnection;
use App\Models\Plan;
use App\Models\Role;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\TemporaryMail\TempInboxService;
use App\Services\Payments\CheckoutService;
use App\Services\Payments\FakeGateway;
use App\Services\Subdomains\SubdomainService;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Spec §19 / §22: tenant isolation, RBAC, secret handling, API entitlement, rate limits. */
class SecurityTest extends TestCase
{
    private function paidInvoice(User $user)
    {
        $checkout = app(CheckoutService::class);
        $order = $checkout->createOrder($user, Plan::where('slug', 'starter')->first(), 'monthly');
        $checkout->startPayment($order);
        $payment = $order->payments()->latest('id')->first();
        $this->actingAs($user)->get(str_replace(url('/'), '', FakeGateway::authorize($payment->gateway_payment_id, 'success')));

        return [$order->refresh(), $order->invoice];
    }

    public function test_customers_cannot_reach_each_others_resources_on_web(): void
    {
        $owner = $this->customer('starter');
        $intruder = $this->customer('starter');
        $sub = app(SubdomainService::class)->create($owner, $this->domain('alpha.example.com'), 'mine');
        $inbox = app(TempInboxService::class)->create($owner, $this->domain('beta.example.com'), '127.0.0.1');
        [$order, $invoice] = $this->paidInvoice($owner);

        $this->actingAs($intruder);
        foreach ([
            ['get', '/dashboard/subdomains/'.$sub->public_id],
            ['delete', '/dashboard/subdomains/'.$sub->public_id],
            ['post', '/dashboard/subdomains/'.$sub->public_id.'/suspend'],
            ['get', '/dashboard/mail/temp/'.$inbox->public_id],
            ['delete', '/dashboard/mail/temp/'.$inbox->public_id],
            ['get', '/dashboard/billing/orders/'.$order->public_id],
            ['post', '/dashboard/billing/orders/'.$order->public_id.'/pay'],
            ['get', '/dashboard/billing/invoices/'.$invoice->public_id],
            ['get', '/dashboard/billing/invoices/'.$invoice->public_id.'/pdf'],
        ] as [$method, $url]) {
            $status = $this->{$method}($url)->getStatusCode();
            $this->assertContains($status, [403, 404], "{$method} {$url} returned {$status}");
        }

        $this->assertDatabaseHas('subdomains', ['id' => $sub->id, 'status' => 'active']);
        $this->assertDatabaseHas('temp_inboxes', ['id' => $inbox->id]);
    }

    public function test_customers_cannot_reach_each_others_resources_via_api(): void
    {
        $owner = $this->customer('starter');
        $intruder = $this->customer('starter');
        $sub = app(SubdomainService::class)->create($owner, $this->domain('alpha.example.com'), 'apimine');
        [$order, $invoice] = $this->paidInvoice($owner);

        Sanctum::actingAs($intruder);
        foreach ([
            ['getJson', '/api/v1/subdomains/'.$sub->public_id],
            ['patchJson', '/api/v1/subdomains/'.$sub->public_id],
            ['deleteJson', '/api/v1/subdomains/'.$sub->public_id],
            ['getJson', '/api/v1/orders/'.$order->public_id],
            ['getJson', '/api/v1/invoices/'.$invoice->public_id],
        ] as [$method, $url]) {
            $status = $this->{$method}($url)->getStatusCode();
            $this->assertContains($status, [403, 404], "{$method} {$url} returned {$status}");
        }
        $this->getJson('/api/v1/subdomains')->assertOk()->assertJsonMissing(['label' => 'apimine']);
        $this->assertDatabaseHas('subdomains', ['id' => $sub->id, 'status' => 'active']);
    }

    public function test_internal_ids_are_not_exposed(): void
    {
        $user = $this->customer('starter');
        $sub = app(SubdomainService::class)->create($user, $this->domain('alpha.example.com'), 'ids');
        Sanctum::actingAs($user);

        $json = $this->getJson('/api/v1/subdomains/'.$sub->public_id)->assertOk()->json('data');
        $this->assertArrayNotHasKey('user_id', $json);
        $this->getJson('/api/v1/subdomains/'.$sub->id)->assertNotFound();
    }

    public function test_admin_area_requires_staff_and_specific_permissions(): void
    {
        $this->actingAs($this->customer())->get('/admin')->assertForbidden();
        $this->get('/admin/settings')->assertForbidden();

        $staff = User::factory()->create(['email_verified_at' => now()]);
        $staff->forceFill(['role' => 'staff'])->save();
        $this->assertTrue(Role::where('name', 'staff')->value('is_staff'));

        $this->actingAs($staff->refresh());
        $this->get('/admin')->assertOk();
        $this->get('/admin/support')->assertOk();
        // Support staff cannot touch billing, Cloudflare, plans, settings or domain switches.
        $this->get('/admin/payments')->assertForbidden();
        $this->get('/admin/cloudflare')->assertForbidden();
        $this->get('/admin/plans')->assertForbidden();
        $this->get('/admin/settings')->assertForbidden();
        $this->put('/admin/domains/'.$this->domain('alpha.example.com')->public_id.'/capabilities', ['subdomain_enabled' => 1])->assertForbidden();

        $this->actingAs($this->admin())->get('/admin/cloudflare')->assertOk();
    }

    public function test_cloudflare_token_is_encrypted_at_rest_and_never_serialized(): void
    {
        $token = 'cf-scoped-token-'.str_repeat('x', 24);
        $conn = CloudflareConnection::create(['name' => 'Test', 'type' => 'platform', 'auth_type' => 'api_token', 'api_token' => $token]);

        $raw = DB::table('cloudflare_connections')->where('id', $conn->id)->value('api_token');
        $this->assertNotSame($token, $raw);
        $this->assertStringNotContainsString($token, $raw);
        $this->assertSame($token, $conn->refresh()->api_token);
        $this->assertArrayNotHasKey('api_token', $conn->toArray());

        $this->actingAs($this->admin())->get('/admin/cloudflare')->assertOk()->assertDontSee($token);
    }

    public function test_admin_cloudflare_form_stores_token_encrypted_and_audit_has_no_secret(): void
    {
        $token = 'scoped-token-'.str_repeat('y', 30);
        $this->actingAs($this->admin())->post('/admin/cloudflare', ['name' => 'Ops', 'api_token' => $token])->assertRedirect();

        $this->assertDatabaseMissing('cloudflare_connections', ['api_token' => $token]);
        $this->assertSame(0, AuditLog::where('metadata', 'like', '%'.$token.'%')->count());
    }

    public function test_audit_logger_redacts_secrets_recursively(): void
    {
        $log = app(AuditLogger::class)->log('test.secret', null, [
            'password' => 'hunter2', 'api_token' => 'abc', 'nested' => ['secret' => 's3', 'note' => 'kept'],
        ], $this->admin());

        $meta = $log->refresh()->metadata;
        $this->assertSame('[redacted]', $meta['password']);
        $this->assertSame('[redacted]', $meta['api_token']);
        $this->assertSame('[redacted]', $meta['nested']['secret']);
        $this->assertSame('kept', $meta['nested']['note']);
    }

    public function test_api_access_requires_plan_feature_on_every_request(): void
    {
        $free = $this->customer('free');
        $this->postJson('/api/v1/auth/token', ['email' => $free->email, 'password' => 'password', 'device_name' => 't'])
            ->assertForbidden();

        // A token issued on a paid plan stops working once the plan no longer includes API access.
        $paid = $this->customer('starter');
        $token = $paid->createToken('t')->plainTextToken;
        $this->withToken($token)->getJson('/api/v1/me')->assertOk();

        $paid->subscriptions()->update(['status' => 'cancelled']);
        $this->subscribe($paid, 'free');
        app('auth')->forgetGuards();
        $this->withToken($token)->getJson('/api/v1/me')->assertForbidden()->assertJsonPath('error.code', 'plan_required');
        $this->withToken($token)->deleteJson('/api/v1/auth/token')->assertSuccessful();
    }

    public function test_unauthenticated_api_returns_json_401(): void
    {
        $this->getJson('/api/v1/subdomains')->assertUnauthorized()->assertJsonPath('success', false);
    }

    public function test_sensitive_endpoints_are_rate_limited(): void
    {
        $statuses = [];
        for ($i = 0; $i < 8; $i++) {
            $statuses[] = $this->postJson('/api/v1/auth/register', [])->getStatusCode();
        }
        $this->assertContains(429, $statuses);
    }

    public function test_security_headers_are_sent(): void
    {
        $r = $this->get('/');
        $r->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertNotEmpty($r->headers->get('X-Frame-Options') ?? $r->headers->get('Content-Security-Policy'));
    }

    public function test_suspended_account_cannot_use_api(): void
    {
        $user = $this->customer('starter');
        $token = $user->createToken('t')->plainTextToken;
        $user->forceFill(['status' => 'suspended'])->save();

        $this->withToken($token)->getJson('/api/v1/me')->assertForbidden();
    }
}
