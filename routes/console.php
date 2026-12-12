<?php

use App\Jobs\CheckMailDns;
use App\Models\Domain;
use App\Models\MailDomain;
use App\Models\Mailbox;
use App\Services\Domains\DomainService;
use App\Services\Mail\MailboxService;
use App\Services\Payments\CheckoutService;
use App\Services\Subscriptions\SubscriptionService;
use App\Services\TemporaryMail\TempInboxService;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('subscriptions:lifecycle', function (SubscriptionService $service) {
    $this->info(json_encode($service->processLifecycle()));
})->purpose('Advance subscription states (renewal reminders, past due, grace, suspension)');

Artisan::command('temp-mail:cleanup', function (TempInboxService $service) {
    $this->info(json_encode($service->cleanup()));
})->purpose('Expire temporary inboxes and delete expired messages');

Artisan::command('payments:sweep', function (CheckoutService $service) {
    $this->info(json_encode($service->sweep()));
})->purpose('Reconcile pending payments with the gateway and expire stale orders');

Artisan::command('domains:check-verifications', function (DomainService $service) {
    $n = 0;
    Domain::where('verification_status', 'pending')->whereHas('verifications', fn ($q) => $q->where('status', 'pending'))
        ->each(function (Domain $d) use ($service, &$n) {
            $n += $service->checkVerification($d) ? 1 : 0;
        });
    $this->info("verified: {$n}");
})->purpose('Re-check pending domain ownership TXT records');

Artisan::command('mail:check-dns', function () {
    MailDomain::where('status', 'active')->pluck('id')->each(fn ($id) => CheckMailDns::dispatch($id));
})->purpose('Re-check MX/SPF/DKIM/DMARC for all mail domains');

Artisan::command('mail:sync-usage', function (MailboxService $service) {
    Mailbox::where('type', 'mailbox')->where('status', 'active')->each(fn ($m) => $service->syncUsage($m));
})->purpose('Refresh mailbox storage usage from providers');

Schedule::command('temp-mail:cleanup')->everyTenMinutes()->withoutOverlapping();
Schedule::command('payments:sweep')->everyTenMinutes()->withoutOverlapping();
Schedule::command('subscriptions:lifecycle')->hourly()->withoutOverlapping();
Schedule::command('domains:check-verifications')->hourly()->withoutOverlapping();
Schedule::command('mail:check-dns')->daily();
Schedule::command('mail:sync-usage')->dailyAt('02:30');
Schedule::command('queue:prune-failed --hours=720')->daily();
Schedule::command('sanctum:prune-expired --hours=24')->daily();

Artisan::command('domains:expirations', function (\App\Services\Subdomains\DomainLifecycleService $service) {
    $this->info(json_encode($service->processExpirations()));
})->purpose('Send domain expiry reminders, auto-renew from balance, expire unpaid domains (nothing is deleted)');

Artisan::command('mail:expirations', function (MailboxService $service) {
    $this->info(json_encode($service->processExpirations()));
})->purpose('Send email-account expiry reminders, auto-renew from balance, suspend unpaid accounts (mail is kept)');

Schedule::command('domains:expirations')->hourly()->withoutOverlapping();
Schedule::command('mail:expirations')->hourly()->withoutOverlapping();
