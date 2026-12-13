<?php

namespace Tests\Feature;

use App\Models\Mailbox;
use App\Models\MailMessage;
use App\Models\User;
use App\Services\Mail\MailboxService;
use App\Support\Mime\MimeParser;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class MailPipeAndParserTest extends TestCase
{
    private function multipart(): string
    {
        $pdf = base64_encode('%PDF-1.4 fake pdf bytes');

        return implode("\r\n", [
            'Return-Path: <rafi@sender.example>',
            'Envelope-to: hello@beta.example.com',
            'From: =?UTF-8?B?UmFmaSDgpq7gpr7gprk=?= <Rafi@Sender.example>',
            'To: "Hello Team" <hello@beta.example.com>, other@elsewhere.example',
            'Cc: sales@beta.example.com',
            'Reply-To: replies@sender.example',
            'Subject: =?UTF-8?Q?Caf=C3=A9_menu_and_a_very_long?=',
            ' =?UTF-8?Q?_folded_subject?=',
            'Message-ID: <abc123@sender.example>',
            'In-Reply-To: <prev@beta.example.com>',
            'MIME-Version: 1.0',
            'Content-Type: multipart/mixed; boundary="OUTER"',
            '',
            'preamble',
            '--OUTER',
            'Content-Type: multipart/alternative; boundary=INNER',
            '',
            '--INNER',
            'Content-Type: text/plain; charset=ISO-8859-1',
            'Content-Transfer-Encoding: quoted-printable',
            '',
            'Bonjour, voil=E0 le menu.=',
            ' Merci',
            '--INNER',
            'Content-Type: text/html; charset=UTF-8',
            'Content-Transfer-Encoding: base64',
            '',
            base64_encode('<p>Bonjour, <b>voilà</b> le menu.</p><script>alert(1)</script>'),
            '--INNER--',
            '--OUTER',
            'Content-Type: application/pdf; name="menu.pdf"',
            'Content-Disposition: attachment; filename*=UTF-8\'\'men%C3%BC%20du%20jour.pdf',
            'Content-Transfer-Encoding: base64',
            '',
            chunk_split($pdf, 20, "\r\n"),
            '--OUTER--',
            '',
        ]);
    }

    public function test_parser_handles_encodings_nesting_and_attachments(): void
    {
        $m = (new MimeParser)->parse($this->multipart());
        $this->assertSame('rafi@sender.example', $m['from_address']);
        $this->assertSame('Rafi মাহ', $m['from_name']);
        $this->assertSame('Café menu and a very long folded subject', $m['subject']);
        $this->assertSame(['hello@beta.example.com', 'other@elsewhere.example'], $m['to']);
        $this->assertSame(['sales@beta.example.com'], $m['cc']);
        $this->assertSame('replies@sender.example', $m['reply_to']);
        $this->assertStringContainsString('voilà le menu. Merci', $m['text']);
        $this->assertStringContainsString('<b>voilà</b>', $m['html']);
        $this->assertCount(1, $m['attachments']);
        $this->assertSame('menü du jour.pdf', $m['attachments'][0]['filename']);
        $this->assertSame('%PDF-1.4 fake pdf bytes', $m['attachments'][0]['content']);
    }

    public function test_parser_survives_garbage_and_plain_messages(): void
    {
        $p = new MimeParser;
        $m = $p->parse("Subject: hi\nFrom: a@b.example\n\nplain body");
        $this->assertSame('plain body', $m['text']);
        $this->assertSame([], $p->parse('')['attachments']);
        $deep = 'Content-Type: multipart/mixed; boundary=X'."\n\n".str_repeat("--X\nContent-Type: multipart/mixed; boundary=X\n\n", 50);
        $this->assertIsArray($p->parse($deep)); // depth/part limits, no exception
    }

    public function test_pipe_command_delivers_to_local_accounts_only(): void
    {
        Storage::fake('local');
        $user = $this->customer('starter');
        $svc = app(MailboxService::class);
        $svc->create($user, $this->domain('beta.example.com'), 'hello', 'mailbox', null, 'Secret12345');
        $svc->create($user, $this->domain('beta.example.com'), 'sales', 'mailbox', null, 'Secret12345');
        $file = $this->tmp($this->multipart());

        $this->artisan('mail:pipe', ['--file' => $file])->assertExitCode(0)->doesntExpectOutputToContain('Error');
        $hello = Mailbox::where('address', 'hello@beta.example.com')->firstOrFail();
        $sales = Mailbox::where('address', 'sales@beta.example.com')->firstOrFail();
        $m = MailMessage::where('mailbox_id', $hello->id)->firstOrFail();
        $this->assertSame('inbox', $m->folder);
        $this->assertSame('Café menu and a very long folded subject', $m->subject);
        $this->assertSame('rafi@sender.example', $m->from_address);
        $this->assertSame('replies@sender.example', $m->reply_to);
        $this->assertTrue($m->has_attachments);
        $this->assertSame('menü du jour.pdf', $m->attachments()->first()->filename);
        $this->assertSame(1, MailMessage::where('mailbox_id', $sales->id)->count(), 'Cc recipient on this platform also receives it');

        // Same message again (mail server retry) is not duplicated.
        $this->artisan('mail:pipe', ['--file' => $file])->assertExitCode(0);
        $this->assertSame(1, MailMessage::where('mailbox_id', $hello->id)->count());

        // Body is sanitised when shown.
        $this->actingAs($hello, 'webmail')->get('/webmail/message/'.$m->public_id.'/body')->assertOk()->assertDontSee('<script>', false);
    }

    public function test_pipe_spam_header_goes_to_spam_and_unknown_recipient_is_ignored(): void
    {
        $user = $this->customer('starter');
        app(MailboxService::class)->create($user, $this->domain('beta.example.com'), 'hello', 'mailbox', null, 'Secret12345');
        $raw = "From: x@spam.example\nTo: hello@beta.example.com\nX-Spam-Status: Yes, score=9.1\nSubject: win\nMessage-ID: <s1@spam.example>\n\nclick";
        $this->artisan('mail:pipe', ['--file' => $this->tmp($raw)])->assertExitCode(0);
        $this->assertSame('spam', MailMessage::firstOrFail()->folder);

        $this->artisan('mail:pipe', ['--file' => $this->tmp("From: a@b.example\nTo: nobody@beta.example.com\n\nhi")])->assertExitCode(0);
        $this->assertSame(1, MailMessage::count());
    }

    public function test_create_admin_command(): void
    {
        $this->artisan('app:create-admin', ['email' => 'owner@zonely.example', '--password' => 'short'])->assertExitCode(1);
        $this->artisan('app:create-admin', ['email' => 'owner@zonely.example', '--password' => 'a-long-secure-pass-1', '--name' => 'Owner'])->assertExitCode(0);
        $u = User::where('email', 'owner@zonely.example')->firstOrFail();
        $this->assertSame('super_admin', $u->role);
        $this->actingAs($u)->get('/admin')->assertOk();
    }

    private function tmp(string $content): string
    {
        $f = tempnam(sys_get_temp_dir(), 'eml');
        file_put_contents($f, $content);

        return $f;
    }

    public function test_signed_raw_webhook_delivers_and_rejects_bad_signature(): void
    {
        $user = $this->customer('starter');
        app(MailboxService::class)->create($user, $this->domain('beta.example.com'), 'hello', 'mailbox', null, 'Secret12345');
        $profile = \App\Models\MailProviderProfile::where('driver', 'local_mail')->firstOrFail();
        $raw = "From: Ana <ana@sender.example>\r\nTo: hello@beta.example.com\r\nSubject: Via worker\r\nMessage-ID: <w1@sender.example>\r\n\r\nHi there";
        $send = function (string $body, ?string $secret = null, string $rcpt = 'hello@beta.example.com') use ($profile) {
            $ts = (string) time();
            $sig = hash_hmac('sha256', $ts.'.'.$body, $secret ?? $profile->credentials['inbound_secret']);

            return $this->call('POST', '/api/v1/inbound/raw/'.$profile->public_id, [], [], [], [
                'CONTENT_TYPE' => 'message/rfc822', 'HTTP_ACCEPT' => 'application/json',
                'HTTP_X_ZONELY_TIMESTAMP' => $ts, 'HTTP_X_ZONELY_SIGNATURE' => $sig, 'HTTP_X_ZONELY_RECIPIENT' => $rcpt,
            ], $body);
        };
        $send($raw, 'wrong-secret')->assertStatus(401);
        $this->assertSame(0, MailMessage::count());
        $send($raw)->assertStatus(202);
        $this->assertSame('Via worker', MailMessage::firstOrFail()->subject);
        $send(str_replace('w1@', 'w2@', $raw), null, 'nobody@beta.example.com')->assertStatus(202); // unknown address: same answer
        $this->assertSame(1, MailMessage::count());
    }
}
