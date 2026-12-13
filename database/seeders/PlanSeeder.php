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
                'temp_mail.max' => 2, 'temp_mail.lifetime_hours' => 1,
                'mail_domain.custom_max' => 0, 'api.access' => false, 'support.level' => 'community',
            ]],
            ['starter', 'Starter', 'For individuals and small projects.', false, false, 199, 1990, 1, [
                'temp_mail.max' => 10, 'temp_mail.lifetime_hours' => 24,
                'mail_domain.custom_max' => 1, 'api.access' => true, 'support.level' => 'email',
            ]],
            ['business', 'Business', 'Higher quotas, API access and priority support.', false, false, 799, 7990, 2, [
                'temp_mail.max' => 50, 'temp_mail.lifetime_hours' => 168,
                'mail_domain.custom_max' => 10, 'api.access' => true, 'support.level' => 'priority',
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
