<?php

namespace App\Http\Controllers\Customer;

use App\Exceptions\ServiceException;
use App\Http\Controllers\Controller;
use App\Models\Domain;
use App\Models\Mailbox;
use App\Services\Domains\DomainEligibilityService;
use App\Services\Mail\MailboxService;
use App\Services\Mail\MailDomainService;
use App\Services\MailProviders\MailProviderManager;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class MailboxController extends Controller
{
    public function __construct(private MailboxService $service, private DomainEligibilityService $eligibility) {}

    public function index(Request $request): View
    {
        return view('customer.mail.mailboxes.index', [
            'mailboxes' => Mailbox::visibleTo($request->user())->with('mailDomain.domain')
                ->when($request->query('q'), fn ($q, $s) => $q->where('address', 'ilike', '%'.addcslashes($s, '%_').'%'))
                ->latest()->paginate(20)->withQueryString(),
        ]);
    }

    public function create(Request $request): View
    {
        $user = $request->user();
        $domains = $this->eligibility->mailDomains($user)
            ->each(fn (Domain $d) => $d->mail_products = array_values(array_diff($this->eligibility->availableMailProducts($user, $d), ['temp_mail'])))
            ->filter(fn (Domain $d) => $d->mail_products !== [])->values();

        return view('customer.mail.mailboxes.create', ['domains' => $domains, 'selected' => $request->query('domain')]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'domain' => 'required|string',
            'local_part' => 'required|string|max:64',
            'type' => 'required|in:mailbox,forwarding',
            'forward_to' => 'nullable|required_if:type,forwarding|email|max:254',
        ]);
        $domain = Domain::where('public_id', $data['domain'])->first()
            ?? throw ServiceException::make('domain_not_found', 'Choose an available mail domain.', 'domain');
        [$mailbox, $password] = $this->service->create($request->user(), $domain, $data['local_part'], $data['type'], $data['forward_to'] ?? null);

        return redirect()->route('dashboard.mail.mailboxes.show', $mailbox)
            ->with('success', "{$mailbox->address} is being created.")
            ->with('one_time_password', $password);
    }

    public function show(Request $request, Mailbox $mailbox, MailProviderManager $providers, MailDomainService $mailDomains): View
    {
        $this->authorize('view', $mailbox);
        $mailbox->load('mailDomain.provider', 'mailDomain.domain');

        return view('customer.mail.mailboxes.show', [
            'mailbox' => $mailbox,
            'connection' => $mailbox->type === 'mailbox' ? $providers->for($mailbox->mailDomain->provider)->connectionDetails($mailbox) : [],
            'mailDomain' => $mailbox->mailDomain,
        ]);
    }

    public function resetPassword(Request $request, Mailbox $mailbox): RedirectResponse
    {
        $this->authorize('update', $mailbox);
        $password = $this->service->resetPassword($request->user(), $mailbox);

        return back()->with('success', 'A new password has been set.')->with('one_time_password', $password);
    }

    public function suspend(Request $request, Mailbox $mailbox): RedirectResponse
    {
        $this->authorize('update', $mailbox);
        $this->service->suspend($request->user(), $mailbox, 'Suspended by owner');

        return back()->with('success', 'Mailbox suspended.');
    }

    public function resume(Request $request, Mailbox $mailbox): RedirectResponse
    {
        $this->authorize('update', $mailbox);
        if ($mailbox->status === 'suspended' && ! str_starts_with((string) $mailbox->last_error, 'Suspended by owner') && ! $request->user()->isStaff()) {
            throw ServiceException::make('admin_suspended', 'This mailbox was suspended by an administrator. Contact support.', 'general', 403);
        }
        $this->service->resume($request->user(), $mailbox);

        return back()->with('success', 'Mailbox resumed.');
    }

    public function sync(Request $request, Mailbox $mailbox): RedirectResponse
    {
        $this->authorize('view', $mailbox);
        $this->service->syncUsage($mailbox);

        return back()->with('success', 'Storage usage refresh queued.');
    }

    public function destroy(Request $request, Mailbox $mailbox): RedirectResponse
    {
        $this->authorize('delete', $mailbox);
        $this->service->delete($request->user(), $mailbox);

        return redirect()->route('dashboard.mail.mailboxes')->with('success', "{$mailbox->address} is being deleted.");
    }
}
