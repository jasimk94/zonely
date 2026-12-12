<!DOCTYPE html>
<html><head><meta charset="utf-8"><title>{{ $invoice->number }}</title>
<style>
body{font-family:DejaVu Sans,sans-serif;font-size:12px;color:#1e293b;margin:0}
.wrap{padding:32px}.muted{color:#64748b}.right{text-align:right}
h1{font-size:22px;margin:0 0 4px}table{width:100%;border-collapse:collapse}
.items th{background:#f1f5f9;text-align:left;padding:8px;font-size:11px;text-transform:uppercase;color:#475569}
.items td{padding:8px;border-bottom:1px solid #e2e8f0}.totals td{padding:4px 8px}
.badge{display:inline-block;padding:3px 8px;border-radius:10px;font-size:11px;font-weight:bold;background:#ecfdf5;color:#047857}
.badge.unpaid{background:#f5f3ff;color:#6d28d9}.badge.refunded,.badge.void{background:#f1f5f9;color:#475569}
</style></head>
<body><div class="wrap">
<table><tr>
<td><h1>{{ $invoice->type === 'credit_note' ? 'Credit note' : 'Invoice' }}</h1><div class="muted">{{ $invoice->number }}</div>
<div style="margin-top:6px"><span class="badge {{ $invoice->status }}">{{ strtoupper($invoice->status) }}</span></div></td>
<td class="right"><strong>{{ $invoice->seller_snapshot['brand'] ?? $invoice->seller_snapshot['name'] }}</strong><br>
@if (! empty($invoice->seller_snapshot['brand']))<span class="muted">Billed by {{ $invoice->seller_snapshot['name'] }}</span><br>@endif
{{ $invoice->seller_snapshot['address'] ?? '' }}<br>{{ $invoice->seller_snapshot['email'] ?? '' }}
@if (! empty($invoice->seller_snapshot['tax_id']))<br>Tax ID: {{ $invoice->seller_snapshot['tax_id'] }}@endif</td>
</tr></table>
<table style="margin-top:28px"><tr>
<td style="width:50%;vertical-align:top"><div class="muted">Bill to</div><strong>{{ $invoice->customer_snapshot['name'] ?? '' }}</strong><br>
@if (! empty($invoice->customer_snapshot['company'])){{ $invoice->customer_snapshot['company'] }}<br>@endif
{{ $invoice->customer_snapshot['email'] ?? '' }}<br>{{ $invoice->customer_snapshot['address'] ?? '' }}</td>
<td style="vertical-align:top" class="right"><div><span class="muted">Issued:</span> {{ $invoice->issued_at->toDateString() }}</div>
<div><span class="muted">Due:</span> {{ optional($invoice->due_at)->toDateString() ?? '—' }}</div>
@if ($invoice->paid_at)<div><span class="muted">Paid:</span> {{ $invoice->paid_at->toDateString() }}</div>@endif
<div><span class="muted">Payment method:</span> {{ $invoice->payment_method ?? '—' }}</div>
@if ($invoice->gateway_reference)<div><span class="muted">Transaction:</span> {{ $invoice->gateway_reference }}</div>@endif</td>
</tr></table>
<table class="items" style="margin-top:24px"><thead><tr><th>Description</th><th>Service period</th><th class="right">Qty</th><th class="right">Unit price</th><th class="right">Amount</th></tr></thead><tbody>
@foreach ($invoice->items as $item)
<tr><td>{{ $item->description }}</td><td>{{ optional($item->period_start)->toDateString() }}{{ $item->period_end ? ' – '.$item->period_end->toDateString() : '' }}</td>
<td class="right">{{ $item->quantity }}</td><td class="right">{{ number_format((float) $item->unit_price, 2) }}</td><td class="right">{{ number_format((float) $item->amount, 2) }}</td></tr>
@endforeach
</tbody></table>
<table class="totals" style="margin-top:12px;width:45%;margin-left:55%">
<tr><td class="muted">Subtotal</td><td class="right">{{ number_format((float) $invoice->subtotal, 2) }}</td></tr>
<tr><td class="muted">Discount</td><td class="right">-{{ number_format((float) $invoice->discount, 2) }}</td></tr>
<tr><td class="muted">Tax</td><td class="right">{{ number_format((float) $invoice->tax, 2) }}</td></tr>
<tr><td><strong>Total</strong></td><td class="right"><strong>{{ $invoice->currency }} {{ number_format((float) $invoice->total, 2) }}</strong></td></tr>
</table>
<p class="muted" style="margin-top:40px;font-size:10px">This document was generated electronically and is valid without a signature.</p>
</div></body></html>
