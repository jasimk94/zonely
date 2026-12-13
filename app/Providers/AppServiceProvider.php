<?php

namespace App\Providers;

use App\Models\Invoice;
use App\Models\Mailbox;
use App\Models\Order;
use App\Models\Setting;
use App\Models\Subdomain;
use App\Models\Subscription;
use App\Models\SupportTicket;
use App\Models\TempInbox;
use App\Models\User;
use App\Policies\OwnedResourcePolicy;
use App\Services\Dns\DnsResolver;
use App\Services\Dns\FakeDnsResolver;
use App\Services\Dns\SystemDnsResolver;
use App\Services\Mail\SmtpSettings;
use App\Services\Notifications\Notifier;
use App\Services\Payments\BkashSettings;
use App\Services\Registrar\NullRegistrar;
use App\Services\Registrar\RegistrarInterface;
use App\Services\Subscriptions\SubscriptionService;
use App\Support\Background;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Registered;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(DnsResolver::class, fn () => config('services.dns_resolver.driver') === 'fake' || config('services.cloudflare.driver') === 'fake'
            ? new FakeDnsResolver
            : new SystemDnsResolver);
        $this->app->bind(RegistrarInterface::class, NullRegistrar::class);
    }

    public function boot(): void
    {
        // Queue worker heartbeat: without one, jobs run directly after the response (App\Support\Background).
        Queue::looping(fn () => Background::queueBeat());
        Queue::after(fn () => Background::queueBeat());

        // Admin SMTP server (Admin → Settings → SMTP) becomes the default mailer when enabled.
        SmtpSettings::apply();

        // bKash credentials from Admin → Payments → bKash replace the .env values when turned on.
        BkashSettings::apply();
        \App\Services\Cloudflare\CloudflareSettings::apply();

        // Admin-managed temporary mail policy overrides config defaults.
        rescue(function () {
            if ($policy = Setting::get('temp_mail_policy')) {
                config(['platform.temp_mail' => array_merge(config('platform.temp_mail'), $policy)]);
            }
        }, null, false);

        Model::preventLazyLoading(! $this->app->isProduction() && ! $this->app->runningUnitTests());
        Model::preventSilentlyDiscardingAttributes(! $this->app->isProduction());

        Password::defaults(fn () => $this->app->isProduction()
            ? Password::min(10)->letters()->mixedCase()->numbers()->uncompromised()
            : Password::min(8));

        foreach ([Subdomain::class, Mailbox::class, TempInbox::class, Invoice::class, SupportTicket::class, Subscription::class, Order::class] as $model) {
            Gate::policy($model, OwnedResourcePolicy::class);
        }
        Gate::define('perm', fn (User $user, string $permission) => $user->hasPermission($permission));

        RateLimiter::for('api', fn (Request $r) => Limit::perMinute(120)->by($r->user()?->id ?: $r->ip()));
        RateLimiter::for('sensitive', fn (Request $r) => [
            Limit::perMinute(10)->by('u:'.($r->user()?->id ?: $r->ip())),
            Limit::perHour(100)->by('ip:'.$r->ip()),
        ]);
        RateLimiter::for('dns-changes', fn (Request $r) => Limit::perMinute(20)->by($r->user()?->id ?: $r->ip()));
        RateLimiter::for('payment-callbacks', fn (Request $r) => Limit::perMinute(60)->by($r->ip()));
        RateLimiter::for('inbound-mail', fn (Request $r) => Limit::perMinute(600)->by($r->ip()));
        RateLimiter::for('public-forms', fn (Request $r) => Limit::perMinute(5)->by($r->ip()));

        Event::listen(Login::class, function (Login $event) {
            if ($event->user instanceof User) {
                $event->user->forceFill(['last_login_at' => now(), 'last_login_ip' => request()->ip()])->saveQuietly();
            }
        });
        Event::listen(Registered::class, function (Registered $event) {
            if ($event->user instanceof User) {
                app(SubscriptionService::class)->startDefault($event->user);
                app(Notifier::class)->send($event->user, 'welcome');
            }
        });
    }
}
