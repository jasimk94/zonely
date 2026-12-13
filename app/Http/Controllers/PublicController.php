<?php

namespace App\Http\Controllers;

use App\Models\AbuseReport;
use App\Models\Plan;
use App\Models\User;
use App\Services\Domains\DomainEligibilityService;
use App\Services\Support\TicketService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\View\View;

class PublicController extends Controller
{
    public function home(DomainEligibilityService $eligibility): View
    {
        return view('public.home', ['plans' => $this->plans(), 'tempDomains' => $eligibility->guestTempMailDomains()]);
    }

    public function subdomains(): View
    {
        return view('public.subdomains');
    }

    public function mail(): View
    {
        return view('public.mail');
    }

    public function customEmail(): View
    {
        return view('public.custom-email');
    }

    public function pricing(): View
    {
        $base = \App\Models\Domain::where('status', 'active')->with('capabilities')->orderBy('name');

        return view('public.pricing', [
            'plans' => $this->plans(),
            // Two separate products, each with its own yearly price set by the admin.
            'domainPrices' => (clone $base)->whereHas('capabilities', fn ($q) => $q->where('subdomain_enabled', true))->get(),
            'emailPrices' => (clone $base)->whereHas('capabilities', fn ($q) => $q->where('mail_enabled', true)->where('mailbox_enabled', true))->get(),
        ]);
    }

    public function docs(): View
    {
        return view('public.docs');
    }

    public function faq(): View
    {
        return view('public.faq');
    }

    public function contact(): View
    {
        return view('public.contact');
    }

    public function sendContact(Request $request, TicketService $tickets): RedirectResponse
    {
        $data = $request->validate([
            'name' => 'required|string|max:100', 'email' => 'required|email|max:254', 'subject' => 'required|string|max:200',
            'message' => 'required|string|max:5000', 'website' => 'prohibited', // honeypot
        ]);
        if ($request->user()) {
            $tickets->open($request->user(), $data['subject'], $data['message']);
        } else {
            Log::channel('stack')->info('Contact form', ['email' => $data['email'], 'subject' => $data['subject']]);
            $staff = User::where('role', User::ROLE_SUPER_ADMIN)->first();
            $staff?->notify(new \App\Notifications\PlatformNotification('service_suspended', ['target' => 'Contact: '.$data['subject'], 'reason' => 'From '.$data['email'].': '.mb_substr($data['message'], 0, 500)]));
        }

        return back()->with('success', 'Thanks! We will get back to you soon.');
    }

    public function abuse(): View
    {
        return view('public.abuse');
    }

    public function sendAbuse(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'target_type' => 'required|in:subdomain,temp_inbox,mailbox,domain,user',
            'target_value' => 'required|string|max:254',
            'category' => 'required|in:spam,phishing,malware,illegal,other',
            'description' => 'required|string|max:5000',
            'email' => 'nullable|email|max:254',
            'website' => 'prohibited',
        ]);
        AbuseReport::create($data + ['reporter_id' => $request->user()?->id, 'reporter_email' => $data['email'] ?? $request->user()?->email, 'reporter_ip' => $request->ip()]);

        return back()->with('success', 'Report received. Our abuse team reviews every report.');
    }

    public function legal(string $page): View
    {
        return view('public.legal.'.$page);
    }

    private function plans()
    {
        return Plan::with('features')->where('is_active', true)->where('is_public', true)->whereNull('tenant_id')->orderBy('sort_order')->get();
    }
}
