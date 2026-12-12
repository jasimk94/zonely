<?php

namespace App\Http\Controllers;

use App\Exceptions\ServiceException;
use App\Http\Controllers\Customer\TempInboxController;
use App\Http\Resources\EmailMessageResource;
use App\Models\Domain;
use App\Models\TempInbox;
use App\Services\Domains\DomainEligibilityService;
use App\Services\TemporaryMail\TempInboxService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;

/** Public temporary-mail page. Guest inboxes are reachable only through an unguessable token. */
class PublicTempMailController extends Controller
{
    public function __construct(private TempInboxService $service, private DomainEligibilityService $eligibility) {}

    public function show(Request $request): View
    {
        $tokens = $request->session()->get('temp_inboxes', []);

        return view('public.temp-mail', [
            'domains' => $request->user() ? $this->eligibility->mailDomains($request->user(), 'temp_mail') : $this->eligibility->guestTempMailDomains(),
            'inboxes' => TempInbox::whereIn('access_token', $tokens)->where('status', 'active')->where('expires_at', '>', now())->latest()->get(),
            'guestEnabled' => config('platform.temp_mail.guest_enabled'),
        ]);
    }

    public function create(Request $request): RedirectResponse
    {
        $data = $request->validate(['domain' => 'required|string', 'local_part' => 'nullable|string|max:64', 'accept_aup' => 'accepted']);
        $domain = Domain::where('public_id', $data['domain'])->first()
            ?? throw ServiceException::make('domain_not_found', 'Choose a domain.', 'domain');
        $inbox = $this->service->create($request->user(), $domain, $request->ip(), $request->session()->getId(), $request->user() ? ($data['local_part'] ?? null) : null);

        if ($request->user()) {
            return redirect()->route('dashboard.mail.temp.show', $inbox);
        }
        $request->session()->push('temp_inboxes', $inbox->access_token);

        return redirect()->route('temp-mail.inbox', $inbox->access_token);
    }

    public function inbox(string $token): View
    {
        $inbox = $this->find($token);

        return view('public.temp-inbox', ['inbox' => $inbox, 'token' => $token, 'messages' => $inbox->messages()->limit(100)->get()]);
    }

    public function messages(string $token): JsonResponse
    {
        $inbox = $this->find($token);

        return response()->json(['data' => EmailMessageResource::collection($inbox->messages()->limit(100)->get()), 'live' => $inbox->isLive(), 'expires_at' => $inbox->expires_at->toIso8601String()]);
    }

    public function message(string $token, string $message): View
    {
        $inbox = $this->find($token);
        $msg = $inbox->messages()->where('public_id', $message)->firstOrFail();
        $msg->update(['is_read' => true]);

        return view('public.temp-message', ['inbox' => $inbox, 'token' => $token, 'message' => $msg]);
    }

    public function body(string $token, string $message): Response
    {
        $inbox = $this->find($token);
        $msg = $inbox->messages()->where('public_id', $message)->firstOrFail();

        return TempInboxController::bodyResponse($msg->body_html, $msg->body_text);
    }

    public function destroy(Request $request, string $token): RedirectResponse
    {
        $inbox = $this->find($token);
        $this->service->delete(null, $inbox);

        return redirect()->route('temp-mail')->with('success', 'Inbox deleted.');
    }

    private function find(string $token): TempInbox
    {
        abort_unless(strlen($token) === 48, 404);

        return TempInbox::where('access_token', $token)->whereNull('user_id')->where('status', 'active')->firstOrFail();
    }
}
