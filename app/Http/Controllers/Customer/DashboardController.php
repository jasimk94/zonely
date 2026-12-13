<?php

namespace App\Http\Controllers\Customer;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Mailbox;
use App\Models\Subdomain;
use App\Models\TempInbox;
use App\Services\Plans\EntitlementService;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function index(Request $request, EntitlementService $entitlements): View
    {
        $user = $request->user();

        return view('customer.dashboard', [
            'subscription' => $entitlements->subscription($user),
            'latestSubscription' => $user->subscriptions()->with('plan')->latest('id')->first(),
            'plan' => $entitlements->plan($user),
            'usage' => $entitlements->summary($user),
            'subdomains' => Subdomain::where('user_id', $user->id)->with('domain')->latest()->limit(5)->get(),
            'mailboxes' => Mailbox::where('user_id', $user->id)->latest()->limit(5)->get(),
            'domainCount' => Subdomain::where('user_id', $user->id)->whereIn('status', Subdomain::COUNTED_STATUSES)->count(),
            'mailboxCount' => Mailbox::where('user_id', $user->id)->whereIn('status', Mailbox::COUNTED_STATUSES)->count(),
            'tempInboxes' => TempInbox::where('user_id', $user->id)->where('status', 'active')->where('expires_at', '>', now())->count(),
            'activity' => AuditLog::where('actor_id', $user->id)->latest('created_at')->limit(8)->get(),
            'notifications' => $user->unreadNotifications()->limit(5)->get(),
        ]);
    }
}
