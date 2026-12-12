<?php

namespace App\Http\Controllers\Customer;

use App\Http\Controllers\Controller;
use App\Models\Domain;
use App\Models\Mailbox;
use App\Models\TempInbox;
use App\Services\Domains\DomainEligibilityService;
use App\Services\Mail\MailDomainService;
use App\Services\Plans\EntitlementService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Mail product section — separate from Subdomain (spec §6). */
class MailController extends Controller
{
    public function __construct(private DomainEligibilityService $eligibility, private EntitlementService $entitlements) {}

    public function index(Request $request): View
    {
        $user = $request->user();

        return view('customer.mail.index', [
            'tempCount' => TempInbox::where('user_id', $user->id)->where('status', 'active')->where('expires_at', '>', now())->count(),
            'mailboxCount' => Mailbox::where('user_id', $user->id)->whereIn('status', Mailbox::COUNTED_STATUSES)->count(),
            'tempLimit' => $this->entitlements->limit($user, 'temp_mail.max'),
            'mailboxLimit' => $this->entitlements->limit($user, 'mailbox.max'),
            'storage' => $this->entitlements->feature($user, 'mailbox.storage_mb'),
            'lifetime' => $this->entitlements->feature($user, 'temp_mail.lifetime_hours'),
            'domains' => $this->eligibility->mailDomains($user),
            'recentInboxes' => TempInbox::where('user_id', $user->id)->withCount('messages')->latest()->limit(5)->get(),
            'recentMailboxes' => Mailbox::where('user_id', $user->id)->latest()->limit(5)->get(),
        ]);
    }

    public function domains(Request $request): View
    {
        $user = $request->user();
        $domains = $this->eligibility->mailDomains($user)->each(fn (Domain $d) => $d->mail_products = $this->eligibility->availableMailProducts($user, $d));

        return view('customer.mail.domains', ['domains' => $domains]);
    }

    /** MX/SPF/DKIM/DMARC status for mail domains the customer uses or owns. */
    public function dns(Request $request, MailDomainService $mailDomains): View
    {
        $user = $request->user();
        $owned = Domain::where('owner_user_id', $user->id)->whereHas('mailDomain')->with('mailDomain.provider')->get();
        $used = Domain::whereHas('mailDomain.mailboxes', fn ($q) => $q->where('user_id', $user->id))->with('mailDomain.provider')->get();
        $domains = $owned->merge($used)->unique('id');

        return view('customer.mail.dns', [
            'domains' => $domains->map(fn (Domain $d) => [
                'domain' => $d,
                'owned' => $d->owner_user_id === $user->id,
                'records' => $d->owner_user_id === $user->id ? $mailDomains->requiredRecords($d->mailDomain) : [],
            ]),
        ]);
    }

    public function checkDns(Request $request, Domain $domain, MailDomainService $mailDomains): RedirectResponse
    {
        abort_unless($domain->owner_user_id === $request->user()->id && $domain->mailDomain, 404);
        $mailDomains->checkDns($domain->mailDomain->load('provider', 'domain'));

        return back()->with('success', 'Mail DNS checked.');
    }

    public function settings(Request $request): View
    {
        $user = $request->user();

        return view('customer.mail.settings', [
            'features' => [
                'Temporary inbox lifetime' => $this->entitlements->feature($user, 'temp_mail.lifetime_hours').' hours',
                'Active temporary inboxes' => $this->entitlements->limit($user, 'temp_mail.max') ?? 'Unlimited',
                'Custom mailboxes' => $this->entitlements->limit($user, 'mailbox.max') ?? 'Unlimited',
                'Storage per mailbox' => $this->entitlements->feature($user, 'mailbox.storage_mb').' MB',
                'Forwarding addresses' => $this->entitlements->allows($user, 'mail.forwarding') ? 'Included' : 'Not included',
            ],
        ]);
    }
}
