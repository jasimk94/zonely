<?php

namespace App\Http\Middleware;

use App\Models\ResellerBranding;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\View;
use Symfony\Component\HttpFoundation\Response;

/**
 * White-label: when a request arrives on a verified reseller portal domain, expose that tenant's
 * branding to views and remember the tenant for registration. Branding values are validated on save
 * (hex colours, uploaded images) and always escaped on output.
 */
class ResolveBranding
{
    public function handle(Request $request, Closure $next): Response
    {
        $host = strtolower($request->getHost());
        $branding = Cache::remember('branding:'.$host, 300, fn () => ResellerBranding::with('tenant')
            ->where('portal_domain', $host)->where('portal_domain_status', 'verified')
            ->whereHas('tenant', fn ($q) => $q->where('status', 'active')->where('white_label_enabled', true))
            ->first());

        if (! $branding && $request->user()?->tenant?->white_label_enabled) {
            $branding = $request->user()->tenant->branding;
        }

        $brand = [
            'name' => $branding?->brand_name ?? config('app.name'),
            'logo' => $branding?->logo_path ? asset('storage/'.$branding->logo_path) : null,
            'favicon' => $branding?->favicon_path ? asset('storage/'.$branding->favicon_path) : null,
            'primary' => $this->hex($branding?->primary_color, '#4F46E5'),
            'accent' => $this->hex($branding?->accent_color, '#0EA5E9'),
            'support_email' => $branding?->support_email ?? config('platform.seller.email'),
            'tenant_id' => $branding?->tenant_id,
            'is_white_label' => (bool) $branding,
        ];
        $request->attributes->set('brand', $brand);
        View::share('brand', $brand);

        return $next($request);
    }

    private function hex(?string $value, string $default): string
    {
        return $value && preg_match('/^#[0-9A-Fa-f]{6}$/', $value) ? $value : $default;
    }
}
