<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AbuseReport;
use App\Models\Mailbox;
use App\Models\Subdomain;
use App\Models\TempInbox;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Mail\MailboxService;
use App\Services\Subdomains\SubdomainService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AbuseController extends Controller
{
    public function index(Request $request): View
    {
        return view('admin.abuse.index', ['reports' => AbuseReport::with('reporter', 'handler')->when($request->query('status', 'open'), fn ($q, $s) => $s === 'all' ? $q : $q->where('status', $s))->latest()->paginate(30)->withQueryString()]);
    }

    public function update(Request $request, AbuseReport $report, AuditLogger $audit, SubdomainService $subdomains, MailboxService $mailboxes): RedirectResponse
    {
        $data = $request->validate(['status' => 'required|in:open,investigating,actioned,dismissed', 'resolution' => 'nullable|string|max:2000', 'suspend_target' => 'boolean']);
        $actioned = null;
        if ($request->boolean('suspend_target')) {
            $value = strtolower(trim($report->target_value));
            $reason = 'Abuse report #'.$report->id;
            if ($s = Subdomain::where('fqdn', $value)->first()) {
                $subdomains->suspend($request->user(), $s, 'Suspended by administrator: '.$reason);
                $actioned = 'subdomain';
            } elseif ($m = Mailbox::where('address', $value)->first()) {
                $mailboxes->suspend($request->user(), $m, 'Suspended by administrator: '.$reason);
                $actioned = 'mailbox';
            } elseif ($t = TempInbox::where('address', $value)->first()) {
                $t->update(['status' => 'blocked']);
                $t->messages()->delete();
                $actioned = 'temp_inbox';
            } elseif ($u = User::where('email', $value)->first()) {
                if (! $u->isStaff()) {
                    $u->forceFill(['status' => 'suspended', 'suspended_at' => now(), 'suspension_reason' => $reason])->save();
                    $actioned = 'user';
                }
            }
        }
        $report->update(['status' => $data['status'], 'resolution' => $data['resolution'] ?? null, 'handled_by' => $request->user()->id]);
        $audit->log('abuse.report_updated', $report, ['status' => $data['status'], 'suspended' => $actioned]);

        return back()->with('success', 'Report updated.'.($actioned ? " Suspended {$actioned}." : ''));
    }
}
