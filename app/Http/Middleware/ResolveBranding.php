<?php

namespace App\Http\Middleware;

use App\Services\Branding\Branding;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\View;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/** Shares the site branding (Admin → Branding) with every view. Values are validated on save and escaped on output. */
class ResolveBranding
{
    public function handle(Request $request, Closure $next): Response
    {
        try {
            $brand = Branding::forViews();
        } catch (Throwable) {
            // database not ready (install): fall back to defaults
            $brand = ['name' => config('app.name'), 'logo' => null, 'favicon' => null, 'primary' => '#4F46E5', 'accent' => '#0EA5E9',
                'support_email' => config('platform.seller.email'), 'tenant_id' => null, 'is_white_label' => false];
        }
        $request->attributes->set('brand', $brand);
        View::share('brand', $brand);

        return $next($request);
    }
}
