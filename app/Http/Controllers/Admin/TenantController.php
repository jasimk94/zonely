<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ResellerBranding;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Dns\DnsResolver;
use App\Services\Domains\DomainNameNormalizer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Illuminate\View\View;

/** Resellers / white-label tenants (spec §13). */
class TenantController extends Controller
{
    public function __construct(private AuditLogger $audit) {}

    public function index(): View
    {
        return view('admin.tenants.index', ['tenants' => Tenant::withCount('users')->with('branding')->latest()->paginate(25)]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => 'required|string|max:120', 'slug' => 'required|alpha_dash|max:60|unique:tenants,slug',
            'owner_email' => 'nullable|email|exists:users,email', 'markup_percent' => 'nullable|numeric|min:0|max:500',
        ]);
        $tenant = Tenant::create(['name' => $data['name'], 'slug' => $data['slug'], 'markup_percent' => $data['markup_percent'] ?? 0]);
        if (! empty($data['owner_email'])) {
            $owner = User::where('email', $data['owner_email'])->first();
            $owner->forceFill(['tenant_id' => $tenant->id, 'role' => User::ROLE_RESELLER])->save();
            $tenant->members()->attach($owner->id, ['role' => 'owner']);
        }
        $this->audit->log('tenant.created', $tenant, ['name' => $tenant->name]);

        return redirect()->route('admin.tenants.show', $tenant)->with('success', 'Tenant created.');
    }

    public function show(Tenant $tenant): View
    {
        return view('admin.tenants.show', ['tenant' => $tenant->load('branding', 'members'), 'customers' => $tenant->users()->latest()->limit(50)->get()]);
    }

    public function update(Request $request, Tenant $tenant): RedirectResponse
    {
        $data = $request->validate([
            'name' => 'required|string|max:120', 'status' => 'required|in:active,suspended', 'white_label_enabled' => 'boolean',
            'markup_percent' => 'required|numeric|min:0|max:500', 'support_email' => 'nullable|email',
        ]);
        $before = $tenant->only(array_keys($data));
        $tenant->update($data + ['white_label_enabled' => $request->boolean('white_label_enabled')]);
        $this->audit->log('tenant.updated', $tenant, ['before' => $before, 'after' => $tenant->only(array_keys($data))]);
        Cache::flush();

        return back()->with('success', 'Tenant updated.');
    }

    /** Branding fields are strictly validated: no HTML/JS, hex colours only, image uploads only. */
    public function branding(Request $request, Tenant $tenant, DomainNameNormalizer $normalizer): RedirectResponse
    {
        $data = $request->validate([
            'brand_name' => ['required', 'string', 'max:60', 'regex:/^[^<>{}]*$/'],
            'primary_color' => ['required', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'accent_color' => ['required', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'support_email' => 'nullable|email',
            'support_url' => 'nullable|url:https|max:255',
            'portal_domain' => 'nullable|string|max:253',
            'logo' => 'nullable|image|mimes:png,jpg,jpeg,webp|max:1024',
            'favicon' => 'nullable|image|mimes:png,ico|max:256',
        ]);
        $branding = ResellerBranding::firstOrNew(['tenant_id' => $tenant->id]);
        $branding->fill(collect($data)->only(['brand_name', 'primary_color', 'accent_color', 'support_email', 'support_url'])->all());
        if ($request->hasFile('logo')) {
            $branding->logo_path = $request->file('logo')->store('branding', 'public');
        }
        if ($request->hasFile('favicon')) {
            $branding->favicon_path = $request->file('favicon')->store('branding', 'public');
        }
        $portal = ! empty($data['portal_domain']) ? $normalizer->domain($data['portal_domain']) : null;
        if ($portal !== $branding->portal_domain) {
            $branding->portal_domain = $portal;
            $branding->portal_domain_status = $portal ? 'pending' : 'none';
            $branding->portal_verification_token = $portal ? 'zonely-portal='.Str::random(32) : null;
            $branding->portal_verified_at = null;
        }
        $branding->save();
        Cache::forget('branding:'.$portal);
        $this->audit->log('tenant.branding_updated', $tenant, ['portal_domain' => $portal]);

        return back()->with('success', 'Branding saved.');
    }

    public function verifyPortal(Tenant $tenant, DnsResolver $resolver): RedirectResponse
    {
        $b = $tenant->branding;
        abort_unless($b && $b->portal_domain, 404);
        $values = array_map(fn ($v) => trim($v, '"'), $resolver->lookup('_zonely-portal.'.$b->portal_domain, 'TXT'));
        $ok = in_array($b->portal_verification_token, $values, true);
        $b->update(['portal_domain_status' => $ok ? 'verified' : 'failed', 'portal_verified_at' => $ok ? now() : null]);
        Cache::forget('branding:'.$b->portal_domain);
        $this->audit->log('tenant.portal_verification', $tenant, ['ok' => $ok]);

        return back()->with($ok ? 'success' : 'warning', $ok ? 'Portal domain verified. Point it at the platform and issue TLS (e.g. Cloudflare proxy or ACME).' : 'TXT record not found yet.');
    }
}
