<?php

namespace App\Http\Controllers\Admin;

use App\Exceptions\ServiceException;
use App\Http\Controllers\Controller;
use App\Models\Mailbox;
use App\Models\Subdomain;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Mail\MailboxService;
use App\Services\Subdomains\SubdomainService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * Admin lists of every customer domain and email account, with bulk pause (suspend) and resume.
 * Bulk actions never delete: suspended resources keep their data and can be resumed.
 */
class BulkServiceController extends Controller
{
    public function __construct(private AuditLogger $audit) {}

    public function subdomains(Request $request): View
    {
        $items = Subdomain::query()->with(['domain', 'user'])
            ->when($request->query('q'), fn ($q, $s) => $q->whereLike('fqdn', '%'.addcslashes(strtolower($s), '%_').'%'))
            ->when($request->query('status'), fn ($q, $s) => $q->where('status', $s), fn ($q) => $q->whereNotIn('status', ['deleted']))
            ->latest()->paginate(50)->withQueryString();

        return view('admin.services.subdomains', ['items' => $items]);
    }

    public function mailboxes(Request $request): View
    {
        $items = Mailbox::query()->with('user')
            ->when($request->query('q'), fn ($q, $s) => $q->whereLike('address', '%'.addcslashes(strtolower($s), '%_').'%'))
            ->when($request->query('status'), fn ($q, $s) => $q->where('status', $s), fn ($q) => $q->whereNotIn('status', ['deleted']))
            ->latest()->paginate(50)->withQueryString();

        return view('admin.services.mailboxes', ['items' => $items]);
    }

    public function bulkSubdomains(Request $request, SubdomainService $service): RedirectResponse
    {
        $data = $this->validated($request, 'subdomains');
        [$done, $skipped] = $this->apply(Subdomain::whereIn('id', $data['ids'])->get(), fn (Subdomain $s) => $data['action'] === 'suspend'
            ? ($s->status === 'active' ? $service->suspend($request->user(), $s, 'Paused by administrator: '.$data['reason']) : throw ServiceException::make('skip', 'skip'))
            : $service->resume($request->user(), $s));

        return back()->with('success', $this->message('domain', $data['action'], $done, $skipped));
    }

    public function bulkMailboxes(Request $request, MailboxService $service): RedirectResponse
    {
        $data = $this->validated($request, 'mailboxes');
        [$done, $skipped] = $this->apply(Mailbox::whereIn('id', $data['ids'])->get(), fn (Mailbox $m) => $data['action'] === 'suspend'
            ? ($m->status === 'active' ? $service->suspend($request->user(), $m, 'Paused by administrator: '.$data['reason']) : throw ServiceException::make('skip', 'skip'))
            : $service->resume($request->user(), $m));

        return back()->with('success', $this->message('email account', $data['action'], $done, $skipped));
    }

    public function bulkCustomers(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'ids' => 'required|array|min:1|max:200', 'ids.*' => 'integer|exists:users,id',
            'action' => 'required|in:suspend,reactivate',
            'reason' => 'required_if:action,suspend|nullable|string|max:255',
        ], ['ids.required' => 'Select at least one account.']);
        $actor = $request->user();
        $done = 0;
        $skipped = 0;
        foreach (User::whereIn('id', $data['ids'])->get() as $user) {
            // Never lock out yourself or a super admin.
            if ($user->id === $actor->id || $user->isSuperAdmin()) {
                $skipped++;

                continue;
            }
            if ($data['action'] === 'suspend' && $user->status !== 'suspended') {
                $user->forceFill(['status' => 'suspended', 'suspended_at' => now(), 'suspension_reason' => $data['reason']])->save();
                $user->tokens()->delete();
                DB::table('sessions')->where('user_id', $user->id)->delete();
                $this->audit->log('user.suspended', $user, ['reason' => $data['reason'], 'bulk' => true]);
                $done++;
            } elseif ($data['action'] === 'reactivate' && $user->status === 'suspended') {
                $user->forceFill(['status' => 'active', 'suspended_at' => null, 'suspension_reason' => null])->save();
                $this->audit->log('user.reactivated', $user, ['bulk' => true]);
                $done++;
            } else {
                $skipped++;
            }
        }

        return back()->with('success', $this->message('account', $data['action'], $done, $skipped));
    }

    private function validated(Request $request, string $table): array
    {
        $data = $request->validate([
            'ids' => 'required|array|min:1|max:200', 'ids.*' => 'integer|exists:'.$table.',id',
            'action' => 'required|in:suspend,resume',
            'reason' => 'nullable|string|max:255',
        ], ['ids.required' => 'Select at least one item.']);
        $data['reason'] = trim((string) ($data['reason'] ?? '')) ?: 'bulk pause';

        return $data;
    }

    /** @return array{int,int} done, skipped (wrong state for the action) */
    private function apply($items, callable $fn): array
    {
        $done = 0;
        $skipped = 0;
        foreach ($items as $item) {
            try {
                $fn($item);
                $done++;
            } catch (ServiceException) {
                $skipped++;
            }
        }

        return [$done, $skipped];
    }

    private function message(string $noun, string $action, int $done, int $skipped): string
    {
        $verb = ['suspend' => 'Paused', 'resume' => 'Resumed', 'reactivate' => 'Reactivated'][$action];

        return "{$verb} {$done} {$noun}(s).".($skipped ? " {$skipped} skipped (already in that state, or not allowed)." : '');
    }
}
