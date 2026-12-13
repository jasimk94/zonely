<?php

namespace App\Services\Mail;

use App\Exceptions\ProviderException;
use App\Exceptions\ServiceException;
use App\Jobs\PublishMailDnsRecords;
use App\Models\DnsRecord;
use App\Models\Domain;
use App\Models\MailDomain;
use App\Models\MailProviderProfile;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Dns\DnsResolver;
use App\Services\MailProviders\MailProviderManager;
use App\Support\Background;

/**
 * Attaches a mail-provider routing profile to a domain, registers the domain with the provider and
 * publishes the provider's exact DNS records through Cloudflare (or lists them for manual DNS).
 */
class MailDomainService
{
    public function __construct(
        private MailProviderManager $providers,
        private DnsResolver $resolver,
        private AuditLogger $audit,
    ) {}

    public function configure(Domain $domain, MailProviderProfile $profile, User $actor, bool $publishDns = true): MailDomain
    {
        if (! $profile->is_active) {
            throw ServiceException::make('provider_inactive', 'The selected mail provider profile is inactive.', 'mail_provider_profile_id');
        }

        $mailDomain = MailDomain::updateOrCreate(['domain_id' => $domain->id], ['mail_provider_profile_id' => $profile->id, 'status' => 'pending', 'last_error' => null]);
        $domain->update(['mail_provider_profile_id' => $profile->id]);

        try {
            $providerDomainId = $this->providers->for($profile)->registerDomain($mailDomain->setRelation('domain', $domain));
            $mailDomain->update(['provider_domain_id' => $providerDomainId, 'status' => 'active']);
        } catch (ProviderException $e) {
            $mailDomain->update(['status' => 'failed', 'last_error' => $e->safeMessage]);
            $this->audit->log('mail_domain.provider_failed', $mailDomain, ['reason' => $e->safeMessage], $actor);

            return $mailDomain;
        }

        $this->audit->log('mail_domain.configured', $mailDomain, ['domain' => $domain->name, 'profile' => $profile->name], $actor);

        if ($publishDns && $domain->dns_mode === 'cloudflare' && $domain->cloudflare_zone_id) {
            Background::dispatch(new PublishMailDnsRecords($mailDomain->id));
        }

        return $mailDomain;
    }

    /** Records the customer/admin must have in DNS, with live status. */
    public function requiredRecords(MailDomain $mailDomain): array
    {
        $records = $this->providers->for($mailDomain->provider)->requiredDnsRecords($mailDomain);

        return array_map(function ($r) use ($mailDomain) {
            $stored = DnsRecord::where('mail_domain_id', $mailDomain->id)->where('type', $r['record']->type)
                ->where('name', $r['record']->name)->where('content', $r['record']->content)->first();

            return [
                'purpose' => $r['purpose'],
                'type' => $r['record']->type,
                'name' => $r['record']->name,
                'content' => $r['record']->content,
                'priority' => $r['record']->priority,
                'ttl' => $r['record']->ttl,
                'published' => $stored?->status === 'active',
                'error' => $stored?->last_error,
            ];
        }, $records);
    }

    /** Check each required record in public DNS and store MX/SPF/DKIM/DMARC status. */
    public function checkDns(MailDomain $mailDomain): MailDomain
    {
        $statuses = ['mx' => 'not_required', 'spf' => 'not_required', 'dkim' => 'not_required', 'dmarc' => 'not_required'];
        foreach ($this->providers->for($mailDomain->provider)->requiredDnsRecords($mailDomain) as $r) {
            $key = match ($r['purpose']) {
                'mail_mx' => 'mx', 'mail_spf' => 'spf', 'mail_dkim' => 'dkim', 'mail_dmarc' => 'dmarc', default => null,
            };
            if (! $key) {
                continue;
            }
            $rec = $r['record'];
            $values = array_map(fn ($v) => strtolower(trim($v, '" ')), $this->resolver->lookup($rec->name, $rec->type));
            $expected = strtolower($rec->type === 'MX' ? ($rec->priority ?? 10).' '.$rec->content : $rec->content);
            $ok = in_array($expected, $values, true) || ($rec->type === 'MX' && in_array(strtolower($rec->content), array_map(fn ($v) => preg_replace('/^\d+\s+/', '', $v), $values), true));
            // Any failure for a category marks the whole category as failing.
            if ($statuses[$key] !== 'missing') {
                $statuses[$key] = $ok ? 'ok' : 'missing';
            }
        }
        $mailDomain->update([
            'mx_status' => $statuses['mx'], 'spf_status' => $statuses['spf'], 'dkim_status' => $statuses['dkim'],
            'dmarc_status' => $statuses['dmarc'], 'dns_checked_at' => now(),
        ]);

        return $mailDomain;
    }
}
