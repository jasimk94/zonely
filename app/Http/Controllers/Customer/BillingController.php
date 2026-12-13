<?php

namespace App\Http\Controllers\Customer;

use App\Exceptions\ServiceException;
use App\Http\Controllers\Controller;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Plan;
use App\Services\Invoices\InvoiceService;
use App\Services\Payments\CheckoutService;
use App\Services\Plans\EntitlementService;
use App\Services\Subscriptions\SubscriptionService;
use App\Services\Wallet\WalletService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class BillingController extends Controller
{
    public function __construct(private CheckoutService $checkout, private EntitlementService $entitlements) {}

    public function index(Request $request): View
    {
        $user = $request->user();

        return view('customer.billing.index', [
            'subscription' => $this->entitlements->subscription($user),
            'latest' => $user->subscriptions()->with('plan')->latest('id')->first(),
            'invoices' => Invoice::where('user_id', $user->id)->latest('issued_at')->limit(5)->get(),
            'pendingOrders' => Order::where('user_id', $user->id)->where('status', 'pending')->where('expires_at', '>', now())->with('plan')->get(),
        ]);
    }

    public function plans(Request $request): View
    {
        return view('customer.billing.plans', [
            'plans' => $this->catalogue($request),
            'current' => $this->entitlements->plan($request->user()),
            'subscription' => $this->entitlements->subscription($request->user()),
        ]);
    }

    public function checkout(Request $request, Plan $plan): View
    {
        abort_unless($plan->is_active && $plan->is_public, 404);
        $interval = $plan->is_free ? 'free' : ($request->query('interval') === 'yearly' ? 'yearly' : 'monthly');

        $couponError = null;
        try {
            $quote = $this->checkout->quote($request->user(), $plan, $interval, $request->query('coupon'));
        } catch (ServiceException $e) {
            if ($e->field !== 'coupon') {
                throw $e;
            }
            $couponError = $e->getMessage();
            $quote = $this->checkout->quote($request->user(), $plan, $interval, null);
        }

        return view('customer.billing.checkout', [
            'plan' => $plan->load('features'),
            'interval' => $interval,
            'quote' => $quote,
            'coupon' => $request->query('coupon'),
            'couponError' => $couponError,
        ]);
    }

    public function placeOrder(Request $request, Plan $plan): RedirectResponse
    {
        $data = $request->validate(['interval' => 'required|in:monthly,yearly,free', 'coupon' => 'nullable|string|max:50', 'accept_terms' => 'accepted', 'method' => 'nullable|in:bkash,wallet']);
        if (($data['method'] ?? 'bkash') === 'wallet') {
            $quote = $this->checkout->quote($request->user(), $plan, $data['interval'], $data['coupon'] ?? null);
            app(WalletService::class)->assertCanAfford($request->user(), $quote['total']);
        }
        $order = $this->checkout->createOrder($request->user(), $plan, $data['interval'], $data['coupon'] ?? null);
        if ($order->status === 'paid') {
            return redirect()->route('dashboard.billing')->with('success', "You're now on the {$plan->name} plan.");
        }
        if (($data['method'] ?? 'bkash') === 'wallet') {
            $this->checkout->payWithWallet($order);

            return redirect()->route('dashboard.billing.order.show', $order)->with('success', "Paid from your balance. You're now on the {$plan->name} plan.");
        }

        return redirect()->away($this->checkout->startPayment($order));
    }

    public function pay(Request $request, Order $order): RedirectResponse
    {
        $this->authorize('update', $order);

        return redirect()->away($this->checkout->startPayment($order));
    }

    public function payWithWallet(Request $request, Order $order): RedirectResponse
    {
        $this->authorize('update', $order);
        $this->checkout->payWithWallet($order);

        return redirect()->route('dashboard.billing.order.show', $order)->with('success', 'Paid from your balance. Your subscription is active.');
    }

    public function order(Request $request, Order $order): View
    {
        $this->authorize('view', $order);

        return view('customer.billing.order', ['order' => $order->load('plan', 'payments', 'invoice')]);
    }

    /** Result page after bKash: success, pending, cancelled, failed, under review or duplicate. */
    public function paymentResult(Request $request, Order $order): View
    {
        $this->authorize('view', $order);
        $order->load('plan', 'payments');
        $payment = $order->payments->firstWhere('id', $request->integer('payment')) ?? $order->payments->sortByDesc('id')->first();
        $duplicate = $request->boolean('duplicate');
        // Still pending: ask bKash again (at most every 15 s) so the page can move on by itself.
        if ($payment && in_array($payment->status, ['pending', 'initiated'], true) && $payment->gateway_payment_id
            && \Illuminate\Support\Facades\Cache::add('payment-requery:'.$payment->id, 1, 15)) {
            $payment = rescue(fn () => $this->checkout->reconcile($payment), $payment, false);
        }
        $state = match (true) {
            $payment === null => 'unknown',
            $duplicate && in_array($payment->status, ['completed', 'refunded'], true) => 'duplicate',
            $payment->status === 'completed' => 'success',
            $payment->status === 'pending', $payment->status === 'initiated' => 'pending',
            $payment->status === 'cancelled' => 'cancelled',
            $payment->status === 'mismatch' => 'review',
            default => 'failed',
        };

        return view('customer.billing.payment-result', compact('order', 'payment', 'state', 'duplicate'));
    }

    public function paymentUnknown(): View
    {
        return view('customer.billing.payment-result', ['order' => null, 'payment' => null, 'state' => 'unknown', 'duplicate' => false]);
    }

    public function cancel(Request $request, SubscriptionService $subscriptions): RedirectResponse
    {
        $sub = $this->entitlements->subscription($request->user());
        abort_unless($sub && ! $sub->plan->is_free, 404);
        $subscriptions->cancel($sub, $request->user(), true);

        return back()->with('success', 'Your subscription will end at the end of the current period. Your resources are kept.');
    }

    public function resume(Request $request, SubscriptionService $subscriptions): RedirectResponse
    {
        $sub = $this->entitlements->subscription($request->user());
        abort_unless($sub && $sub->cancel_at_period_end, 404);
        $subscriptions->resume($sub, $request->user());

        return back()->with('success', 'Auto-cancellation removed.');
    }

    public function payments(Request $request): View
    {
        return view('customer.billing.payments', [
            'payments' => Payment::where('user_id', $request->user()->id)->with('order.plan')->latest()->paginate(20),
        ]);
    }

    public function invoices(Request $request): View
    {
        return view('customer.billing.invoices', ['invoices' => Invoice::ownedBy($request->user())->latest('issued_at')->paginate(20)]);
    }

    public function invoice(Request $request, Invoice $invoice): View
    {
        $this->authorize('view', $invoice);

        return view('customer.billing.invoice', ['invoice' => $invoice->load('items')]);
    }

    public function invoicePdf(Request $request, Invoice $invoice, InvoiceService $invoices): StreamedResponse
    {
        $this->authorize('view', $invoice);

        return Storage::disk('local')->download($invoices->pdf($invoice), $invoice->number.'.pdf');
    }

    private function catalogue(Request $request)
    {
        return Plan::with('features')->where('is_active', true)->where('is_public', true)->whereNull('tenant_id')->orderBy('sort_order')->get();
    }
}
