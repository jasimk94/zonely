<?php

namespace App\Jobs;

use App\Models\MailDomain;
use App\Services\Mail\MailDomainService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class CheckMailDns implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function __construct(public int $mailDomainId) {}

    public function handle(MailDomainService $service): void
    {
        if ($md = MailDomain::with('domain', 'provider')->find($this->mailDomainId)) {
            $service->checkDns($md);
        }
    }
}
