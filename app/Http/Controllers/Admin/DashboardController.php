<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AbuseReport;
use App\Models\AuditLog;
use App\Models\CloudflareConnection;
use App\Models\Domain;
use App\Models\Mailbox;
use App\Models\Payment;
use App\Models\Subdomain;
use App\Models\Subscription;
use App\Models\SupportTicket;
use App\Models\TempInbox;
use App\Models\User;
use App\Support\Background;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;
use Illuminate\View\View;
use Throwable;

class DashboardController extends Controller
{
    public function index(): View
    {
        Background::autoSync(); // keep domains in step with Cloudflare even without cron

        return view('admin.dashboard', [
            'stats' => [
                'customers' => User::where('role', User::ROLE_CUSTOMER)->count(),
                'active_subscriptions' => Subscription::whereIn('status', ['active', 'trialing'])->count(),
                'domains' => Domain::count(),
                'subdomains' => Subdomain::whereIn('status', Subdomain::COUNTED_STATUSES)->count(),
                'mailboxes' => Mailbox::whereIn('status', Mailbox::COUNTED_STATUSES)->count(),
                'temp_inboxes' => TempInbox::where('status', 'active')->where('expires_at', '>', now())->count(),
                'revenue_30d' => (string) Payment::where('status', 'completed')->where('verified_at', '>=', now()->subDays(30))->sum('amount'),
            ],
            'attention' => [
                'failed_subdomains' => Subdomain::where('status', 'failed')->count(),
                'failed_mailboxes' => Mailbox::where('status', 'failed')->count(),
                'payment_mismatches' => Payment::where('status', 'mismatch')->count(),
                'pending_payments' => Payment::where('status', 'pending')->where('created_at', '<', now()->subMinutes(30))->count(),
                'open_abuse' => AbuseReport::where('status', 'open')->count(),
                'open_tickets' => SupportTicket::where('status', 'awaiting_staff')->count(),
                'past_due' => Subscription::whereIn('status', ['past_due', 'grace_period'])->count(),
                'invalid_connections' => CloudflareConnection::where('status', 'invalid')->count(),
            ],
            'health' => $this->health(),
            'activity' => AuditLog::with('actor')->latest('created_at')->limit(12)->get(),
        ]);
    }

    private function health(): array
    {
        $check = function (callable $fn) {
            try {
                return $fn() ? 'ok' : 'degraded';
            } catch (Throwable) {
                return 'down';
            }
        };

        return [
            'Database' => $check(fn () => DB::select('select 1')),
            'Queue backlog' => $check(fn () => DB::table('jobs')->count() < 1000),
            'Failed jobs (24h)' => $check(fn () => DB::table('failed_jobs')->where('failed_at', '>=', now()->subDay())->count() === 0),
            'Redis' => config('cache.default') === 'redis' || config('queue.default') === 'redis' ? $check(fn () => Redis::connection()->ping()) : 'not used',
            'Cloudflare connections' => $check(fn () => CloudflareConnection::where('status', 'invalid')->doesntExist()),
        ];
    }
}
