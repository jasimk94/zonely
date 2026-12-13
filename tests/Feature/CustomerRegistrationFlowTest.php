<?php

namespace Tests\Feature;

use App\Models\Subdomain;
use App\Services\Subdomains\SubdomainService;
use Tests\TestCase;

/** Search first, then register; a name registers even when the domain has no default target. */
class CustomerRegistrationFlowTest extends TestCase
{
    public function test_search_then_register_without_a_default_target(): void
    {
        $domain = $this->domain('alpha.example.com');
        $domain->update(['subdomain_default_target' => null]);
        $user = $this->customer('starter');

        $this->actingAs($user)->get(route('dashboard.domains.create'))->assertRedirect(route('dashboard.domains.search'))->assertSessionHas('info');
        $page = $this->actingAs($user)->get(route('dashboard.domains.search', ['q' => 'myshop']))->assertOk()->assertSee('myshop.alpha.example.com');
        $page->assertSee(route('dashboard.domains.create', ['domain' => $domain->public_id, 'label' => 'myshop']));
        $this->actingAs($user)->get(route('dashboard.domains.create', ['domain' => $domain->public_id, 'label' => 'myshop']))->assertOk();

        app(\App\Services\Wallet\WalletService::class)->credit($user, '5000.00', 'Test', 'topup');
        $this->actingAs($user)->post(route('dashboard.domains.store'), ['domain' => $domain->public_id, 'label' => 'myshop'])
            ->assertSessionHasNoErrors()->assertRedirect();

        $sub = Subdomain::where('fqdn', 'myshop.alpha.example.com')->firstOrFail();
        [$type, $target] = SubdomainService::defaultTarget($domain->fresh());
        $this->assertSame($type, $sub->record_type);
        $this->assertSame($target, $sub->target);
        $this->assertSame(['CNAME', 'alpha.example.com'], [$type, $target], 'localhost site: the parent domain is used');
    }

    public function test_platform_default_target_is_used(): void
    {
        config(['platform.subdomain.default_target' => '203.0.113.10']);
        $domain = $this->domain('alpha.example.com');
        $domain->subdomain_default_target = null;
        $this->assertSame(['A', '203.0.113.10'], SubdomainService::defaultTarget($domain));
    }
}
