<?php

namespace App\Http\Controllers\Customer;

use App\Exceptions\ServiceException;
use App\Http\Controllers\Controller;
use App\Http\Resources\EmailMessageResource;
use App\Models\Domain;
use App\Models\TempInbox;
use App\Services\Domains\DomainEligibilityService;
use App\Services\TemporaryMail\TempInboxService;
use App\Support\HtmlSanitizer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;

class TempInboxController extends Controller
{
    public function __construct(private TempInboxService $service, private DomainEligibilityService $eligibility) {}

    public function index(Request $request): View
    {
        return view('customer.mail.temp.index', [
            'inboxes' => TempInbox::visibleTo($request->user())->withCount('messages')->latest()->paginate(20),
        ]);
    }

    public function create(Request $request): View
    {
        return view('customer.mail.temp.create', ['domains' => $this->eligibility->mailDomains($request->user(), 'temp_mail')]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate(['domain' => 'required|string', 'local_part' => 'nullable|string|max:64']);
        $domain = Domain::where('public_id', $data['domain'])->first()
            ?? throw ServiceException::make('domain_not_found', 'Choose an available mail domain.', 'domain');
        $inbox = $this->service->create($request->user(), $domain, $request->ip(), null, $data['local_part'] ?? null);

        return redirect()->route('dashboard.mail.temp.show', $inbox)->with('success', "Temporary inbox {$inbox->address} is ready.");
    }

    public function show(Request $request, TempInbox $inbox): View
    {
        $this->authorize('view', $inbox);

        return view('customer.mail.temp.show', ['inbox' => $inbox, 'messages' => $inbox->messages()->limit(100)->get()]);
    }

    public function messages(Request $request, TempInbox $inbox): JsonResponse
    {
        $this->authorize('view', $inbox);

        return response()->json(['data' => EmailMessageResource::collection($inbox->messages()->limit(100)->get()), 'live' => $inbox->isLive()]);
    }

    public function message(Request $request, TempInbox $inbox, string $message): View
    {
        $this->authorize('view', $inbox);
        $msg = $inbox->messages()->where('public_id', $message)->firstOrFail();
        $msg->update(['is_read' => true]);

        return view('customer.mail.temp.message', ['inbox' => $inbox, 'message' => $msg]);
    }

    /** Sanitized HTML body, served for a sandboxed iframe with a locked-down CSP. */
    public function body(Request $request, TempInbox $inbox, string $message): Response
    {
        $this->authorize('view', $inbox);
        $msg = $inbox->messages()->where('public_id', $message)->firstOrFail();

        return self::bodyResponse($msg->body_html, $msg->body_text);
    }

    public function extend(Request $request, TempInbox $inbox): RedirectResponse
    {
        $this->authorize('update', $inbox);
        $this->service->extend($request->user(), $inbox);

        return back()->with('success', 'Inbox lifetime extended.');
    }

    public function destroy(Request $request, TempInbox $inbox): RedirectResponse
    {
        $this->authorize('delete', $inbox);
        $this->service->delete($request->user(), $inbox);

        return redirect()->route('dashboard.mail.temp')->with('success', 'Inbox deleted.');
    }

    public static function bodyResponse(?string $html, ?string $text): Response
    {
        $content = $html ? HtmlSanitizer::clean($html) : '<pre style="white-space:pre-wrap;font-family:ui-monospace,monospace">'.e((string) $text).'</pre>';
        $doc = '<!doctype html><html><head><meta charset="utf-8"><style>body{font-family:system-ui,sans-serif;font-size:14px;color:#111;margin:16px;word-wrap:break-word}img{max-width:100%}</style></head><body>'.$content.'</body></html>';

        return response($doc, 200, [
            'Content-Type' => 'text/html; charset=utf-8',
            'Content-Security-Policy' => "default-src 'none'; style-src 'unsafe-inline'; img-src data:; base-uri 'none'; form-action 'none'; frame-ancestors 'self'",
            'X-Frame-Options' => 'SAMEORIGIN',
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
