<?php

namespace Tests\Feature;

use Tests\TestCase;

class SeparateProductsTest extends TestCase
{
    public function test_pricing_page_shows_domain_and_email_as_separate_products(): void
    {
        $alpha = $this->domain('alpha.example.com');
        $alpha->capabilities->update(['domain_price_yearly' => '450.00']);

        $html = $this->get('/pricing')->assertOk()->getContent();
        $this->assertStringContainsString('id="domain-pricing"', $html);
        $this->assertStringContainsString('id="email-pricing"', $html);
        $this->assertStringContainsString('.alpha.example.com', $html);
        $this->assertStringContainsString('BDT 450 / year', $html);
        $this->assertStringContainsString('Buy a domain', $html);
        $this->assertStringContainsString('Buy email', $html);
        $this->assertStringNotContainsString('Your plan does not include', $html);
    }

    public function test_customer_without_paid_plan_can_open_both_purchase_pages(): void
    {
        $user = $this->customer('free');
        $this->actingAs($user)->get('/dashboard/domains/search?q=shop')->assertOk()->assertSee('Register')->assertDontSee('Your plan does not include');
        $this->actingAs($user)->get('/dashboard/mail/create')->assertOk()->assertDontSee('Your plan does not include');
    }
}
