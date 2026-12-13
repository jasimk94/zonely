<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Jobs\SetupMailRouting;
use App\Models\MailDomain;
use App\Services\Audit\AuditLogger;
use App\Services\Mail\BuiltInMail;
use App\Services\Mail\SmtpSettings;
use App\Support\Background;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * Admin → Mail → Mail server. The built-in mail server is the only mail system: incoming mail arrives
 * through Cloudflare Email Routing and a Worker that this app deploys; outgoing mail uses the SMTP server.
 */
class MailServerController extends Controller
{
    public function __construct(private AuditLogger $audit) {}

    public function index(): View
    {
        $profile = BuiltInMail::profile();

        return view('admin.mail-server.index', [
            'settings' => BuiltInMail::settings(),
            'storageMb' => BuiltInMail::storageMb(),
            'workerName' => BuiltInMail::workerName(),
            'inboundUrl' => BuiltInMail::inboundUrl(),
            'records' => array_pad((array) $profile->dns_records, max(4, count((array) $profile->dns_records) + 2), []),
            'smtpReady' => SmtpSettings::isConfigured(),
            'mailDomains' => MailDomain::with('domain.zone')->withCount('mailboxes')
                ->where('mail_provider_profile_id', $profile->id)->orderByDesc('id')->get(),
            'cloudflareFake' => config('services.cloudflare.driver') === 'fake',
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'storage_mb' => 'required|integer|min:50|max:102400',
            'worker_name' => ['nullable', 'string', 'max:63', 'regex:/^[a-z0-9][a-z0-9-]*$/'],
            'records' => 'nullable|array|max:20',
            'records.*.type' => 'nullable|in:MX,TXT,CNAME,SRV,A,AAAA',
            'records.*.name' => 'nullable|string|max:253',
            'records.*.content' => 'nullable|string|max:2048',
            'records.*.priority' => 'nullable|integer|min:0|max:65535',
            'records.*.purpose' => 'nullable|in:mail_spf,mail_dkim,mail_dmarc,mail_verification,mail_other',
        ]);

        BuiltInMail::saveSettings(['storage_mb' => (int) $data['storage_mb'], 'worker_name' => $data['worker_name'] ?: BuiltInMail::DEFAULT_WORKER]);

        // Extra records exactly as the admin's SMTP provider gives them (MX is managed by Cloudflare Email Routing).
        $records = collect($data['records'] ?? [])->filter(fn ($r) => ! empty($r['type']) && isset($r['content']) && $r['content'] !== '' && $r['type'] !== 'MX')
            ->map(fn ($r) => array_filter(['type' => strtoupper($r['type']), 'name' => ($r['name'] ?? '') ?: '@', 'content' => $r['content'], 'priority' => $r['priority'] ?? null, 'purpose' => $r['purpose'] ?? 'mail_other'], fn ($v) => $v !== null))
            ->values()->all();
        BuiltInMail::profile()->update(['dns_records' => $records]);

        $this->audit->log('mail_server.updated', null, ['storage_mb' => (int) $data['storage_mb'], 'records' => count($records)]);

        return back()->with('success', 'Mail server settings saved.');
    }

    public function regenerateSecret(): RedirectResponse
    {
        $profile = BuiltInMail::profile();
        $profile->update(['credentials' => array_merge((array) $profile->credentials, ['inbound_secret' => Str::random(48)])]);
        $this->audit->log('mail_server.secret_rotated', $profile);
        $this->setupAll();

        return back()->with('success', 'New signing secret created. The Cloudflare Worker is being updated with it.');
    }

    /** Run the Cloudflare setup again for one domain, or for every domain. */
    public function setup(Request $request): RedirectResponse
    {
        $id = $request->integer('mail_domain_id');
        if ($id) {
            $md = MailDomain::findOrFail($id);
            $md->update(['routing_status' => 'pending', 'routing_error' => null]);
            Background::dispatch(new SetupMailRouting($md->id));
        } else {
            $this->setupAll();
        }

        return back()->with('success', 'Mail setup started. The status below updates when it finishes.');
    }

    private function setupAll(): void
    {
        MailDomain::where('mail_provider_profile_id', BuiltInMail::profile()->id)->each(function (MailDomain $md) {
            $md->update(['routing_status' => 'pending', 'routing_error' => null]);
            Background::dispatch(new SetupMailRouting($md->id));
        });
    }
}
