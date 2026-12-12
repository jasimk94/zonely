<?php

namespace App\Http\Controllers\Customer;

use App\Exceptions\ServiceException;
use App\Http\Controllers\Controller;
use App\Models\Domain;
use App\Models\Mailbox;
use App\Services\Domains\DomainEligibilityService;
use App\Services\Mail\MailboxService;
use App\Services\Plans\EntitlementService;
use App\Services\Wallet\WalletService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;

/** Customer "Mail" section: Create Mail, My Mail, Manage Mail (opens the webmail), account details. */
class MailAccountController extends Controller
{
    public function __construct(
        private MailboxService $service,
        private DomainEligibilityService $eligibility,
        private EntitlementService $entitlements,
        private WalletService $wallet,
    ) {}

    public function index(Request $request): View
    {
        $user = $request->user();

        return view('customer.mail.index', [
            'accounts' => Mailbox::visibleTo($user)->with('mailDomain.domain')
                ->when($request->query('q'), fn ($q, $s) => $q->where('address', 'ilike', '%'.addcslashes($s, '%_').'%'))
                ->latest()->paginate(20)->withQueryString(),
            'limit' => $this->entitlements->limit($user, 'mailbox.max'),
            'used' => $this->entitlements->usage($user, 'mailbox.max'),
        ]);
    }

    public function create(Request $request): View
    {
        $user = $request->user();
        $domains = $this->eligibility->mailDomains($user)->load('capabilities')
            ->each(fn (Domain $d) => $d->mail_products = array_values(array_diff($this->eligibility->availableMailProducts($user, $d), ['temp_mail'])))
            ->filter(fn (Domain $d) => ! empty($d->mail_products))->values();

        return view('customer.mail.create', ['domains' => $domains, 'selected' => $request->query('domain'), 'balance' => $this->wallet->balance($user)]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'domain' => 'required|string',
            'local_part' => 'required|string|max:64',
            'type' => 'required|in:mailbox,forwarding',
            'display_name' => 'nullable|string|max:120',
            'password' => ['nullable', 'required_if:type,mailbox', 'confirmed', Password::min(10)->letters()->numbers()],
            'forward_to' => 'nullable|required_if:type,forwarding|email|max:254',
            'years' => 'nullable|integer|min:1|max:5',
        ]);
        $domain = Domain::where('public_id', $data['domain'])->first()
            ?? throw ServiceException::make('domain_not_found', 'Choose an available domain.', 'domain');
        [$mailbox] = $this->service->create($request->user(), $domain, $data['local_part'], $data['type'], $data['forward_to'] ?? null, $data['password'] ?? null, (int) ($data['years'] ?? 1), $data['display_name'] ?? null);

        return redirect()->route('dashboard.mail.show', $mailbox)->with('success', "{$mailbox->address} is being created. It will be ready in a few seconds.");
    }

    public function show(Request $request, Mailbox $mailbox): View
    {
        $this->authorize('view', $mailbox);
        $mailbox->load('mailDomain.domain.capabilities');

        return view('customer.mail.show', [
            'mailbox' => $mailbox,
            'yearlyPrice' => MailboxService::yearlyPrice($mailbox->mailDomain->domain),
            'balance' => $this->wallet->balance($request->user()),
            'history' => \App\Models\AuditLog::where('target_type', 'Mailbox')->where('target_id', $mailbox->id)->latest('created_at')->limit(20)->get(),
        ]);
    }

    /** "Manage Mail": signed, short-lived link that opens the webmail already signed in. */
    public function open(Request $request, Mailbox $mailbox): RedirectResponse
    {
        $this->authorize('view', $mailbox);
        if (! $mailbox->canSignIn()) {
            return back()->withErrors(['general' => $mailbox->type === 'forwarding' ? 'Forwarding addresses have no inbox; mail is passed on to '.$mailbox->forward_to.'.' : 'This email account is not active.']);
        }

        return redirect()->to(URL::temporarySignedRoute('webmail.sso', now()->addMinutes(2), $mailbox));
    }

    public function password(Request $request, Mailbox $mailbox): RedirectResponse
    {
        $this->authorize('update', $mailbox);
        $data = $request->validate(['password' => ['required', 'confirmed', Password::min(10)->letters()->numbers()]]);
        $this->service->setPassword($request->user(), $mailbox, $data['password']);

        return back()->with('success', 'Password changed. Use it next time you log in to mail.');
    }

    public function renew(Request $request, Mailbox $mailbox): RedirectResponse
    {
        $this->authorize('update', $mailbox);
        $data = $request->validate(['years' => 'required|integer|min:1|max:5', 'idempotency_key' => 'nullable|string|max:64']);
        $m = $this->service->renew($request->user(), $mailbox, (int) $data['years'], $data['idempotency_key'] ?? null);

        return back()->with('success', "{$m->address} renewed until {$m->expires_at->toFormattedDateString()}.");
    }

    public function autoRenew(Request $request, Mailbox $mailbox): RedirectResponse
    {
        $this->authorize('update', $mailbox);
        $mailbox->update(['auto_renew' => $request->boolean('auto_renew')]);

        return back()->with('success', 'Auto-renew turned '.($mailbox->auto_renew ? 'on' : 'off').'.');
    }

    public function destroy(Request $request, Mailbox $mailbox): RedirectResponse
    {
        $this->authorize('delete', $mailbox);
        $request->validate(['confirm_address' => 'required|in:'.$mailbox->address], ['confirm_address.in' => 'Type the full email address to confirm.']);
        $this->service->delete($request->user(), $mailbox);

        return redirect()->route('dashboard.mail')->with('success', "{$mailbox->address} is being deleted.");
    }
}
