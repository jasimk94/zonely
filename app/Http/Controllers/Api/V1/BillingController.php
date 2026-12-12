<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\InvoiceResource;
use App\Http\Resources\OrderResource;
use App\Http\Resources\PlanResource;
use App\Http\Resources\SubscriptionResource;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\Plan;
use App\Services\Invoices\InvoiceService;
use App\Services\Payments\CheckoutService;
use App\Services\Plans\EntitlementService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class BillingController extends Controller
{
    public function __construct(private CheckoutService $checkout) {}

    public function plans(): JsonResponse
    {
        return ApiResponse::ok(PlanResource::collection(Plan::with('features')->where('is_active', true)->where('is_public', true)->whereNull('tenant_id')->orderBy('sort_order')->get()));
    }

    public function subscription(Request $request, EntitlementService $entitlements): JsonResponse
    {
        $sub = $entitlements->subscription($request->user()) ?? $request->user()->subscriptions()->with('plan.features')->latest('id')->first();

        return ApiResponse::ok($sub ? new SubscriptionResource($sub) : null);
    }

    public function quote(Request $request): JsonResponse
    {
        $data = $request->validate(['plan_id' => 'required|string', 'interval' => 'required|in:monthly,yearly,free', 'coupon' => 'nullable|string|max:50']);
        $plan = Plan::where('public_id', $data['plan_id'])->firstOrFail();
        $q = $this->checkout->quote($request->user(), $plan, $data['interval'], $data['coupon'] ?? null);
        unset($q['plan_id'], $q['coupon_id']);

        return ApiResponse::ok($q);
    }

    public function order(Request $request): JsonResponse
    {
        $data = $request->validate(['plan_id' => 'required|string', 'interval' => 'required|in:monthly,yearly,free', 'coupon' => 'nullable|string|max:50']);
        $plan = Plan::where('public_id', $data['plan_id'])->firstOrFail();
        $order = $this->checkout->createOrder($request->user(), $plan, $data['interval'], $data['coupon'] ?? null);

        return ApiResponse::ok(new OrderResource($order->load('plan')), 201);
    }

    public function pay(Request $request, Order $order): JsonResponse
    {
        $this->authorize('update', $order);
        $url = $this->checkout->startPayment($order);

        return ApiResponse::ok(['redirect_url' => $url, 'order' => new OrderResource($order->load('plan'))]);
    }

    public function showOrder(Request $request, Order $order): JsonResponse
    {
        $this->authorize('view', $order);

        return ApiResponse::ok(new OrderResource($order->load('plan')));
    }

    public function invoices(Request $request): JsonResponse
    {
        return ApiResponse::ok(Invoice::visibleTo($request->user())->latest('issued_at')->paginate(25)->through(fn ($i) => new InvoiceResource($i)));
    }

    public function invoice(Request $request, Invoice $invoice): JsonResponse
    {
        $this->authorize('view', $invoice);

        return ApiResponse::ok(new InvoiceResource($invoice->load('items')));
    }

    public function invoicePdf(Request $request, Invoice $invoice, InvoiceService $invoices): StreamedResponse
    {
        $this->authorize('view', $invoice);

        return Storage::disk('local')->download($invoices->pdf($invoice), $invoice->number.'.pdf');
    }
}
