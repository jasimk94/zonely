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

    public function index(Request $request): View
    {
        $profile = BuiltInMail::profile();
        $mailDomains = MailDomain::with('domain.zone.connection')->withCount('mailboxes')
            ->where('mail_provider_profile_id', $profile->id)->orderByDesc('id')->get();
        $here = $request->getSchemeAndHttpHost();

        return view('admin.mail-server.index', [
            'settings' => BuiltInMail::settings(),
            'storageMb' => BuiltInMail::storageMb(),
            'workerName' => BuiltInMail::workerName(),
            'inboundUrl' => BuiltInMail::inboundUrl(),
            'records' => array_pad((array) $profile->dns_records, max(4, count((array) $profile->dns_records) + 2), []),
            'smtpReady' => SmtpSettings::isConfigured(),
            'mailDomains' => $mailDomains,
            'cloudflareFake' => config('services.cloudflare.driver') === 'fake',
            'deliveryMode' => BuiltInMail::deliveryMode(),
            'publicUrl' => (string) (BuiltInMail::settings()['public_url'] ?? ''),
            'suggestedUrl' => BuiltInMail::isPublicUrl($here.'/') && ! BuiltInMail::isPublicUrl(BuiltInMail::inboundUrl()) ? $here : null,
            'lastPull' => \Illuminate\Support\Facades\Cache::get('mail:last_pull'),
            'connections' => \App\Models\CloudflareConnection::all(),
            'dnsByDomain' => $mailDomains->take(25)->mapWithKeys(fn (MailDomain $md) => [$md->id => $this->routingDns($md)]),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'storage_mb' => 'required|integer|min:50|max:102400',
            'worker_name' => ['nullable', 'string', 'max:63', 'regex:/^[a-z0-9][a-z0-9-]*$/'],
            'public_url' => 'nullable|url:https|max:255',
            'records' => 'nullable|array|max:20',
            'records.*.type' => 'nullable|in:MX,TXT,CNAME,SRV,A,AAAA',
            'records.*.name' => 'nullable|string|max:253',
            'records.*.content' => 'nullable|string|max:2048',
            'records.*.priority' => 'nullable|integer|min:0|max:65535',
            'records.*.purpose' => 'nullable|in:mail_spf,mail_dkim,mail_dmarc,mail_verification,mail_other',
        ]);

        $before = BuiltInMail::inboundUrl().'|'.BuiltInMail::workerName();
        BuiltInMail::saveSettings([
            'storage_mb' => (int) $data['storage_mb'],
            'worker_name' => $data['worker_name'] ?: BuiltInMail::DEFAULT_WORKER,
            'public_url' => rtrim((string) ($data['public_url'] ?? ''), '/'),
        ]);
        if ($before !== BuiltInMail::inboundUrl().'|'.BuiltInMail::workerName()) {
            $this->setupAll(); // the Worker must learn the new address / name
        }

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

    /**
     * Records Cloudflare Email Routing needs on this domain, read live from Cloudflare (cached 10 min).
     * Values are never made up: when Cloudflare cannot be asked, an empty list is returned.
     */
    private function routingDns(MailDomain $md): array
    {
        $zone = $md->domain?->zone;
        if (! $zone || ! $zone->connection || config('services.cloudflare.driver') === 'fake' || str_starts_with((string) $zone->zone_id, 'local-')) {
            return [];
        }

        return \Illuminate\Support\Facades\Cache::remember('mail-routing-dns:'.$zone->zone_id, 600, function () use ($zone) {
            try {
                return collect((new \App\Services\Cloudflare\CloudflareClient($zone->connection->api_token, $zone->connection->account_id))->emailRoutingDns($zone->zone_id))
                    ->filter(fn ($r) => is_array($r) && isset($r['type'], $r['content']))
                    ->map(fn ($r) => array_intersect_key($r, array_flip(['type', 'name', 'content', 'priority'])))->values()->all();
            } catch (\App\Exceptions\ProviderException) {
                return [];
            }
        });
    }

    private function setupAll(): void
    {
        MailDomain::where('mail_provider_profile_id', BuiltInMail::profile()->id)->each(function (MailDomain $md) {
            $md->update(['routing_status' => 'pending', 'routing_error' => null]);
            Background::dispatch(new SetupMailRouting($md->id));
        });
    }
}
