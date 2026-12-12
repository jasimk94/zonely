<?php

namespace App\Services\Invoices;

use App\Models\Invoice;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Setting;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/** Sequential, immutable invoices with PDF rendering (spec §12). */
class InvoiceService
{
    public function issueForOrder(Order $order, ?Payment $payment): Invoice
    {
        if ($existing = Invoice::where('order_id', $order->id)->first()) {
            return $existing;
        }
        $order->loadMissing('user.tenant.branding', 'plan', 'subscription');
        $sub = $order->subscription;

        return DB::transaction(function () use ($order, $payment, $sub) {
            $invoice = Invoice::create([
                'number' => $this->nextNumber(Setting::get('invoice_prefix', config('platform.billing.invoice_prefix'))),
                'user_id' => $order->user_id,
                'tenant_id' => $order->tenant_id,
                'order_id' => $order->id,
                'payment_id' => $payment?->id,
                'seller_snapshot' => $this->seller($order),
                'customer_snapshot' => $this->customer($order),
                'subtotal' => $order->subtotal,
                'discount' => $order->discount,
                'tax' => $order->tax,
                'total' => $order->total,
                'currency' => $order->currency,
                'payment_method' => $payment ? 'bKash' : (\App\Support\Money::compare((string) $order->total, '0') === 0 ? 'No payment required' : null),
                'gateway_reference' => $payment?->transaction_id,
                'status' => $payment || \App\Support\Money::compare((string) $order->total, '0') === 0 ? 'paid' : 'unpaid',
                'issued_at' => now(),
                'due_at' => now(),
                'paid_at' => $payment ? now() : null,
            ]);
            $invoice->items()->create([
                'description' => $order->kind === 'wallet_topup' ? 'Account credit (wallet top-up)' : $order->plan->name.' plan ('.ucfirst($order->interval).')'.($order->coupon_id ? ' — coupon '.$order->price_snapshot['coupon'] : ''),
                'billing_interval' => $order->interval,
                'period_start' => $sub?->current_period_start ?? now(),
                'period_end' => $sub?->current_period_end,
                'quantity' => 1,
                'unit_price' => $order->subtotal,
                'amount' => $order->subtotal,
            ]);

            return $invoice;
        });
    }

    public function issueCreditNote(?Invoice $original, string $amount, string $reason): ?Invoice
    {
        if (! $original) {
            return null;
        }

        return DB::transaction(function () use ($original, $amount, $reason) {
            $note = Invoice::create([
                'number' => $this->nextNumber(config('platform.billing.credit_note_prefix')),
                'user_id' => $original->user_id, 'tenant_id' => $original->tenant_id,
                'seller_snapshot' => $original->seller_snapshot, 'customer_snapshot' => $original->customer_snapshot,
                'subtotal' => '-'.$amount, 'discount' => 0, 'tax' => 0, 'total' => '-'.$amount, 'currency' => $original->currency,
                'payment_method' => $original->payment_method, 'gateway_reference' => $original->gateway_reference,
                'status' => 'refunded', 'type' => 'credit_note', 'credit_for_invoice_id' => $original->id,
                'issued_at' => now(), 'paid_at' => now(),
            ]);
            $note->items()->create(['description' => 'Credit for invoice '.$original->number.': '.$reason, 'quantity' => 1, 'unit_price' => '-'.$amount, 'amount' => '-'.$amount]);
            if (\App\Support\Money::compare($amount, (string) $original->total) >= 0) {
                $original->update(['status' => 'refunded']);
            }

            return $note;
        });
    }

    public function void(Invoice $invoice): void
    {
        $invoice->update(['status' => 'void']);
    }

    public function markPaidManually(Invoice $invoice, string $reference): void
    {
        $invoice->update(['status' => 'paid', 'paid_at' => now(), 'payment_method' => 'Manual', 'gateway_reference' => $reference]);
    }

    /** Render (and cache) the PDF on the private disk. */
    public function pdf(Invoice $invoice): string
    {
        $path = 'invoices/'.$invoice->public_id.'-'.$invoice->status.'.pdf';
        if (! Storage::disk('local')->exists($path)) {
            $invoice->loadMissing('items');
            $pdf = Pdf::loadView('pdf.invoice', ['invoice' => $invoice])->setPaper('a4');
            Storage::disk('local')->put($path, $pdf->output());
            $invoice->update(['pdf_path' => $path]);
        }

        return $path;
    }

    /** Gap-free sequential numbering under a row lock, e.g. INV-2026-000042. */
    public function nextNumber(string $prefix): string
    {
        $key = $prefix.'-'.now()->format('Y');
        DB::table('invoice_sequences')->insertOrIgnore(['prefix' => $key, 'last_number' => 0]);
        $row = DB::table('invoice_sequences')->where('prefix', $key)->lockForUpdate()->first();
        $next = $row->last_number + 1;
        DB::table('invoice_sequences')->where('prefix', $key)->update(['last_number' => $next]);

        return $key.'-'.str_pad((string) $next, 6, '0', STR_PAD_LEFT);
    }

    private function seller(Order $order): array
    {
        $branding = $order->user->tenant?->white_label_enabled ? $order->user->tenant->branding : null;

        return [
            'name' => Setting::get('seller_name', config('platform.seller.name')),
            'address' => Setting::get('seller_address', config('platform.seller.address')),
            'email' => Setting::get('seller_email', config('platform.seller.email')),
            'tax_id' => Setting::get('seller_tax_id', config('platform.seller.tax_id')),
            'brand' => $branding?->brand_name,
        ];
    }

    private function customer(Order $order): array
    {
        $u = $order->user;

        return ['name' => $u->name, 'email' => $u->email, 'company' => $u->company, 'address' => $u->billing_address, 'country' => $u->country, 'phone' => $u->phone];
    }
}
