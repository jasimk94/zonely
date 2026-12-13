<?php

namespace App\Jobs;

use App\Models\MailDomain;
use App\Services\Mail\MailRoutingService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/** Sets up Cloudflare Email Routing for one mail domain (see MailRoutingService). Retries on temporary errors. */
class SetupMailRouting implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 5;

    public array $backoff = [15, 60, 300, 900];

    public function __construct(public int $mailDomainId) {}

    public function uniqueId(): string
    {
        return 'mail-routing-'.$this->mailDomainId;
    }

    public function handle(MailRoutingService $routing): void
    {
        if ($mailDomain = MailDomain::find($this->mailDomainId)) {
            $routing->setup($mailDomain);
        }
    }
}
