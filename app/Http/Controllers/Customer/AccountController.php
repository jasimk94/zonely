<?php

namespace App\Http\Controllers\Customer;

use App\Exceptions\ServiceException;
use App\Http\Controllers\Controller;
use App\Services\Audit\AuditLogger;
use App\Services\Notifications\Notifier;
use App\Services\Plans\EntitlementService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class AccountController extends Controller
{
    public function profile(Request $request): View
    {
        return view('customer.account.profile', ['user' => $request->user()]);
    }

    public function security(Request $request): View
    {
        return view('customer.account.security', ['user' => $request->user()]);
    }

    public function sessions(Request $request): View
    {
        $sessions = DB::table('sessions')->where('user_id', $request->user()->id)->orderByDesc('last_activity')->get()
            ->map(fn ($s) => (object) [
                'id' => hash('sha256', $s->id),
                'ip' => $s->ip_address,
                'agent' => $this->describeAgent((string) $s->user_agent),
                'last_active' => \Carbon\Carbon::createFromTimestamp($s->last_activity),
                'current' => $s->id === $request->session()->getId(),
            ]);

        return view('customer.account.sessions', ['sessions' => $sessions, 'tokens' => $request->user()->tokens()->latest()->get()]);
    }

    public function destroySession(Request $request, string $id, AuditLogger $audit): RedirectResponse
    {
        $row = DB::table('sessions')->where('user_id', $request->user()->id)->get()->first(fn ($s) => hash_equals(hash('sha256', $s->id), $id));
        if ($row && $row->id !== $request->session()->getId()) {
            DB::table('sessions')->where('id', $row->id)->delete();
            $audit->log('account.session_revoked', $request->user());
        }

        return back()->with('success', 'Session signed out.');
    }

    public function logoutOthers(Request $request, AuditLogger $audit, Notifier $notifier): RedirectResponse
    {
        $request->validate(['password' => 'required|current_password']);
        Auth::logoutOtherDevices($request->input('password'));
        DB::table('sessions')->where('user_id', $request->user()->id)->where('id', '!=', $request->session()->getId())->delete();
        $audit->log('account.logout_other_devices', $request->user());
        $notifier->send($request->user(), 'security_change', ['change' => 'other sessions signed out']);

        return back()->with('success', 'All other sessions have been signed out.');
    }

    public function tokens(Request $request, EntitlementService $entitlements): View
    {
        return view('customer.account.tokens', [
            'tokens' => $request->user()->tokens()->latest()->get(),
            'allowed' => $request->user()->isStaff() || $entitlements->allows($request->user(), 'api.access'),
        ]);
    }

    public function createToken(Request $request, EntitlementService $entitlements, AuditLogger $audit): RedirectResponse
    {
        if (! $request->user()->isStaff() && ! $entitlements->allows($request->user(), 'api.access')) {
            throw ServiceException::make('plan_not_permitted', 'Your plan does not include API access.', 'general', 403);
        }
        $data = $request->validate(['name' => 'required|string|max:100', 'expires_days' => 'nullable|integer|in:30,90,365']);
        $token = $request->user()->createToken($data['name'], ['*'], now()->addDays((int) ($data['expires_days'] ?? 90)));
        $audit->log('account.token_created', $request->user(), ['name' => $data['name']]);

        return back()->with('success', 'Token created. Copy it now; it will not be shown again.')->with('plain_token', $token->plainTextToken);
    }

    public function revokeToken(Request $request, string $id, AuditLogger $audit): RedirectResponse
    {
        $request->user()->tokens()->whereKey($id)->delete();
        $audit->log('account.token_revoked', $request->user(), ['token_id' => $id]);

        return back()->with('success', 'Token revoked.');
    }

    public function notifications(Request $request): View
    {
        return view('customer.account.notifications', ['notifications' => $request->user()->notifications()->latest()->paginate(25)]);
    }

    public function markRead(Request $request): RedirectResponse
    {
        $request->user()->unreadNotifications->markAsRead();

        return back();
    }

    /** Deletion workflow: request is recorded, resources are reviewed and removed by staff. */
    public function requestDeletion(Request $request, AuditLogger $audit): RedirectResponse
    {
        $request->validate(['password' => 'required|current_password', 'confirm' => 'accepted']);
        $user = $request->user();
        $user->forceFill(['deletion_requested_at' => now(), 'status' => 'pending_deletion'])->save();
        $audit->log('account.deletion_requested', $user);
        $user->tokens()->delete();
        Auth::guard('web')->logout();
        $request->session()->invalidate();

        return redirect()->route('home')->with('success', 'Your deletion request was received. We will confirm by email once your data is removed.');
    }

    private function describeAgent(string $ua): string
    {
        $browser = match (true) {
            str_contains($ua, 'Edg') => 'Edge', str_contains($ua, 'Chrome') => 'Chrome', str_contains($ua, 'Firefox') => 'Firefox',
            str_contains($ua, 'Safari') => 'Safari', default => 'Browser',
        };
        $os = match (true) {
            str_contains($ua, 'Android') => 'Android', str_contains($ua, 'iPhone') || str_contains($ua, 'iPad') => 'iOS',
            str_contains($ua, 'Windows') => 'Windows', str_contains($ua, 'Mac OS') => 'macOS', str_contains($ua, 'Linux') => 'Linux', default => 'Unknown OS',
        };

        return $browser.' on '.$os;
    }
}
