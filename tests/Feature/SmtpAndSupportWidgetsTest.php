<?php

namespace Tests\Feature;

use App\Models\ChatConversation;
use App\Models\Setting;
use App\Services\Mail\SmtpSettings;
use App\Services\Support\SupportWidgets;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class SmtpAndSupportWidgetsTest extends TestCase
{
    private array $smtp = ['enabled' => '1', 'host' => 'smtp.mailer.example', 'port' => 587, 'encryption' => 'tls', 'username' => 'user', 'password' => 'p@ss-word-1', 'from_address' => 'no-reply@zonely.example', 'from_name' => 'Zonely', 'timeout' => 20];

    public function test_admin_saves_smtp_with_encrypted_password(): void
    {
        $this->actingAs($this->admin())->get('/admin/smtp')->assertOk()->assertSee('SMTP server');
        $this->actingAs($this->admin())->put('/admin/smtp', $this->smtp)->assertRedirect()->assertSessionHasNoErrors();

        $raw = Setting::get('smtp');
        $this->assertNotSame('p@ss-word-1', $raw['password']);
        $this->assertSame('p@ss-word-1', Crypt::decryptString($raw['password']));
        $this->assertTrue(SmtpSettings::isConfigured());
        $this->assertSame('p@ss-word-1', SmtpSettings::mailerConfig()['password']);
        // The password is never echoed back to the page.
        $this->actingAs($this->admin())->get('/admin/smtp')->assertDontSee('p@ss-word-1');

        // Saving again without a password keeps the stored one.
        $this->actingAs($this->admin())->put('/admin/smtp', ['password' => ''] + $this->smtp)->assertRedirect();
        $this->assertSame('p@ss-word-1', SmtpSettings::mailerConfig()['password']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'settings.smtp_updated']);
    }

    public function test_smtp_validation_and_test_send(): void
    {
        $this->actingAs($this->admin())->put('/admin/smtp', ['host' => 'https://bad/host'] + $this->smtp)->assertSessionHasErrors('host');
        $this->actingAs($this->admin())->post('/admin/smtp/test', ['to' => 'ops@example.net'])->assertSessionHasErrors('to'); // not configured yet

        $this->actingAs($this->admin())->put('/admin/smtp', $this->smtp);
        Mail::fake();
        $this->actingAs($this->admin())->post('/admin/smtp/test', ['to' => 'ops@example.net'])->assertSessionHasNoErrors()->assertSessionHas('success');
        $this->assertNull(SmtpSettings::get()['last_error']);
        $this->assertNotNull(SmtpSettings::get()['tested_at']);
    }

    public function test_customers_cannot_open_smtp_or_chat_admin(): void
    {
        $user = $this->customer('starter');
        $this->actingAs($user)->get('/admin/smtp')->assertForbidden();
        $this->actingAs($user)->put('/admin/smtp', $this->smtp)->assertForbidden();
        $this->actingAs($user)->get('/admin/live-chat')->assertForbidden();
        $this->actingAs($user)->put('/admin/live-chat/settings', ['position' => 'right', 'chat_enabled' => '1'])->assertForbidden();
    }

    public function test_widgets_are_off_by_default_and_admin_controls_them(): void
    {
        $this->get('/')->assertOk()->assertDontSee('wa.me/')->assertDontSee('Open live chat');
        $this->postJson('/chat', ['body' => 'hi'])->assertStatus(403);

        $this->actingAs($this->admin())->put('/admin/live-chat/settings', ['whatsapp_enabled' => '1', 'whatsapp_number' => 'abc', 'position' => 'right'])->assertSessionHasErrors('whatsapp_number');
        $this->actingAs($this->admin())->put('/admin/live-chat/settings', [
            'whatsapp_enabled' => '1', 'whatsapp_number' => '+880 1712-345678', 'whatsapp_message' => 'Hi there', 'chat_enabled' => '1', 'chat_guests' => '1',
            'show_public' => '1', 'show_dashboard' => '1', 'position' => 'right', 'chat_greeting' => 'Welcome!',
        ])->assertSessionHasNoErrors();
        $this->assertSame('https://wa.me/8801712345678?text=Hi%20there', SupportWidgets::whatsappUrl());

        auth()->logout();
        $this->get('/')->assertSee('wa.me/8801712345678', false)->assertSee('Open live chat');
        $this->actingAs($this->customer('starter'))->get('/dashboard')->assertSee('wa.me/8801712345678', false);

        // Turning the WhatsApp button off hides it, chat stays.
        $this->actingAs($this->admin())->put('/admin/live-chat/settings', ['whatsapp_enabled' => '0', 'whatsapp_number' => '', 'chat_enabled' => '1', 'show_public' => '1', 'position' => 'left']);
        auth()->logout();
        $this->get('/')->assertDontSee('wa.me/')->assertSee('Open live chat');
    }

    public function test_guest_and_agent_conversation(): void
    {
        SupportWidgets::save(['chat_enabled' => true, 'chat_guests' => true, 'show_public' => true, 'chat_greeting' => 'Welcome!']);

        $res = $this->postJson('/chat', ['body' => 'I need help with DNS', 'name' => 'Rafi'])->assertCreated();
        $cookie = collect($res->headers->getCookies())->first(fn ($c) => $c->getName() === 'zonely_chat');
        $this->assertNotNull($cookie);
        $this->assertTrue($cookie->isHttpOnly());
        $conv = ChatConversation::firstOrFail();
        $this->assertSame('Rafi', $conv->name);
        $this->assertNull($conv->user_id);
        $this->assertSame(['system', 'visitor'], $conv->messages()->orderBy('id')->pluck('sender')->all());

        // Another guest (no cookie) cannot see that conversation.
        $this->getJson('/chat')->assertOk()->assertJsonPath('conversation', null)->assertJsonCount(0, 'messages');

        // Agent replies from the console.
        $admin = $this->admin();
        $this->actingAs($admin)->get('/admin/live-chat')->assertOk()->assertSee('Rafi');
        $this->actingAs($admin)->get('/admin/live-chat?c='.$conv->public_id)->assertOk()->assertSee('Close chat');
        $this->actingAs($admin)->postJson('/admin/live-chat/'.$conv->public_id.'/reply', ['body' => '<b>Sure</b>'])->assertCreated();
        $this->assertSame($admin->id, $conv->refresh()->assigned_to);
        $this->actingAs($admin)->getJson('/admin/live-chat/'.$conv->public_id.'/messages')->assertOk()->assertJsonCount(3, 'messages');

        $this->actingAs($admin)->post('/admin/live-chat/'.$conv->public_id.'/close')->assertRedirect();
        $this->assertSame('closed', $conv->refresh()->status);
        $this->assertDatabaseHas('chat_conversations', ['id' => $conv->id]); // kept, not deleted
    }

    public function test_signed_in_customer_chat_and_limits(): void
    {
        SupportWidgets::save(['chat_enabled' => true, 'chat_guests' => false, 'show_dashboard' => true]);
        $this->postJson('/chat', ['body' => 'guest here'])->assertStatus(403);

        $user = $this->customer('starter');
        $this->actingAs($user)->postJson('/chat', ['body' => 'Hello'])->assertCreated();
        $this->actingAs($user)->postJson('/chat', ['body' => 'Again'])->assertCreated();
        $this->assertSame(1, ChatConversation::where('user_id', $user->id)->count());
        $this->actingAs($user)->getJson('/chat')->assertOk()->assertJsonCount(2, 'messages')->assertJsonPath('messages.0.body', 'Hello');
        $this->actingAs($user)->postJson('/chat', ['body' => str_repeat('x', 2001)])->assertStatus(422);
        $this->actingAs($user)->postJson('/chat', ['body' => '   '])->assertStatus(422);
    }
}
