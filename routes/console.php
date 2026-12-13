<?php

use App\Jobs\CheckMailDns;
use App\Models\Domain;
use App\Models\Mailbox;
use App\Models\MailDomain;
use App\Models\User;
use App\Services\Domains\DomainService;
use App\Services\Mail\MailboxService;
use App\Services\Mail\RawInboundMail;
use App\Services\Payments\CheckoutService;
use App\Services\Subdomains\DomainLifecycleService;
use App\Services\Subscriptions\SubscriptionService;
use App\Services\TemporaryMail\InboundMailService;
use App\Services\TemporaryMail\TempInboxService;
use App\Support\Background;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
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

Artisan::command('domains:expirations', function (DomainLifecycleService $service) {
    $this->info(json_encode($service->processExpirations()));
})->purpose('Send domain expiry reminders, auto-renew from balance, expire unpaid domains (nothing is deleted)');

Artisan::command('mail:expirations', function (MailboxService $service) {
    $this->info(json_encode($service->processExpirations()));
})->purpose('Send email-account expiry reminders, auto-renew from balance, suspend unpaid accounts (mail is kept)');

Schedule::command('domains:expirations')->hourly()->withoutOverlapping();
Schedule::command('mail:expirations')->hourly()->withoutOverlapping();

/*
| Inbound mail by pipe (cPanel → Email → Forwarders / Default Address → "Pipe to a program"):
|   |/usr/local/bin/php /home/USER/zonely/artisan mail:pipe
| Reads one raw message from STDIN and delivers it to every matching email account / temporary
| inbox on this platform. Prints nothing on success (any output would make the mail server bounce).
| Exit code 75 (temporary failure) asks the mail server to retry later.
*/
Artisan::command('mail:pipe {--to=* : Envelope recipient(s); detected from headers when omitted} {--file= : Read the message from a file instead of STDIN}', function (InboundMailService $inbound) {
    $limit = (int) config('platform.temp_mail.max_message_bytes', 10485760) * 3 + 1;
    $raw = $this->option('file') ? @file_get_contents($this->option('file'), false, null, 0, $limit) : stream_get_contents(STDIN, $limit);
    if ($raw === false || trim($raw) === '') {
        return 0;
    }
    try {
        $r = app(RawInboundMail::class)->deliver($raw, (array) $this->option('to'));
        Log::info('mail:pipe', $r);

        return 0;
    } catch (QueryException $e) {
        Log::error('mail:pipe database unavailable', ['error' => $e->getMessage()]);

        return 75; // EX_TEMPFAIL: the mail server keeps the message and retries
    }
})->purpose('Deliver one raw email from STDIN (cPanel pipe) to local email accounts');

Artisan::command('app:create-admin {email} {--name=Administrator} {--password=}', function () {
    $email = strtolower(trim($this->argument('email')));
    if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $this->error('Enter a valid email address.');

        return 1;
    }
    $password = $this->option('password') ?: $this->secret('Password (min 12 characters)');
    if (strlen((string) $password) < 12) {
        $this->error('Use at least 12 characters.');

        return 1;
    }
    $user = User::firstOrNew(['email' => $email]);
    $user->fill(['name' => $user->name ?: $this->option('name'), 'password' => $password])
        ->forceFill(['role' => 'super_admin', 'email_verified_at' => now(), 'status' => 'active'])->save();
    $this->info("Super admin ready: {$email}");

    return 0;
})->purpose('Create (or promote) the first super admin account');

/*
| Shared hosting has no always-on process. With QUEUE_WORK_FROM_SCHEDULER=true, the per-minute
| cron (schedule:run) also processes queued jobs for up to ~50 seconds.
*/
if (env('QUEUE_WORK_FROM_SCHEDULER', true)) {
    Schedule::command('queue:work --stop-when-empty --max-time=50 --tries=5 --sleep=1')->everyMinute()->withoutOverlapping(5);
}

/*
| Keep the admin domain list in step with Cloudflare: new zones added in the Cloudflare
| account are listed automatically (services stay OFF until the admin enables them).
*/
Artisan::command('cloudflare:sync', function () {
    \Illuminate\Support\Facades\Cache::forget('cloudflare:verify-records'); // a manual sync always checks records
    foreach (Background::syncCloudflare() as $line) {
        $this->line($line);
    }
})->purpose('Sync Cloudflare zones, list new ones as domains and finish any pending mail setup');
Schedule::command('cloudflare:sync')->everyFifteenMinutes()->withoutOverlapping();

// Diagnose the Cloudflare token: real permission checks (incl. a test DNS write) and recent failures.
Artisan::command('cloudflare:diagnose', function () {
    $this->line('Mode: '.(config('services.cloudflare.driver') === 'fake' ? 'TEST (simulated)' : 'REAL'));
    foreach (\App\Models\CloudflareConnection::all() as $c) {
        $zone = $c->zones()->where('zone_id', 'not like', 'local-%')->orderBy('name')->first();
        $this->info("Connection {$c->name} (status {$c->status}, account ".($c->account_id ?: 'unknown').', zone tested: '.($zone?->name ?? 'none').')');
        $client = app(\App\Services\Dns\DnsProviderFactory::class)->client($c);
        foreach ($client->checkPermissions($zone?->zone_id, $zone?->name) as $r) {
            $this->line(($r['ok'] ? '  OK   ' : '  FAIL ').$r['permission'].' — '.$r['detail']);
        }
    }
    $this->info('Failed customer domains:');
    foreach (\App\Models\Subdomain::where('status', 'failed')->with('domain.zone')->limit(20)->get() as $s) {
        $this->line("  {$s->fqdn} (zone ".($s->domain?->zone?->name ?? 'none').'): '.$s->last_error);
    }
    $this->info('Failed mail domains:');
    foreach (\App\Models\MailDomain::where('routing_status', 'failed')->with('domain')->limit(20)->get() as $m) {
        $this->line('  '.($m->domain?->name ?? '?').': '.$m->routing_error);
    }
})->purpose('Check the Cloudflare token permissions and list failed setups');

// Pull mode: fetch mail the Cloudflare Worker stored in Workers KV (works without a public URL).
Artisan::command('mail:pull', function () {
    $this->info('Delivered '.\App\Services\Mail\BuiltInMail::pull().' message(s) from Cloudflare.');
})->purpose('Fetch incoming mail stored by the Cloudflare mail Worker');
Schedule::command('mail:pull')->everyMinute()->withoutOverlapping(5);

// Heartbeat: lets the admin panel tell whether the cron job runs (see App\Support\Background).
Schedule::call(fn () => Cache::put('heartbeat:scheduler', now()->timestamp, 86400))->everyMinute()->name('heartbeat');
