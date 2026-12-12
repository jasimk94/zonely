<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\BlockedTerm;
use App\Models\Setting;
use App\Models\TempInbox;
use App\Services\Audit\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class TempMailPolicyController extends Controller
{
    public const KEYS = ['guest_enabled', 'guest_lifetime_hours', 'guest_max_per_ip', 'create_per_ip_per_hour', 'create_per_account_per_hour', 'create_per_domain_per_minute', 'max_message_bytes', 'message_retention_hours', 'purge_expired_after_days'];

    public function __construct(private AuditLogger $audit) {}

    public function index(Request $request): View
    {
        return view('admin.temp-mail.index', [
            'policy' => config('platform.temp_mail'),
            'terms' => BlockedTerm::orderBy('term')->get(),
            'inboxes' => TempInbox::with('user', 'mailDomain.domain')->withCount('messages')
                ->when($request->query('q'), fn ($q, $s) => $q->where('address', 'ilike', '%'.addcslashes($s, '%_').'%'))
                ->latest()->paginate(30)->withQueryString(),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'guest_enabled' => 'boolean',
            'guest_lifetime_hours' => 'required|integer|min:1|max:168',
            'guest_max_per_ip' => 'required|integer|min:0|max:100',
            'create_per_ip_per_hour' => 'required|integer|min:1|max:1000',
            'create_per_account_per_hour' => 'required|integer|min:1|max:1000',
            'create_per_domain_per_minute' => 'required|integer|min:1|max:10000',
            'max_message_bytes' => 'required|integer|min:10240|max:10485760',
            'message_retention_hours' => 'required|integer|min:1|max:720',
            'purge_expired_after_days' => 'required|integer|min:0|max:365',
        ]);
        $data['guest_enabled'] = $request->boolean('guest_enabled');
        Setting::put('temp_mail_policy', $data);
        $this->audit->log('temp_mail.policy_updated', null, $data);

        return back()->with('success', 'Temporary mail policy saved.');
    }

    public function addTerm(Request $request): RedirectResponse
    {
        $data = $request->validate(['term' => 'required|string|max:63|unique:blocked_terms,term', 'scope' => 'required|in:all,subdomain,mail']);
        BlockedTerm::create(['term' => strtolower($data['term']), 'scope' => $data['scope']]);
        $this->audit->log('blocked_term.added', null, $data);

        return back()->with('success', 'Blocked term added.');
    }

    public function removeTerm(BlockedTerm $term): RedirectResponse
    {
        $this->audit->log('blocked_term.removed', null, ['term' => $term->term]);
        $term->delete();

        return back()->with('success', 'Blocked term removed.');
    }

    public function block(TempInbox $inbox): RedirectResponse
    {
        $inbox->update(['status' => 'blocked']);
        $inbox->messages()->delete();
        $this->audit->log('temp_inbox.blocked', $inbox, ['address' => $inbox->address]);

        return back()->with('success', 'Inbox blocked.');
    }
}
