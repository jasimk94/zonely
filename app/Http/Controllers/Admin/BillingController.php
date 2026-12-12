<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\Payment;
use App\Models\PaymentEvent;
use App\Models\Subscription;
use App\Services\Audit\AuditLogger;
use App\Services\Invoices\InvoiceService;
use App\Services\Payments\CheckoutService;
use App\Services\Subscriptions\SubscriptionService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class BillingController extends Controller
{
    public function __construct(private AuditLogger $audit) {}

    public function subscriptions(Request $request): View
    {
        return view('admin.billing.subscriptions', [
            'subscriptions' => Subscription::with('user', 'plan')
                ->when($request->query('status'), fn ($q, $s) => $q->where('status', $s))
                ->latest('id')->paginate(30)->withQueryString(),
        ]);
    }

    public function setSubscriptionStatus(Request $request, Subscription $subscription, SubscriptionService $service): RedirectResponse
    {
        $data = $request->validate(['status' => 'required|in:'.implode(',', Subscription::STATUSES)]);
        $service->adminSetStatus($subscription, $data['status'], $request->user());

        return back()->with('success', 'Subscription status updated.');
    }

    public function orders(Request $request): View
    {
        return view('admin.billing.orders', [
            'orders' => Order::with('user', 'plan')
                ->when($request->query('status'), fn ($q, $s) => $q->where('status', $s))
                ->when($request->query('q'), fn ($q, $s) => $q->where('reference', 'ilike', '%'.addcslashes($s, '%_').'%'))
                ->latest()->paginate(30)->withQueryString(),
        ]);
    }

    /** Reconciliation screen for pending and mismatched payments. */
    public function payments(Request $request): View
    {
        return view('admin.billing.payments', [
            'payments' => Payment::with('user', 'order')
                ->when($request->query('status'), fn ($q, $s) => $q->where('status', $s))
                ->when($request->query('q'), fn ($q, $s) => $q->where(fn ($w) => $w->where('transaction_id', $s)->orWhere('gateway_payment_id', $s)))
                ->latest()->paginate(30)->withQueryString(),
            'counts' => Payment::selectRaw('status, count(*) as c')->groupBy('status')->pluck('c', 'status'),
        ]);
    }

    public function payment(Payment $payment): View
    {
        return view('admin.billing.payment', ['payment' => $payment->load('order.plan', 'order.invoice', 'user', 'events')]);
    }

    public function reconcile(Request $request, Payment $payment, CheckoutService $checkout): RedirectResponse
    {
        $payment = $checkout->reconcile($payment, $request->user());

        return back()->with('success', "Gateway status re-checked: {$payment->status}.");
    }

    public function refund(Request $request, Payment $payment, CheckoutService $checkout): RedirectResponse
    {
        $data = $request->validate(['amount' => 'required|numeric|min:0.01', 'reason' => 'required|string|max:255']);
        $checkout->refund($payment, number_format((float) $data['amount'], 2, '.', ''), $data['reason'], $request->user());

        return back()->with('success', 'Refund processed and credit note issued.');
    }

    public function events(Request $request): View
    {
        return view('admin.billing.events', ['events' => PaymentEvent::with('payment')->when($request->query('status'), fn ($q, $s) => $q->where('status', $s))->latest()->paginate(50)->withQueryString()]);
    }

    public function invoices(Request $request): View
    {
        return view('admin.billing.invoices', ['invoices' => $this->invoiceQuery($request)->paginate(30)->withQueryString()]);
    }

    public function exportInvoices(Request $request): StreamedResponse
    {
        $query = $this->invoiceQuery($request);

        return response()->streamDownload(function () use ($query) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['number', 'type', 'issued_at', 'customer', 'email', 'subtotal', 'discount', 'tax', 'total', 'currency', 'status', 'payment_method', 'gateway_reference']);
            $query->chunk(500, function ($rows) use ($out) {
                foreach ($rows as $i) {
                    fputcsv($out, array_map(fn ($v) => is_string($v) && preg_match('/^[=+\-@]/', $v) ? "'".$v : $v, [
                        $i->number, $i->type, $i->issued_at->toDateTimeString(), $i->customer_snapshot['name'] ?? '', $i->customer_snapshot['email'] ?? '',
                        $i->subtotal, $i->discount, $i->tax, $i->total, $i->currency, $i->status, $i->payment_method, $i->gateway_reference,
                    ]));
                }
            });
            fclose($out);
        }, 'invoices-'.now()->format('Ymd').'.csv', ['Content-Type' => 'text/csv']);
    }

    public function invoice(Invoice $invoice): View
    {
        return view('customer.billing.invoice', ['invoice' => $invoice->load('items'), 'admin' => true]);
    }

    public function invoicePdf(Invoice $invoice, InvoiceService $invoices): StreamedResponse
    {
        return Storage::disk('local')->download($invoices->pdf($invoice), $invoice->number.'.pdf');
    }

    public function voidInvoice(Request $request, Invoice $invoice, InvoiceService $invoices): RedirectResponse
    {
        abort_if($invoice->status === 'paid', 409, 'Paid invoices must be refunded with a credit note, not voided.');
        $invoices->void($invoice);
        $this->audit->log('invoice.voided', $invoice, ['number' => $invoice->number]);

        return back()->with('success', 'Invoice voided.');
    }

    public function markPaid(Request $request, Invoice $invoice, InvoiceService $invoices): RedirectResponse
    {
        $data = $request->validate(['reference' => 'required|string|max:100']);
        $invoices->markPaidManually($invoice, $data['reference']);
        $this->audit->log('invoice.marked_paid', $invoice, ['reference' => $data['reference']]);

        return back()->with('success', 'Invoice marked paid (manual adjustment recorded).');
    }

    private function invoiceQuery(Request $request)
    {
        return Invoice::query()
            ->when($request->query('status'), fn ($q, $s) => $q->where('status', $s))
            ->when($request->query('type'), fn ($q, $t) => $q->where('type', $t))
            ->when($request->query('q'), fn ($q, $s) => $q->where('number', 'ilike', '%'.addcslashes($s, '%_').'%'))
            ->when($request->query('from'), fn ($q, $d) => $q->whereDate('issued_at', '>=', $d))
            ->when($request->query('to'), fn ($q, $d) => $q->whereDate('issued_at', '<=', $d))
            ->latest('issued_at');
    }
}
