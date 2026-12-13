<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Audit\AuditLogger;
use App\Services\Mail\SmtpSettings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Throwable;

/** Admin → System → SMTP server: the outgoing mail server used by the website and webmail. */
class SmtpController extends Controller
{
    public function __construct(private AuditLogger $audit) {}

    public function index(): View
    {
        return view('admin.smtp.index', ['smtp' => SmtpSettings::get(), 'envMailer' => config('mail.default')]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'enabled' => 'nullable|boolean',
            'host' => 'required_if:enabled,1|nullable|string|max:253|regex:/^[A-Za-z0-9.-]+$/',
            'port' => 'required|integer|min:1|max:65535',
            'encryption' => 'required|in:tls,ssl,none',
            'username' => 'nullable|string|max:255',
            'password' => 'nullable|string|max:255',
            'clear_password' => 'nullable|boolean',
            'from_address' => 'required_if:enabled,1|nullable|email|max:254',
            'from_name' => 'nullable|string|max:120',
            'timeout' => 'nullable|integer|min:5|max:120',
        ], ['host.regex' => 'Enter a host name such as smtp.example.com (no scheme or path).']);

        SmtpSettings::save($data, $data['password'] ?? null);
        $this->audit->log('settings.smtp_updated', null, [
            'enabled' => (bool) ($data['enabled'] ?? false), 'host' => $data['host'] ?? null, 'port' => $data['port'],
            'encryption' => $data['encryption'], 'password_changed' => ! empty($data['password']) || ! empty($data['clear_password']),
        ]);

        return back()->with('success', 'SMTP settings saved.'.(SmtpSettings::isConfigured() ? ' Use "Send test email" to confirm the server accepts mail.' : ''));
    }

    public function test(Request $request): RedirectResponse
    {
        $data = $request->validate(['to' => 'required|email|max:254']);
        if (! SmtpSettings::isConfigured()) {
            return back()->withErrors(['to' => 'Turn on the SMTP server and save a host and From address first.']);
        }
        $s = SmtpSettings::get();
        try {
            Mail::mailer(SmtpSettings::mailerName())->raw(
                "This is a test message from ".config('app.name')." sent through {$s['host']}:{$s['port']}.\n\nIf you can read this, outgoing email works.",
                fn ($m) => $m->to($data['to'])->from($s['from_address'], $s['from_name'] ?: config('app.name'))->subject('SMTP test from '.config('app.name'))
            );
            SmtpSettings::markTested(null);
            $this->audit->log('settings.smtp_tested', null, ['ok' => true]);

            return back()->with('success', 'Test email sent to '.$data['to'].'. Check that inbox (and its spam folder).');
        } catch (Throwable $e) {
            $msg = Str::limit(preg_replace('/\s+/', ' ', $e->getMessage()), 300);
            SmtpSettings::markTested($msg);
            $this->audit->log('settings.smtp_tested', null, ['ok' => false]);

            return back()->withErrors(['to' => 'The SMTP server did not accept the message: '.$msg]);
        }
    }
}
