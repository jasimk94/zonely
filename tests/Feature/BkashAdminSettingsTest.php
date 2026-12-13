<?php

namespace Tests\Feature;

use App\Models\Setting;
use App\Services\Payments\BkashGateway;
use App\Services\Payments\BkashSettings;
use App\Services\Payments\PaymentGatewayManager;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class BkashAdminSettingsTest extends TestCase
{
    private array $form = ['enabled' => '1', 'mode' => 'sandbox', 'app_key' => 'key-123', 'app_secret' => 'secret-abc', 'username' => '01700000000', 'password' => 'pass-xyz'];

    public function test_admin_saves_credentials_encrypted_and_they_replace_env(): void
    {
        $this->actingAs($this->admin())->get('/admin/bkash')->assertOk()->assertSee('bKash payment API')->assertSee('Test simulator');
        $this->actingAs($this->admin())->put('/admin/bkash', $this->form)->assertRedirect()->assertSessionHas('success');

        $raw = Setting::where('key', 'bkash')->first()->value;
        $this->assertStringNotContainsString('secret-abc', json_encode($raw));
        $this->assertStringNotContainsString('pass-xyz', json_encode($raw));
        $this->assertTrue(BkashSettings::isConfigured());

        BkashSettings::apply();
        $this->assertSame('bkash', config('payments.gateways.bkash.driver'));
        $this->assertSame(BkashSettings::BASE_URLS['sandbox'], config('payments.gateways.bkash.base_url'));
        $this->assertSame('secret-abc', config('payments.gateways.bkash.app_secret'));
        $this->assertInstanceOf(BkashGateway::class, app(PaymentGatewayManager::class)->gateway('bkash'));

        // Secrets are never shown back, and empty fields keep the stored values.
        $page = $this->actingAs($this->admin())->get('/admin/bkash')->assertOk()->assertSee('key-123');
        $page->assertDontSee('secret-abc')->assertDontSee('pass-xyz');
        $this->actingAs($this->admin())->put('/admin/bkash', ['app_secret' => '', 'password' => '', 'mode' => 'live'] + $this->form)->assertSessionHasNoErrors();
        $this->assertSame('secret-abc', BkashSettings::gatewayConfig()['app_secret']);
        $this->assertSame(BkashSettings::BASE_URLS['live'], BkashSettings::gatewayConfig()['base_url']);
    }

    public function test_enabling_requires_all_credentials(): void
    {
        $this->actingAs($this->admin())->put('/admin/bkash', ['enabled' => '1', 'mode' => 'sandbox'])
            ->assertSessionHasErrors(['app_key', 'app_secret', 'username', 'password']);
        $this->assertFalse(BkashSettings::isConfigured());
    }

    public function test_test_connection_requests_a_token_with_saved_credentials(): void
    {
        $this->actingAs($this->admin())->put('/admin/bkash', $this->form);
        Http::fake([BkashSettings::BASE_URLS['sandbox'].'/tokenized/checkout/token/grant' => Http::response(['statusCode' => '0000', 'id_token' => 'tok', 'refresh_token' => 'r'])]);

        $this->actingAs($this->admin())->post('/admin/bkash/test')->assertSessionHas('success');

        Http::assertSent(fn (Request $r) => $r->hasHeader('username', '01700000000') && $r->hasHeader('password', 'pass-xyz')
            && $r['app_key'] === 'key-123' && $r['app_secret'] === 'secret-abc');
        $this->assertNull(BkashSettings::get()['last_error']);
        $this->assertNotNull(BkashSettings::get()['tested_at']);
    }

    public function test_failed_test_is_reported_without_leaking_secrets(): void
    {
        $this->actingAs($this->admin())->put('/admin/bkash', $this->form);
        Http::fake(['*' => Http::response(['statusCode' => '2079', 'statusMessage' => 'Invalid app token'], 401)]);

        $this->actingAs($this->admin())->post('/admin/bkash/test')->assertSessionHasErrors('test');

        $this->assertSame('bKash authentication failed.', BkashSettings::get()['last_error']);
    }

    public function test_customers_cannot_open_the_page(): void
    {
        $this->actingAs($this->customer())->get('/admin/bkash')->assertForbidden();
    }
}
