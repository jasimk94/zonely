<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Coupon;
use App\Models\Plan;
use App\Services\Audit\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class PlanController extends Controller
{
    public function __construct(private AuditLogger $audit) {}

    public function index(): View
    {
        return view('admin.plans.index', ['plans' => Plan::with('features')->withCount(['features'])->orderBy('sort_order')->get()]);
    }

    public function create(): View
    {
        return view('admin.plans.form', ['plan' => new Plan(['currency' => 'BDT', 'is_active' => true, 'is_public' => true])]);
    }

    public function store(Request $request): RedirectResponse
    {
        $plan = DB::transaction(function () use ($request) {
            $plan = Plan::create($this->validated($request));
            $this->saveFeatures($plan, $request);

            return $plan;
        });
        $this->audit->log('plan.created', $plan, ['slug' => $plan->slug]);

        return redirect()->route('admin.plans.edit', $plan)->with('success', 'Plan created.');
    }

    public function edit(Plan $plan): View
    {
        return view('admin.plans.form', ['plan' => $plan->load('features')]);
    }

    public function update(Request $request, Plan $plan): RedirectResponse
    {
        DB::transaction(function () use ($request, $plan) {
            $plan->update($this->validated($request, $plan));
            $this->saveFeatures($plan, $request);
        });
        $this->audit->log('plan.updated', $plan, ['slug' => $plan->slug]);

        return back()->with('success', 'Plan saved.');
    }

    public function coupons(): View
    {
        return view('admin.plans.coupons', ['coupons' => Coupon::latest()->get(), 'plans' => Plan::orderBy('sort_order')->get()]);
    }

    public function storeCoupon(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'code' => 'required|alpha_dash|max:40|unique:coupons,code', 'type' => 'required|in:percent,fixed',
            'value' => 'required|numeric|min:0.01'.($request->input('type') === 'percent' ? '|max:100' : ''),
            'max_redemptions' => 'nullable|integer|min:1', 'ends_at' => 'nullable|date|after:now',
            'plan_ids' => 'nullable|array', 'plan_ids.*' => 'integer|exists:plans,id',
        ]);
        $coupon = Coupon::create($data + ['is_active' => true]);
        $this->audit->log('coupon.created', $coupon, ['code' => $coupon->code]);

        return back()->with('success', 'Coupon created.');
    }

    public function toggleCoupon(Coupon $coupon): RedirectResponse
    {
        $coupon->update(['is_active' => ! $coupon->is_active]);

        return back()->with('success', 'Coupon updated.');
    }

    private function validated(Request $request, ?Plan $plan = null): array
    {
        $data = $request->validate([
            'name' => 'required|string|max:80',
            'slug' => ['required', 'alpha_dash', 'max:60', Rule::unique('plans', 'slug')->ignore($plan?->id)],
            'description' => 'nullable|string|max:500',
            'price_monthly' => 'required|numeric|min:0', 'price_yearly' => 'required|numeric|min:0',
            'currency' => 'required|string|size:3', 'trial_days' => 'required|integer|min:0|max:90',
            'sort_order' => 'required|integer|min:0',
        ]);
        foreach (['is_free', 'is_default', 'is_active', 'is_public'] as $b) {
            $data[$b] = $request->boolean($b);
        }
        if ($data['is_default']) {
            Plan::where('is_default', true)->when($plan, fn ($q) => $q->where('id', '!=', $plan->id))->update(['is_default' => false]);
        }

        return $data;
    }

    private function saveFeatures(Plan $plan, Request $request): void
    {
        foreach (config('plans.features') as $key => $def) {
            $input = $request->input('features.'.str_replace('.', '_', $key));
            $value = match ($def['type']) {
                'bool' => (bool) $input,
                'limit' => ($input === null || $input === '' || (int) $input < 0) ? null : (int) $input,
                'int' => max(0, (int) $input),
                default => (string) ($input ?? $def['default']),
            };
            $plan->features()->updateOrCreate(['key' => $key], ['value' => $value]);
        }
    }
}
