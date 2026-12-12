<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\NotificationTemplate;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Setting;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Notifications\Notifier;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\View\View;

class SettingsController extends Controller
{
    public const KEYS = ['seller_name', 'seller_address', 'seller_email', 'seller_tax_id', 'tax_percent', 'invoice_prefix', 'support_email', 'customer_domains_require_admin'];

    public function __construct(private AuditLogger $audit) {}

    public function index(): View
    {
        $values = [];
        foreach (self::KEYS as $k) {
            $values[$k] = Setting::get($k, match ($k) {
                'seller_name' => config('platform.seller.name'), 'seller_address' => config('platform.seller.address'),
                'seller_email' => config('platform.seller.email'), 'invoice_prefix' => config('platform.billing.invoice_prefix'),
                'tax_percent' => '0', default => null,
            });
        }

        return view('admin.settings.index', ['values' => $values, 'billing' => config('platform.billing'), 'drivers' => [
            'Cloudflare' => config('services.cloudflare.driver'), 'Payments (bKash)' => config('payments.gateways.bkash.driver'),
            'Queue' => config('queue.default'), 'Cache' => config('cache.default'), 'Mail' => config('mail.default'),
        ]]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'seller_name' => 'required|string|max:120', 'seller_address' => 'nullable|string|max:500', 'seller_email' => 'required|email',
            'seller_tax_id' => 'nullable|string|max:60', 'tax_percent' => 'required|numeric|min:0|max:50',
            'invoice_prefix' => 'required|alpha_dash|max:10', 'support_email' => 'nullable|email',
        ]);
        foreach ($data as $k => $v) {
            Setting::put($k, $k === 'tax_percent' ? number_format((float) $v, 2, '.', '') : $v);
        }
        $this->audit->log('settings.updated', null, $data);

        return back()->with('success', 'Settings saved.');
    }

    public function templates(): View
    {
        $stored = NotificationTemplate::all()->keyBy('key');

        return view('admin.settings.templates', ['templates' => collect(Notifier::KEYS)->map(fn ($def, $key) => [
            'key' => $key, 'subject' => $stored[$key]->subject ?? $def[0], 'body' => $stored[$key]->body ?? $def[1], 'custom' => isset($stored[$key]),
        ])]);
    }

    public function updateTemplate(Request $request, string $key): RedirectResponse
    {
        abort_unless(array_key_exists($key, Notifier::KEYS), 404);
        $data = $request->validate(['subject' => 'required|string|max:200', 'body' => 'required|string|max:5000']);
        NotificationTemplate::updateOrCreate(['key' => $key], $data + ['is_active' => true]);
        $this->audit->log('notification_template.updated', null, ['key' => $key]);

        return back()->with('success', 'Template saved.');
    }

    public function api(): View
    {
        return view('admin.settings.api', [
            'tokenCount' => \Laravel\Sanctum\PersonalAccessToken::count(),
            'recentTokens' => \Laravel\Sanctum\PersonalAccessToken::with('tokenable')->latest()->limit(20)->get(),
        ]);
    }

    public function staff(): View
    {
        return view('admin.settings.staff', [
            'staff' => User::whereIn('role', User::STAFF_ROLES)->orderBy('role')->get(),
            'roles' => Role::with('permissions')->orderBy('id')->get(),
            'permissions' => Permission::orderBy('name')->get(),
        ]);
    }

    public function updateRole(Request $request, Role $role): RedirectResponse
    {
        abort_if($role->name === User::ROLE_SUPER_ADMIN, 403);
        abort_unless($request->user()->isSuperAdmin(), 403);
        $data = $request->validate(['permissions' => 'array', 'permissions.*' => 'integer|exists:permissions,id']);
        $role->permissions()->sync($data['permissions'] ?? []);
        Cache::forget('role_permissions:'.$role->name);
        $this->audit->log('role.permissions_updated', $role, ['permissions' => $data['permissions'] ?? []]);

        return back()->with('success', 'Role permissions saved.');
    }
}
