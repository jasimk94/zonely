<?php

namespace Tests\Feature;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class BrandingTest extends TestCase
{
    public function test_admin_sets_site_branding_used_on_public_pages(): void
    {
        Storage::fake('public');
        $this->actingAs($this->admin())->post('/admin/branding', [
            'name' => 'MyHost BD', 'primary' => '#112233', 'accent' => '#445566', 'support_email' => 'help@myhost.test',
            'logo' => UploadedFile::fake()->image('logo.png', 200, 60),
        ])->assertRedirect()->assertSessionHas('success');

        $this->get('/')->assertOk()->assertSee('MyHost BD')->assertSee('#112233');
        $this->actingAs($this->admin())->post('/admin/branding', ['name' => '<script>', 'primary' => 'red', 'accent' => '#445566'])
            ->assertSessionHasErrors(['name', 'primary']);
    }

    public function test_reseller_options_are_gone(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin)->get('/admin/tenants')->assertNotFound();
        $html = $this->actingAs($admin)->get('/admin')->assertOk()->getContent();
        $this->assertStringNotContainsStringIgnoringCase('reseller', $html);
        $this->assertStringNotContainsStringIgnoringCase('tenant', strip_tags($html));
        $this->assertStringNotContainsStringIgnoringCase('reseller', $this->actingAs($admin)->get('/admin/customers')->getContent());
        $this->assertStringNotContainsStringIgnoringCase('white-label', $this->get('/pricing')->getContent());
    }
}
