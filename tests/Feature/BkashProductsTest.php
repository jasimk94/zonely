<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\Payment;
use App\Services\Payments\BkashSettings;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** Both bKash products work end to end: wallet top-up → bKash → callback → verified → credited. */
class BkashProductsTest extends TestCase
{
    private function configure(string $product): void
    {
        $this->actingAs($this->admin())->put('/admin/bkash', [
            'enabled' => '1', 'mode' => 'sandbox', 'product' => $product,
            'app_key' => 'key-1', 'app_secret' => 'sec-1', 'username' => 'u1', 'password' => 'p1',
        ])->assertSessionHasNoErrors();
        BkashSettings::apply();
    }

    public function test_tokenized_checkout_redirects_to_bkash_and_verifies(): void
    {
        $this->configure('tokenized');
        $base = BkashSettings::PRODUCT_BASE_URLS['tokenized']['sandbox'];
        Http::fake([
            $base.'/tokenized/checkout/token/grant' => Http::response(['statusCode' => '0000', 'id_token' => 'tok']),
            $base.'/tokenized/checkout/create' => fn (Request $r) => Http::response(['statusCode' => '0000', 'paymentID' => 'TP1', 'bkashURL' => 'https://sandbox.payment.bkash.com/?paymentId=TP1', 'amount' => $r['amount'], 'currency' => 'BDT']),
            $base.'/tokenized/checkout/execute' => Http::response(['statusCode' => '0000', 'paymentID' => 'TP1', 'trxID' => 'TRX1', 'transactionStatus' => 'Completed', 'amount' => '250.00', 'currency' => 'BDT']),
            $base.'/tokenized/checkout/payment/status' => Http::response(['statusCode' => '0000', 'paymentID' => 'TP1', 'trxID' => 'TRX1', 'transactionStatus' => 'Completed', 'amount' => '250.00', 'currency' => 'BDT']),
        ]);
        $user = $this->customer('starter');

        $this->actingAs($user)->post('/dashboard/wallet/topup', ['amount' => '250'])
            ->assertRedirect('https://sandbox.payment.bkash.com/?paymentId=TP1');
        $this->actingAs($user)->get('/payments/callback/bkash?paymentID=TP1&status=success')->assertRedirect();

        $this->assertSame('completed', Payment::where('gateway_payment_id', 'TP1')->value('status'));
        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/tokenized/checkout/create') && $r['mode'] === '0011' && $r->hasHeader('X-APP-Key', 'key-1'));
    }

    public function test_checkout_popup_product_uses_checkout_api_and_verifies(): void
    {
        $this->configure('checkout');
        $base = BkashSettings::PRODUCT_BASE_URLS['checkout']['sandbox'];
        $done = ['statusCode' => '0000', 'paymentID' => 'CP1', 'trxID' => 'TRX2', 'transactionStatus' => 'Completed', 'amount' => '250.00', 'currency' => 'BDT'];
        Http::fake([
            $base.'/checkout/token/grant' => Http::response(['id_token' => 'tok']),
            $base.'/checkout/payment/create' => Http::response(['paymentID' => 'CP1', 'createTime' => 'now', 'transactionStatus' => 'Initiated', 'amount' => '250.00', 'currency' => 'BDT', 'intent' => 'sale', 'merchantInvoiceNumber' => 'X']),
            $base.'/checkout/payment/execute/CP1' => Http::response($done),
            $base.'/checkout/payment/query/CP1' => Http::response($done),
        ]);
        $user = $this->customer('starter');

        // Our page opens the bKash popup (checkout.js) for the server-created payment.
        $this->actingAs($user)->post('/dashboard/wallet/topup', ['amount' => '250'])
            ->assertRedirect(route('payments.bkash.checkout', ['paymentId' => 'CP1']));
        $this->actingAs($user)->get('/payments/bkash/checkout/CP1')->assertOk()
            ->assertSee('bKash-checkout-sandbox.js', false)->assertSee('"paymentID":"CP1"', false);
        $this->actingAs($this->customer('starter'))->get('/payments/bkash/checkout/CP1')->assertNotFound(); // not their payment

        $this->actingAs($user)->get('/payments/callback/bkash?paymentID=CP1&status=success')->assertRedirect();
        $this->assertSame('completed', Payment::where('gateway_payment_id', 'CP1')->value('status'));
        $this->assertSame('paid', Order::where('user_id', $user->id)->value('status'));
        Http::assertSent(fn (Request $r) => $r->method() === 'POST' && str_ends_with($r->url(), '/checkout/payment/execute/CP1'));
        Http::assertNotSent(fn (Request $r) => str_contains($r->url(), '/tokenized/'));

        // Paid: the popup page no longer shows, it goes to the order.
        $this->actingAs($user)->get('/payments/bkash/checkout/CP1')->assertRedirect();
    }

    public function test_admin_page_offers_both_products(): void
    {
        $this->actingAs($this->admin())->get('/admin/bkash')->assertOk()
            ->assertSee('Tokenized Checkout')->assertSee('Checkout (popup)')
            ->assertSee(BkashSettings::PRODUCT_BASE_URLS['tokenized']['sandbox']);
        $this->configure('checkout');
        $this->assertSame('checkout', BkashSettings::get()['product']);
        $this->assertSame(BkashSettings::PRODUCT_BASE_URLS['checkout']['live'], (function () {
            $this->actingAs($this->admin())->put('/admin/bkash', ['enabled' => '1', 'mode' => 'live', 'product' => 'checkout', 'app_key' => 'k', 'username' => 'u']);

            return BkashSettings::gatewayConfig()['base_url'];
        })());
    }
}
