<?php

namespace Tests\Feature;

use App\Services\Mail\MailboxService;
use App\Services\Wallet\WalletService;
use Tests\TestCase;

class AdminAccessFixesTest extends TestCase
{
    public function test_admin_login_opens_the_admin_panel_and_customer_login_the_dashboard(): void
    {
        $this->post('/login', ['email' => 'admin@example.com', 'password' => 'password'])->assertRedirect(route('admin'));
        $this->post('/logout');

        $customer = $this->customer('free', ['password' => bcrypt('Secret-pass-123')]);
        $this->post('/login', ['email' => $customer->email, 'password' => 'Secret-pass-123'])->assertRedirect(route('dashboard'));
    }

    public function test_admin_login_address_leads_to_admin_panel(): void
    {
        $this->get('/admin/login')->assertRedirect(route('login'));
        $this->post('/login', ['email' => 'admin@example.com', 'password' => 'password'])->assertRedirect(route('admin'));
        $this->actingAs($this->admin())->get('/admin/login')->assertRedirect(route('admin'));
    }

    public function test_personal_dashboard_lists_only_own_email_accounts_for_staff(): void
    {
        $customer = $this->customer();
        app(WalletService::class)->credit($customer, '10000', 'Test credit', 'adjustment', null, 'test-credit-'.$customer->id);
        [$other] = app(MailboxService::class)->create($customer, $this->domain('beta.example.com'), 'someone');
        $this->actingAs($this->admin())->get(route('dashboard.mail'))->assertOk()->assertDontSee($other->address);
    }

    public function test_admin_pages_save_with_their_current_values(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin)->get(route('admin.temp-mail'))->assertOk()->assertSee('purge_expired_after_days', false);
        $this->actingAs($admin)->put(route('admin.temp-mail.update'), [
            'guest_enabled' => 1, 'guest_lifetime_hours' => 24, 'guest_max_per_ip' => 3, 'create_per_ip_per_hour' => 10,
            'create_per_account_per_hour' => 20, 'create_per_domain_per_minute' => 30, 'max_message_bytes' => 1048576,
            'message_retention_hours' => 24, 'purge_expired_after_days' => 7,
        ])->assertSessionHasNoErrors();

        $this->actingAs($admin)->get(route('admin.bkash'))->assertOk()->assertSee('value="sandbox" x-model="mode" checked', false);
        $this->actingAs($admin)->get(route('admin.smtp'))->assertOk()->assertSee('name="port"', false);
    }
}
