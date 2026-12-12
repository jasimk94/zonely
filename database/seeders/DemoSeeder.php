<?php

namespace Database\Seeders;

use App\Models\CloudflareConnection;
use App\Models\MailProviderProfile;
use App\Models\User;
use App\Services\Cloudflare\CloudflareConnectionService;
use App\Services\Domains\DomainCapabilityService;
use App\Services\Domains\DomainService;
use App\Services\Mail\MailDomainService;
use App\Services\Subscriptions\SubscriptionService;
use Illuminate\Database\Seeder;

/**
 * Local demo data matching the spec's examples (§4.2). Uses the fake Cloudflare driver.
 * Never run in production.
 */
class DemoSeeder extends Seeder
{
    public function run(): void
    {
        if (app()->isProduction()) {
            return;
        }

        $admin = User::firstOrNew(['email' => 'admin@example.com']);
        $admin->fill(['name' => 'Platform Admin', 'password' => 'password'])->forceFill(['role' => 'super_admin', 'email_verified_at' => now()])->save();

        $customer = User::firstOrNew(['email' => 'customer@example.com']);
        $customer->fill(['name' => 'Demo Customer', 'password' => 'password'])->forceFill(['role' => 'customer', 'email_verified_at' => now()])->save();
        if (! $customer->subscriptions()->exists()) {
            app(SubscriptionService::class)->startDefault($customer);
        }
        auth()->setUser($admin);

        $connection = CloudflareConnection::firstOrCreate(['name' => 'Platform Cloudflare'], ['type' => 'platform', 'api_token' => 'local-development-token-not-real', 'status' => 'active']);
        $cf = app(CloudflareConnectionService::class);

        $profile = MailProviderProfile::firstOrCreate(['name' => 'Platform inbound (temporary mail)'], [
            'driver' => 'local_inbound', 'capabilities' => ['temp_mail'], 'is_active' => true,
            'credentials' => ['inbound_secret' => 'local-inbound-secret-change-me-0123456789'],
            // Replace with the exact records supplied by your inbound processing provider.
            'dns_records' => [['type' => 'MX', 'name' => '@', 'content' => 'inbound.mail-provider.example', 'priority' => 10, 'purpose' => 'mail_mx']],
        ]);

        // Built-in mail server: email accounts + webmail hosted by this application.
        $builtin = MailProviderProfile::firstOrCreate(['name' => 'Built-in mail server'], [
            'driver' => 'local_mail', 'capabilities' => ['mailbox', 'forwarding', 'temp_mail'], 'is_active' => true,
            'credentials' => ['inbound_secret' => 'local-mail-inbound-secret-change-me-0123456789'],
            // Placeholder for development only — replace with the MX host of your real mail server.
            'dns_records' => [['type' => 'MX', 'name' => '@', 'content' => 'mx.mail-server.example', 'priority' => 10, 'purpose' => 'mail_mx']],
        ]);

        $domains = app(DomainService::class);
        $caps = app(DomainCapabilityService::class);
        $mail = app(MailDomainService::class);

        $examples = [
            'alpha.example.com' => [true, false],
            'beta.example.com' => [false, true],
            'gamma.example.com' => [true, true],
            'old.example.com' => [false, false],
        ];
        foreach ($examples as $name => [$sub, $mailOn]) {
            if (\App\Models\Domain::where('name', $name)->exists()) {
                continue;
            }
            $zone = $cf->addLocalZone($connection, $name);
            $domain = $domains->createPlatformDomain([
                'name' => $name, 'cloudflare_zone_id' => $zone->id, 'status' => 'active',
                'subdomain_record_type' => 'CNAME', 'subdomain_default_target' => 'edge.zonely-hosting.net', 'subdomain_ttl' => 1,
                'customer_creation_enabled' => true, 'max_subdomains' => 1000,
            ], $admin);
            $caps->update($domain, ['subdomain_enabled' => $sub, 'mail_enabled' => $mailOn, 'temp_mail_enabled' => $mailOn, 'mailbox_enabled' => $mailOn, 'forwarding_enabled' => $mailOn], [], $admin);
            if ($mailOn) {
                $mail->configure($domain, $builtin, $admin);
            }
        }
    }
}
