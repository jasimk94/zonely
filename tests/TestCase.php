<?php

namespace Tests;

use App\Models\Domain;
use App\Models\Order;
use App\Models\Plan;
use App\Models\User;
use App\Services\Dns\FakeDnsProvider;
use App\Services\Subscriptions\SubscriptionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Cache;

abstract class TestCase extends BaseTestCase
{
    use RefreshDatabase;

    /** Seeds roles, plans and the demo domains: alpha (subdomain only), beta (mail only), gamma (both), old (neither). */
    protected bool $seed = true;

    protected function setUp(): void
    {
        parent::setUp();
        FakeDnsProvider::$failNext = false;
        Cache::flush();
        $this->withoutVite();
        auth()->forgetGuards(); // the demo seeder signs the admin in while seeding
    }

    protected function admin(): User
    {
        return User::where('email', 'admin@example.com')->firstOrFail();
    }

    protected function customer(string $plan = 'free', array $attrs = []): User
    {
        $user = User::factory()->create($attrs + ['email_verified_at' => now()]);
        $user->forceFill(['role' => 'customer'])->save();
        $this->subscribe($user, $plan);

        return $user->refresh();
    }

    protected function subscribe(User $user, string $planSlug): void
    {
        $plan = Plan::where('slug', $planSlug)->firstOrFail();
        if ($plan->is_free) {
            app(SubscriptionService::class)->startDefault($user);

            return;
        }
        $order = Order::create([
            'reference' => 'TEST'.uniqid(), 'user_id' => $user->id, 'plan_id' => $plan->id, 'kind' => 'new', 'interval' => 'monthly',
            'subtotal' => 0, 'total' => 0, 'currency' => 'BDT', 'price_snapshot' => ['test' => true], 'status' => 'paid', 'paid_at' => now(),
        ]);
        app(SubscriptionService::class)->applyPaidOrder($order->setRelation('user', $user));
    }

    protected function domain(string $name): Domain
    {
        return Domain::where('name', $name)->with('capabilities')->firstOrFail();
    }
}
