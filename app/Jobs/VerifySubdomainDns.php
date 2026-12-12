<?php

namespace App\Jobs;

use App\Models\Subdomain;
use App\Services\Dns\DnsResolver;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/** Checks public DNS resolution of an active subdomain and records the result. */
class VerifySubdomainDns implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public function __construct(public int $subdomainId, public int $round = 1) {}

    public function handle(DnsResolver $resolver): void
    {
        $subdomain = Subdomain::find($this->subdomainId);
        if (! $subdomain || $subdomain->status !== 'active') {
            return;
        }

        $values = $resolver->lookup($subdomain->fqdn, $subdomain->record_type);
        if (! $values && $subdomain->record_type === 'CNAME') {
            // CNAME flattening / proxied records resolve to A/AAAA instead.
            $values = array_merge($resolver->lookup($subdomain->fqdn, 'A'), $resolver->lookup($subdomain->fqdn, 'AAAA'));
        }

        if ($subdomain->proxied) {
            $ok = $values !== [];
            $result = $ok ? 'Resolving through Cloudflare proxy.' : 'Not resolving yet; DNS propagation can take a few minutes.';
        } else {
            $ok = in_array(strtolower($subdomain->target), array_map('strtolower', $values), true);
            $result = $ok ? 'Resolves to the configured target.' : ($values ? 'Resolves to a different value: '.implode(', ', array_slice($values, 0, 3)) : 'Not resolving yet; DNS propagation can take a few minutes.');
        }

        $subdomain->update(['last_verified_at' => now(), 'last_verification_result' => ($ok ? 'ok: ' : 'pending: ').$result]);

        if (! $ok && $this->round < 6) {
            self::dispatch($subdomain->id, $this->round + 1)->delay(now()->addMinutes(2 ** $this->round));
        }
    }
}
