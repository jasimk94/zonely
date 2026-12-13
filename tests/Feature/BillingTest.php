<?php

namespace Tests\Feature;

use App\Models\Coupon;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\Payment;
use App\Models\PaymentEvent;
use App\Models\Plan;
use App\Models\Setting;
use App\Services\Invoices\InvoiceService;
use App\Services\Payments\CheckoutService;
use App\Services\Payments\FakeGateway;
use App\Services\Plans\EntitlementService;
use LogicException;
use Tests\TestCase;

/** Spec §11–§13, §22: bKash checkout with server-side verification, idempotent callbacks, invoices. */
class BillingTest extends TestCase
{
    private function startCheckout($user, string $plan = 'starter', string $interval = 'monthly', ?string $coupon = null): array
    {
        $checkout = app(CheckoutService::class);
        $order = $checkout->createOrder($user, Plan::where('slug', $plan)->first(), $interval, $coupon);
        $checkout->startPayment($order);
        $payment = $order->payments()->latest('id')->first();

        return [$order, $payment];
    }

    private function bkashCallback(Payment $payment, string $outcome = 'success')
    {
        $url = FakeGateway::authorize($payment->gateway_payment_id, $outcome);

        return $this->get(str_replace(url('/'), '', $url));
    }

    public function test_successful_payment_is_verified_server_side_then_activates_plan(): void
    {
        $user = $this->customer('free');
        [$order, $payment] = $this->startCheckout($user);
        $this->assertSame('199.00', (string) $order->total);
        $this->assertSame('free', app(EntitlementService::class)->plan($user)->slug, 'No activation before verification');

        $this->actingAs($user);
        $this->bkashCallback($payment)->assertRedirect(route('dashboard.billing.payment-result', ['order' => $order, 'payment' => $payment->id]));

        $payment->refresh();
        $this->assertSame('completed', $payment->status);
        $this->assertNotNull($payment->transaction_id);
        $this->assertNotNull($payment->verified_at);
        $this->assertSame('paid', $order->refresh()->status);
        $this->assertSame('starter', app(EntitlementService::class)->plan($user->refresh())->slug);
        $invoice = $order->invoice;
        $this->assertNotNull($invoice);
        $this->assertSame('paid', $invoice->status);
        $this->assertSame($payment->transaction_id, $invoice->gateway_reference);
    }

    public function test_success_redirect_alone_is_not_trusted(): void
    {
        $user = $this->customer('free');
        [$order, $payment] = $this->startCheckout($user);

        // Attacker hits the callback with status=success without authorizing at bKash.
        $this->actingAs($user)->get('/payments/callback/bkash?paymentID='.$payment->gateway_payment_id.'&status=success');

        $this->assertNotSame('completed', $payment->refresh()->status);
        $this->assertNotSame('paid', $order->refresh()->status);
        $this->assertSame('free', app(EntitlementService::class)->plan($user)->slug);
    }

    public function test_replayed_callback_is_processed_once(): void
    {
        $user = $this->customer('free');
        [$order, $payment] = $this->startCheckout($user);
        $url = str_replace(url('/'), '', FakeGateway::authorize($payment->gateway_payment_id, 'success'));

        $this->actingAs($user)->get($url);
        $this->actingAs($user)->get($url);
        $this->actingAs($user)->get($url);

        $this->assertSame(1, PaymentEvent::where('payment_id', $payment->id)->count());
        $this->assertSame(1, Invoice::where('order_id', $order->id)->count());
        $this->assertSame(1, $user->subscriptions()->where('status', 'active')->count());
        $sub = $user->subscriptions()->where('status', 'active')->first();
        $this->assertTrue($sub->current_period_end->lessThan(now()->addMonth()->addDays(2)), 'Period must not be extended by replays');
    }

    public function test_amount_mismatch_is_flagged_and_not_activated(): void
    {
        $user = $this->customer('free');
        [$order, $payment] = $this->startCheckout($user);
        FakeGateway::override($payment->gateway_payment_id, ['amount' => '1.00']);

        $this->actingAs($user);
        $this->bkashCallback($payment);

        $this->assertSame('mismatch', $payment->refresh()->status);
        $this->assertStringContainsString('amount', $payment->failure_reason);
        $this->assertSame('pending', $order->refresh()->status);
        $this->assertSame('free', app(EntitlementService::class)->plan($user)->slug);
        $this->assertDatabaseHas('audit_logs', ['action' => 'payment.mismatch', 'target_id' => $payment->id]);
    }

    public function test_currency_reference_and_duplicate_transaction_are_checked(): void
    {
        $user = $this->customer('free');
        [, $p1] = $this->startCheckout($user);
        FakeGateway::override($p1->gateway_payment_id, ['currency' => 'USD']);
        $this->actingAs($user);
        $this->bkashCallback($p1);
        $this->assertSame('mismatch', $p1->refresh()->status);

        [, $p2] = $this->startCheckout($user);
        FakeGateway::override($p2->gateway_payment_id, ['merchantInvoiceNumber' => 'SOMEONE-ELSE']);
        $this->bkashCallback($p2);
        $this->assertSame('mismatch', $p2->refresh()->status);

        [, $p3] = $this->startCheckout($user);
        $this->bkashCallback($p3);
        $this->assertSame('completed', $p3->refresh()->status);
        [, $p4] = $this->startCheckout($user);
        FakeGateway::override($p4->gateway_payment_id, ['trxID' => $p3->transaction_id]);
        $this->bkashCallback($p4);
        $this->assertSame('mismatch', $p4->refresh()->status);
        $this->assertStringContainsString('duplicate_transaction', $p4->failure_reason);
    }

    public function test_cancelled_and_failed_payments_do_not_activate(): void
    {
        $user = $this->customer('free');
        [$o1, $p1] = $this->startCheckout($user);
        $this->actingAs($user);
        $this->bkashCallback($p1, 'cancel');
        $this->assertSame('cancelled', $p1->refresh()->status);

        [$o2, $p2] = $this->startCheckout($user);
        $this->bkashCallback($p2, 'fail');
        $this->assertSame('failed', $p2->refresh()->status);
        $this->assertSame('free', app(EntitlementService::class)->plan($user)->slug);
    }

    public function test_coupon_and_tax_are_calculated_on_the_server(): void
    {
        Setting::put('tax_percent', '15.00');
        Coupon::create(['code' => 'HALF', 'type' => 'percent', 'value' => 50, 'is_active' => true]);
        $user = $this->customer('free');
        $q = app(CheckoutService::class)->quote($user, Plan::where('slug', 'starter')->first(), 'yearly', 'half');

        $this->assertSame('1990.00', $q['subtotal']);
        $this->assertSame('995.00', $q['discount']);
        $this->assertSame('149.25', $q['tax']);
        $this->assertSame('1144.25', $q['total']);

        // The browser cannot change the price: the order total comes from the server quote.
        $this->actingAs($user)->post('/dashboard/billing/checkout/'.Plan::where('slug', 'starter')->first()->public_id, [
            'interval' => 'yearly', 'coupon' => 'HALF', 'accept_terms' => 1, 'total' => '1.00',
        ]);
        $this->assertSame('1144.25', (string) Order::latest('id')->first()->total);
    }

    public function test_invoice_numbers_are_sequential_and_invoices_immutable(): void
    {
        $user = $this->customer('free');
        $this->actingAs($user);
        $numbers = [];
        foreach (range(1, 3) as $i) {
            [$order, $payment] = $this->startCheckout($user);
            $this->bkashCallback($payment);
            $numbers[] = $order->refresh()->invoice->number;
        }
        $seq = array_map(fn ($n) => (int) substr($n, strrpos($n, '-') + 1), $numbers);
        $this->assertSame([$seq[0], $seq[0] + 1, $seq[0] + 2], $seq);

        $invoice = Invoice::where('number', $numbers[0])->first();
        $this->expectException(LogicException::class);
        $invoice->update(['total' => '1.00']);
    }

    public function test_refund_creates_credit_note_without_changing_original(): void
    {
        $user = $this->customer('free');
        [$order, $payment] = $this->startCheckout($user);
        $this->actingAs($user);
        $this->bkashCallback($payment);
        $invoice = $order->refresh()->invoice;
        $originalTotal = (string) $invoice->total;

        app(CheckoutService::class)->refund($payment->refresh(), '199.00', 'Customer request', $this->admin());

        $this->assertSame('refunded', $payment->refresh()->status);
        $note = Invoice::where('credit_for_invoice_id', $invoice->id)->first();
        $this->assertNotNull($note);
        $this->assertSame('credit_note', $note->type);
        $this->assertSame('-199.00', (string) $note->total);
        $this->assertSame($originalTotal, (string) $invoice->refresh()->total);
        $this->assertNotSame($invoice->number, $note->number);
    }

    public function test_refund_amount_is_bounded(): void
    {
        $user = $this->customer('free');
        [, $payment] = $this->startCheckout($user);
        $this->actingAs($user);
        $this->bkashCallback($payment);
        $this->expectException(\App\Exceptions\ServiceException::class);
        app(CheckoutService::class)->refund($payment->refresh(), '500.00', 'too much', $this->admin());
    }

    public function test_invoice_pdf_downloads_for_owner_only(): void
    {
        $user = $this->customer('free');
        [$order, $payment] = $this->startCheckout($user);
        $this->actingAs($user);
        $this->bkashCallback($payment);
        $invoice = $order->refresh()->invoice;

        $res = $this->actingAs($user)->get('/dashboard/billing/invoices/'.$invoice->public_id.'/pdf');
        $res->assertOk();
        $this->assertStringStartsWith('%PDF', $res->streamedContent());

        $this->actingAs($this->customer())->get('/dashboard/billing/invoices/'.$invoice->public_id)->assertForbidden();
        $this->actingAs($this->customer())->get('/dashboard/billing/invoices/'.$invoice->public_id.'/pdf')->assertForbidden();
    }

    public function test_expired_subscription_enters_grace_then_blocks_plan_extras_but_keeps_existing(): void
    {
        $user = $this->customer('starter');
        $sub = app(EntitlementService::class)->subscription($user);
        $s = app(\App\Services\Subdomains\SubdomainService::class)->create($user, $this->domain('alpha.example.com'), 'keeper');

        $sub->update(['current_period_end' => now()->subDays(20)]);
        $this->artisan('subscriptions:lifecycle')->assertSuccessful(); // active -> past_due
        $this->artisan('subscriptions:lifecycle')->assertSuccessful(); // past_due -> grace_period
        $this->assertSame('grace_period', $sub->refresh()->status);
        $this->assertNotNull($sub->grace_ends_at);

        $this->travel(config('platform.billing.grace_days') + 1)->days();
        $this->artisan('subscriptions:lifecycle')->assertSuccessful(); // grace over -> suspended
        $this->assertSame('suspended', $sub->refresh()->status);
        $this->assertSame('active', $s->refresh()->status, 'Existing resources are not deleted');
        // Plan extras (temporary mail) stop; domains are a separate product and can still be bought.
        $this->assertSame([], app(\App\Services\Domains\DomainEligibilityService::class)->mailDomains($user->refresh(), 'temp_mail')->all());
        $next = app(\App\Services\Subdomains\SubdomainService::class)->create($user->refresh(), $this->domain('alpha.example.com'), 'still-ok');
        $this->assertSame('still-ok.alpha.example.com', $next->fqdn);
    }

    public function test_result_page_for_each_outcome(): void
    {
        $user = $this->customer('free');
        $this->actingAs($user);

        // success, then the same callback again = duplicate (charged once)
        [$order, $payment] = $this->startCheckout($user);
        $url = str_replace(url('/'), '', FakeGateway::authorize($payment->gateway_payment_id, 'success'));
        $this->followingRedirects()->get($url)->assertSee('Payment successful')->assertSee($order->reference);
        $this->get($url)->assertRedirect(route('dashboard.billing.payment-result', ['order' => $order, 'payment' => $payment->id, 'duplicate' => 1]));
        $this->followingRedirects()->get($url)->assertSee('Already paid')->assertSee('not charged again');

        // cancelled
        [$order2, $p2] = $this->startCheckout($this->customer('free'));
        $this->actingAs($order2->user);
        $this->followingRedirects()->get(str_replace(url('/'), '', FakeGateway::authorize($p2->gateway_payment_id, 'cancel')))->assertSee('Payment cancelled')->assertSee('Try again');

        // failed
        [$order3, $p3] = $this->startCheckout($this->customer('free'));
        $this->actingAs($order3->user);
        $this->followingRedirects()->get(str_replace(url('/'), '', FakeGateway::authorize($p3->gateway_payment_id, 'fail')))->assertSee('Payment failed');

        // pending (no callback yet) and mismatch
        [$order4, $p4] = $this->startCheckout($this->customer('free'));
        $this->actingAs($order4->user)->get(route('dashboard.billing.payment-result', ['order' => $order4, 'payment' => $p4->id]))->assertSee('Payment pending')->assertSee('http-equiv="refresh"', false);
        [$order5, $p5] = $this->startCheckout($this->customer('free'));
        FakeGateway::override($p5->gateway_payment_id, ['amount' => '1.00']);
        $this->actingAs($order5->user);
        $this->followingRedirects()->get(str_replace(url('/'), '', FakeGateway::authorize($p5->gateway_payment_id, 'success')))->assertSee('Payment under review');

        // unknown payment id, and someone else's order
        $this->followingRedirects()->get('/payments/callback/bkash?paymentID=nope&status=success')->assertSee('Payment not found');
        $this->actingAs($this->customer('free'))->get(route('dashboard.billing.payment-result', $order))->assertForbidden();
    }
}
