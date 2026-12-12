<?php

namespace Database\Seeders;

use App\Models\Plan;
use Illuminate\Database\Seeder;

class PlanSeeder extends Seeder
{
    public function run(): void
    {
        $plans = [
            ['free', 'Free', 'Try the platform with strict limits.', true, true, 0, 0, 0, [
                'subdomain.enabled' => true, 'subdomain.max' => 1, 'subdomain.custom_target' => false, 'dns.manage' => false,
                'temp_mail.max' => 2, 'temp_mail.lifetime_hours' => 1, 'mailbox.max' => 0, 'mailbox.storage_mb' => 0,
                'mail.forwarding' => false, 'mail_domain.custom_max' => 0, 'api.access' => false, 'whitelabel' => false, 'support.level' => 'community',
            ]],
            ['starter', 'Starter', 'For individuals and small projects.', false, false, 199, 1990, 1, [
                'subdomain.enabled' => true, 'subdomain.max' => 10, 'subdomain.custom_target' => true, 'dns.manage' => true,
                'temp_mail.max' => 10, 'temp_mail.lifetime_hours' => 24, 'mailbox.max' => 3, 'mailbox.storage_mb' => 2048,
                'mail.forwarding' => true, 'mail_domain.custom_max' => 1, 'api.access' => true, 'whitelabel' => false, 'support.level' => 'email',
            ]],
            ['business', 'Business', 'Higher quotas, API access and priority support.', false, false, 799, 7990, 2, [
                'subdomain.enabled' => true, 'subdomain.max' => 100, 'subdomain.custom_target' => true, 'dns.manage' => true,
                'temp_mail.max' => 50, 'temp_mail.lifetime_hours' => 168, 'mailbox.max' => 25, 'mailbox.storage_mb' => 10240,
                'mail.forwarding' => true, 'mail_domain.custom_max' => 10, 'api.access' => true, 'whitelabel' => true, 'support.level' => 'priority',
            ]],
        ];
        foreach ($plans as [$slug, $name, $desc, $free, $default, $monthly, $yearly, $sort, $features]) {
            $plan = Plan::updateOrCreate(['slug' => $slug], [
                'name' => $name, 'description' => $desc, 'is_free' => $free, 'is_default' => $default, 'price_monthly' => $monthly,
                'price_yearly' => $yearly, 'currency' => 'BDT', 'sort_order' => $sort, 'is_active' => true, 'is_public' => true,
            ]);
            foreach ($features as $key => $value) {
                $plan->features()->updateOrCreate(['key' => $key], ['value' => $value]);
            }
        }
    }
}
