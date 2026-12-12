<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\MailProviderProfile;
use App\Services\Audit\AuditLogger;
use App\Services\MailProviders\MailProviderManager;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * Mail provider profiles. DNS records are entered exactly as supplied by the provider; the platform
 * never invents MX/DKIM values. Credentials are encrypted and never sent back to the browser.
 */
class MailProviderController extends Controller
{
    public function __construct(private AuditLogger $audit) {}

    public function index(): View
    {
        return view('admin.mail-providers.index', ['profiles' => MailProviderProfile::latest()->get()]);
    }

    public function create(): View
    {
        return view('admin.mail-providers.form', ['profile' => new MailProviderProfile(['driver' => 'local_inbound', 'capabilities' => ['temp_mail'], 'is_active' => true]), 'drivers' => array_keys(MailProviderManager::DRIVERS)]);
    }

    public function store(Request $request): RedirectResponse
    {
        $profile = MailProviderProfile::create($this->validated($request, new MailProviderProfile));
        $this->audit->log('mail_provider.created', $profile, ['name' => $profile->name, 'driver' => $profile->driver]);

        return redirect()->route('admin.mail-providers.edit', $profile)->with('success', 'Mail provider profile created.');
    }

    public function edit(MailProviderProfile $mailProvider): View
    {
        return view('admin.mail-providers.form', ['profile' => $mailProvider, 'drivers' => array_keys(MailProviderManager::DRIVERS)]);
    }

    public function update(Request $request, MailProviderProfile $mailProvider): RedirectResponse
    {
        $mailProvider->update($this->validated($request, $mailProvider));
        $this->audit->log('mail_provider.updated', $mailProvider, ['name' => $mailProvider->name]);

        return back()->with('success', 'Mail provider profile saved.');
    }

    private function validated(Request $request, MailProviderProfile $profile): array
    {
        $data = $request->validate([
            'name' => 'required|string|max:100',
            'driver' => 'required|in:'.implode(',', array_keys(MailProviderManager::DRIVERS)),
            'capabilities' => 'array', 'capabilities.*' => 'in:temp_mail,mailbox,forwarding',
            'is_active' => 'boolean',
            'settings.base_url' => 'nullable|url:https|max:255',
            'settings.imap_host' => 'nullable|string|max:255', 'settings.imap_port' => 'nullable|integer', 'settings.imap_security' => 'nullable|in:ssl,starttls',
            'settings.pop_host' => 'nullable|string|max:255', 'settings.pop_port' => 'nullable|integer',
            'settings.smtp_host' => 'nullable|string|max:255', 'settings.smtp_port' => 'nullable|integer', 'settings.smtp_security' => 'nullable|in:ssl,starttls',
            'settings.webmail_url' => 'nullable|url:https|max:255',
            'api_token' => 'nullable|string|max:500',
            'inbound_secret' => 'nullable|string|min:24|max:200',
            'records' => 'nullable|array|max:30',
            'records.*.type' => 'nullable|in:MX,TXT,CNAME,SRV,A,AAAA',
            'records.*.name' => 'nullable|string|max:253',
            'records.*.content' => 'nullable|string|max:2048',
            'records.*.priority' => 'nullable|integer|min:0|max:65535',
            'records.*.purpose' => 'nullable|in:mail_mx,mail_spf,mail_dkim,mail_dmarc,mail_verification,mail_other',
        ]);

        $caps = $data['capabilities'] ?? [];
        if ($data['driver'] === 'local_inbound') {
            $caps = array_values(array_intersect($caps, ['temp_mail'])); // inbound processing cannot host mailboxes
        }
        $credentials = $profile->credentials ?? [];
        if (! empty($data['api_token'])) {
            $credentials['api_token'] = $data['api_token'];
        }
        if (! empty($data['inbound_secret'])) {
            $credentials['inbound_secret'] = $data['inbound_secret'];
        }
        if (in_array($data['driver'], ['local_inbound', 'local_mail'], true) && empty($credentials['inbound_secret'])) {
            $credentials['inbound_secret'] = Str::random(48);
        }
        $records = collect($data['records'] ?? [])->filter(fn ($r) => ! empty($r['type']) && isset($r['content']) && $r['content'] !== '')
            ->map(fn ($r) => array_filter(['type' => strtoupper($r['type']), 'name' => $r['name'] ?: '@', 'content' => $r['content'], 'priority' => $r['priority'] ?? null, 'purpose' => $r['purpose'] ?? null], fn ($v) => $v !== null))
            ->values()->all();

        return [
            'name' => $data['name'], 'driver' => $data['driver'], 'capabilities' => $caps, 'is_active' => $request->boolean('is_active'),
            'settings' => array_filter($data['settings'] ?? [], fn ($v) => $v !== null && $v !== ''),
            'credentials' => $credentials, 'dns_records' => $records,
        ];
    }
}
