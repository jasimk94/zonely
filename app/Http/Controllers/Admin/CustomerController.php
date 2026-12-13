<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Mailbox;
use App\Models\Plan;
use App\Models\Subdomain;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Mail\MailboxService;
use App\Services\Notifications\Notifier;
use App\Services\Subdomains\SubdomainService;
use App\Services\Subscriptions\SubscriptionService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class CustomerController extends Controller
{
    public function __construct(private AuditLogger $audit) {}

    public function index(Request $request): View
    {
        $users = User::query()->with('tenant')
            ->when($request->query('q'), fn ($q, $s) => $q->where(fn ($w) => $w->where('email', 'ilike', '%'.addcslashes($s, '%_').'%')->orWhere('name', 'ilike', '%'.addcslashes($s, '%_').'%')))
            ->when($request->query('role'), fn ($q, $r) => $q->where('role', $r))
            ->when($request->query('status'), fn ($q, $s) => $q->where('status', $s))
            ->latest()->paginate(25)->withQueryString();

        return view('admin.customers.index', ['users' => $users, 'tenants' => Tenant::orderBy('name')->get()]);
    }

    public function show(User $user): View
    {
        return view('admin.customers.show', [
            'user' => $user->load('tenant'),
            'subscriptions' => $user->subscriptions()->with('plan')->latest('id')->get(),
            'subdomains' => Subdomain::where('user_id', $user->id)->with('domain')->latest()->get(),
            'mailboxes' => Mailbox::where('user_id', $user->id)->latest()->get(),
            'invoices' => $user->invoices()->latest('issued_at')->limit(10)->get(),
            'walletTransactions' => $user->walletTransactions()->latest('id')->limit(10)->get(),
            'plans' => Plan::where('is_active', true)->orderBy('sort_order')->get(),
            'tenants' => Tenant::orderBy('name')->get(),
            'roles' => $this->assignableRoles($user),
        ]);
    }

    public function adjustWallet(Request $request, User $user, \App\Services\Wallet\WalletService $wallet): RedirectResponse
    {
        $data = $request->validate([
            'direction' => 'required|in:credit,debit',
            'amount' => 'required|numeric|min:0.01|max:1000000',
            'reason' => 'required|string|min:3|max:255',
        ]);
        $amount = number_format((float) $data['amount'], 2, '.', '');
        $wallet->adjust($user, $data['direction'] === 'debit' ? '-'.$amount : $amount, $data['reason'], $request->user());

        return back()->with('success', 'Balance '.($data['direction'] === 'debit' ? 'reduced' : 'increased').' by BDT '.$amount.'. New balance: BDT '.$wallet->balance($user->refresh()).'.');
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => 'required|string|max:255', 'email' => 'required|email|unique:users,email',
            'role' => ['required', Rule::in($this->assignableRoles())], 'tenant_id' => 'nullable|exists:tenants,id',
        ]);
        $user = new User(['name' => $data['name'], 'email' => $data['email'], 'password' => Str::password(32), 'tenant_id' => $data['tenant_id'] ?? null]);
        $user->role = $data['role'];
        $user->email_verified_at = now();
        $user->save();
        app(SubscriptionService::class)->startDefault($user);
        \Illuminate\Support\Facades\Password::sendResetLink(['email' => $user->email]);
        $this->audit->log('user.created_by_admin', $user, ['role' => $data['role']]);

        return redirect()->route('admin.customers.show', $user)->with('success', 'Account created; a password setup link was emailed.');
    }

    public function update(Request $request, User $user): RedirectResponse
    {
        $data = $request->validate([
            'name' => 'required|string|max:255',
            'role' => ['required', Rule::in($this->assignableRoles($user))],
            'tenant_id' => 'nullable|exists:tenants,id',
        ]);
        $before = $user->only(['name', 'role', 'tenant_id']);
        $user->fill(['name' => $data['name'], 'tenant_id' => $data['tenant_id'] ?? null]);
        $user->role = $data['role'];
        $user->save();
        \Illuminate\Support\Facades\Cache::forget('role_permissions:'.$user->role);
        $this->audit->log('user.updated_by_admin', $user, ['before' => $before, 'after' => $user->only(['name', 'role', 'tenant_id'])]);

        return back()->with('success', 'Account updated.');
    }

    public function suspend(Request $request, User $user, Notifier $notifier): RedirectResponse
    {
        abort_if($user->id === $request->user()->id || $user->isSuperAdmin(), 403);
        $data = $request->validate(['reason' => 'required|string|max:255']);
        $user->forceFill(['status' => 'suspended', 'suspended_at' => now(), 'suspension_reason' => $data['reason']])->save();
        $user->tokens()->delete();
        \Illuminate\Support\Facades\DB::table('sessions')->where('user_id', $user->id)->delete();
        $notifier->send($user, 'service_suspended', ['target' => 'your account', 'reason' => $data['reason']]);
        $this->audit->log('user.suspended', $user, ['reason' => $data['reason']]);

        return back()->with('success', 'Account suspended. Resources are retained.');
    }

    public function reactivate(User $user): RedirectResponse
    {
        $user->forceFill(['status' => 'active', 'suspended_at' => null, 'suspension_reason' => null, 'deletion_requested_at' => null])->save();
        $this->audit->log('user.reactivated', $user);

        return back()->with('success', 'Account reactivated.');
    }

    public function assignPlan(Request $request, User $user, SubscriptionService $subscriptions): RedirectResponse
    {
        $data = $request->validate(['plan_id' => 'required|exists:plans,id', 'interval' => 'required|in:free,monthly,yearly']);
        $plan = Plan::findOrFail($data['plan_id']);
        $order = \App\Models\Order::create([
            'reference' => 'ADM'.now()->format('ymd').Str::upper(Str::random(8)), 'user_id' => $user->id, 'tenant_id' => $user->tenant_id,
            'plan_id' => $plan->id, 'kind' => 'new', 'interval' => $plan->is_free ? 'free' : $data['interval'], 'subtotal' => 0, 'total' => 0,
            'currency' => $plan->currency, 'price_snapshot' => ['manual' => true, 'by' => $request->user()->id], 'status' => 'paid', 'paid_at' => now(),
        ]);
        $subscriptions->applyPaidOrder($order->setRelation('user', $user));
        $this->audit->log('subscription.assigned_by_admin', $user, ['plan' => $plan->slug, 'interval' => $data['interval']]);

        return back()->with('success', "Assigned {$plan->name}.");
    }

    public function subdomainAction(Request $request, Subdomain $subdomain, string $action, SubdomainService $service): RedirectResponse
    {
        match ($action) {
            'suspend' => $service->suspend($request->user(), $subdomain, 'Suspended by administrator: '.$request->input('reason', 'policy')),
            'resume' => $service->resume($request->user(), $subdomain),
            'delete' => $service->delete($request->user(), $subdomain),
        };

        return back()->with('success', "Subdomain {$action} requested.");
    }

    public function mailboxAction(Request $request, Mailbox $mailbox, string $action, MailboxService $service): RedirectResponse
    {
        match ($action) {
            'suspend' => $service->suspend($request->user(), $mailbox, 'Suspended by administrator: '.$request->input('reason', 'policy')),
            'resume' => $service->resume($request->user(), $mailbox),
            'delete' => $service->delete($request->user(), $mailbox),
        };

        return back()->with('success', "Mailbox {$action} requested.");
    }

    private function assignableRoles(?User $target = null): array
    {
        $actor = auth()->user();
        $roles = [User::ROLE_CUSTOMER, User::ROLE_RESELLER, User::ROLE_STAFF];
        if ($actor->isSuperAdmin()) {
            $roles[] = User::ROLE_ADMIN;
            $roles[] = User::ROLE_SUPER_ADMIN;
        }
        if ($target && $target->isSuperAdmin() && ! $actor->isSuperAdmin()) {
            return [User::ROLE_SUPER_ADMIN];
        }

        return $roles;
    }
}
