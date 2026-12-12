<?php

namespace App\Http\Controllers\Webmail;

use App\Http\Controllers\Controller;
use App\Models\Mailbox;
use App\Services\Audit\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** "Login to Mail": a mailbox signs in with its own address and password (separate from the account login). */
class WebmailAuthController extends Controller
{
    public function __construct(private AuditLogger $audit) {}

    public function show(Request $request): View|RedirectResponse
    {
        if (Auth::guard('webmail')->check()) {
            return redirect()->route('webmail');
        }

        return view('webmail.login', ['email' => $request->query('email')]);
    }

    public function login(Request $request): RedirectResponse
    {
        $data = $request->validate(['email' => 'required|email|max:254', 'password' => 'required|string|max:200']);
        $key = 'webmail-login:'.Str::lower($data['email']).'|'.$request->ip();
        if (RateLimiter::tooManyAttempts($key, 5)) {
            throw ValidationException::withMessages(['email' => 'Too many attempts. Try again in '.RateLimiter::availableIn($key).' seconds.']);
        }
        $mailbox = Mailbox::where('address', Str::lower($data['email']))->where('type', 'mailbox')->first();
        $ok = $mailbox && $mailbox->password && Hash::check($data['password'], $mailbox->password);
        if (! $ok) {
            RateLimiter::hit($key, 300);
            throw ValidationException::withMessages(['email' => 'The email address or password is incorrect.']);
        }
        if (! $mailbox->canSignIn()) {
            throw ValidationException::withMessages(['email' => $mailbox->status === 'expired' ? 'This email account has expired. Renew it from your dashboard.' : 'This email account is not active.']);
        }
        RateLimiter::clear($key);

        return $this->start($request, $mailbox, 'password');
    }

    /** One-click "Manage Mail" from the dashboard: signed, short-lived link and the account owner must be signed in. */
    public function sso(Request $request, Mailbox $mailbox): RedirectResponse
    {
        abort_unless($request->user() && ($mailbox->user_id === $request->user()->id), 403);
        if (! $mailbox->canSignIn()) {
            return redirect()->route('dashboard.mail.show', $mailbox)->withErrors(['general' => 'This email account is not active yet.']);
        }

        return $this->start($request, $mailbox, 'dashboard');
    }

    public function logout(Request $request): RedirectResponse
    {
        Auth::guard('webmail')->logout();
        $request->session()->regenerateToken();

        return redirect()->route('webmail.login')->with('success', 'You have signed out of mail.');
    }

    private function start(Request $request, Mailbox $mailbox, string $via): RedirectResponse
    {
        Auth::guard('webmail')->login($mailbox);
        $request->session()->regenerate();
        $mailbox->forceFill(['last_login_at' => now()])->saveQuietly();
        $this->audit->log('mailbox.webmail_login', $mailbox, ['via' => $via, 'ip' => $request->ip()], $mailbox->user);

        return redirect()->route('webmail');
    }
}
