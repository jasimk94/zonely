<?php

namespace App\Http\Controllers\Webmail;

use App\Exceptions\ServiceException;
use App\Http\Controllers\Controller;
use App\Models\MailAttachment;
use App\Models\Mailbox;
use App\Models\MailLabel;
use App\Models\MailMessage;
use App\Services\Mail\MailboxService;
use App\Services\Webmail\MailStoreService;
use App\Support\HtmlSanitizer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Built-in webmail (Gmail-style): folders, labels, search, compose, reply/forward, attachments, settings. */
class WebmailController extends Controller
{
    public const VIEWS = ['inbox' => 'Inbox', 'starred' => 'Starred', 'important' => 'Important', 'sent' => 'Sent', 'drafts' => 'Drafts', 'all' => 'All Mail', 'archive' => 'Archive', 'spam' => 'Spam', 'trash' => 'Trash'];

    public function __construct(private MailStoreService $store) {}

    private function box(): Mailbox
    {
        /** @var Mailbox $box */
        $box = Auth::guard('webmail')->user();

        return $box;
    }

    private function own(MailMessage $message): MailMessage
    {
        abort_unless($message->mailbox_id === $this->box()->id, 404);

        return $message;
    }

    public function home(): RedirectResponse
    {
        return redirect()->route('webmail.folder', 'inbox');
    }

    public function folder(Request $request, string $folder): View
    {
        if ($folder === 'inbox') {
            \App\Services\Mail\BuiltInMail::pullSoon(); // new mail stored in Cloudflare (pull mode)
        }
        abort_unless(isset(self::VIEWS[$folder]), 404);

        return $this->listing($request, $folder, self::VIEWS[$folder]);
    }

    public function label(Request $request, MailLabel $label): View
    {
        abort_unless($label->mailbox_id === $this->box()->id, 404);

        return $this->listing($request, 'label', $label->name, $label);
    }

    private function listing(Request $request, string $view, string $title, ?MailLabel $label = null): View
    {
        $box = $this->box();
        $q = MailMessage::where('mailbox_id', $box->id)->with('labels');
        match ($view) {
            'starred' => $q->where('is_starred', true)->whereNotIn('folder', ['trash', 'spam']),
            'important' => $q->where('is_important', true)->whereNotIn('folder', ['trash', 'spam']),
            'all' => $q->whereNotIn('folder', ['trash', 'spam', 'drafts']),
            'label' => $q->whereHas('labels', fn ($l) => $l->whereKey($label->id))->whereNotIn('folder', ['trash']),
            default => $q->where('folder', $view),
        };
        $search = trim((string) $request->query('q', ''));
        if ($search !== '') {
            $this->applySearch($q, $search);
        }
        if ($request->query('filter') === 'unread') {
            $q->where('is_read', false);
        }
        $messages = $q->orderByRaw('COALESCE(received_at, sent_at, created_at) DESC')->paginate((int) $box->setting('page_size', 50))->withQueryString();

        return view('webmail.list', $this->shared() + ['messages' => $messages, 'view' => $view, 'title' => $search !== '' ? 'Search results' : $title, 'label' => $label, 'search' => $search]);
    }

    /** Supports free text plus Gmail-style operators: from: to: subject: is:unread|starred|important has:attachment in:folder */
    private function applySearch($q, string $search): void
    {
        preg_match_all('/(\w+):("[^"]*"|\S+)|"([^"]+)"|(\S+)/', $search, $m, PREG_SET_ORDER);
        foreach ($m as $part) {
            $op = strtolower($part[1] ?? '');
            $val = trim($part[2] ?? '', '"');
            $term = $part[3] ?? ($part[4] ?? '');
            $like = fn ($v) => '%'.addcslashes($v, '%_\\').'%';
            if ($op === 'from') {
                $q->where(fn ($w) => $w->whereLike('from_address', $like($val))->orWhereLike('from_name', $like($val)));
            } elseif ($op === 'to') {
                // "to" is a JSON column: Postgres needs a text cast; MySQL/MariaDB compare it as text already.
                $q->getConnection()->getDriverName() === 'pgsql' ? $q->whereRaw('CAST("to" AS TEXT) ILIKE ?', [$like($val)]) : $q->whereLike('to', $like($val));
            } elseif ($op === 'subject') {
                $q->whereLike('subject', $like($val));
            } elseif ($op === 'is') {
                match ($val) { 'unread' => $q->where('is_read', false), 'read' => $q->where('is_read', true), 'starred' => $q->where('is_starred', true), 'important' => $q->where('is_important', true), default => null };
            } elseif ($op === 'has' && $val === 'attachment') {
                $q->where('has_attachments', true);
            } elseif ($op === 'in' && in_array($val, MailMessage::FOLDERS, true)) {
                $q->where('folder', $val);
            } elseif ($term !== '' || $op !== '') {
                $t = $term !== '' ? $term : $part[0];
                $q->where(fn ($w) => $w->whereLike('subject', $like($t))->orWhereLike('from_address', $like($t))->orWhereLike('from_name', $like($t))->orWhereLike('body_text', $like($t)));
            }
        }
    }

    public function show(MailMessage $message): View|RedirectResponse
    {
        $this->own($message);
        if ($message->folder === 'drafts') {
            return redirect()->route('webmail.compose', ['draft' => $message->public_id]);
        }
        if (! $message->is_read) {
            $message->update(['is_read' => true]);
        }
        $thread = MailMessage::where('mailbox_id', $message->mailbox_id)->where('thread_key', $message->thread_key)->where('id', '!=', $message->id)
            ->where('folder', '!=', 'drafts')->orderByRaw('COALESCE(received_at, sent_at, created_at)')->get();

        return view('webmail.show', $this->shared() + ['message' => $message->load('attachments', 'labels'), 'thread' => $thread, 'view' => $message->folder]);
    }

    /** Message body served separately and rendered in a sandboxed iframe with a strict CSP. */
    public function body(MailMessage $message): Response
    {
        $this->own($message);
        $html = $message->body_html ? HtmlSanitizer::clean($message->body_html) : '<pre style="white-space:pre-wrap;font:14px/1.6 ui-sans-serif,system-ui,sans-serif;margin:0">'.e((string) $message->body_text).'</pre>';
        $doc = '<!doctype html><html><head><meta charset="utf-8"><base target="_blank"><style>body{font:14px/1.6 ui-sans-serif,system-ui,sans-serif;color:#1e293b;margin:0;padding:0;word-wrap:break-word}img{max-width:100%;height:auto}blockquote{margin:0 0 0 .8ex;border-left:2px solid #cbd5e1;padding-left:1ex;color:#475569}</style></head><body>'.$html.'</body></html>';

        return response($doc, 200, [
            'Content-Type' => 'text/html; charset=UTF-8',
            'Content-Security-Policy' => "default-src 'none'; img-src data: https:; style-src 'unsafe-inline'; base-uri 'none'; form-action 'none'; frame-ancestors 'self'",
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function compose(Request $request): View
    {
        $box = $this->box();
        $prefill = ['to' => (string) $request->query('to', ''), 'cc' => '', 'bcc' => '', 'subject' => '', 'html' => '', 'in_reply_to' => null, 'forward_of' => null, 'draft' => null, 'attachments' => collect()];
        $find = fn ($id) => MailMessage::where('mailbox_id', $box->id)->where('public_id', $id)->with('attachments')->first();

        if ($id = $request->query('draft')) {
            $d = $find($id);
            abort_unless($d && $d->folder === 'drafts', 404);
            $prefill = array_merge($prefill, [
                'to' => MailMessage::addressLine($d->to), 'cc' => MailMessage::addressLine($d->cc), 'bcc' => MailMessage::addressLine($d->bcc),
                'subject' => (string) $d->subject, 'html' => (string) $d->body_html, 'draft' => $d, 'attachments' => $d->attachments,
                'in_reply_to' => $d->in_reply_to ? MailMessage::where('mailbox_id', $box->id)->where('message_id', $d->in_reply_to)->value('public_id') : null,
            ]);
        } elseif (($id = $request->query('reply')) && ($o = $find($id))) {
            $all = $request->boolean('all');
            $to = $o->folder === 'sent' ? MailMessage::addressLine($o->to) : ($o->reply_to ?: $o->from_address);
            $cc = '';
            if ($all) {
                $others = collect(array_merge($o->to ?? [], $o->cc ?? []))->pluck('address')->reject(fn ($a) => $a === $box->address || $a === $o->from_address)->unique();
                $cc = $others->implode(', ');
            }
            $prefill = array_merge($prefill, ['to' => $to, 'cc' => $cc, 'subject' => Str::startsWith(Str::lower((string) $o->subject), 're:') ? $o->subject : 'Re: '.$o->subject, 'in_reply_to' => $o->public_id,
                'html' => '<p></p><br><div>On '.e($o->date()->toDayDateTimeString()).', '.e($o->from_name ?: $o->from_address).' wrote:</div><blockquote>'.($o->body_html ? HtmlSanitizer::clean($o->body_html) : nl2br(e((string) $o->body_text))).'</blockquote>']);
        } elseif (($id = $request->query('forward')) && ($o = $find($id))) {
            $prefill = array_merge($prefill, ['subject' => Str::startsWith(Str::lower((string) $o->subject), 'fwd:') ? $o->subject : 'Fwd: '.$o->subject, 'forward_of' => $o->public_id, 'attachments' => $o->attachments,
                'html' => '<p></p><br><div>---------- Forwarded message ---------<br>From: '.e(($o->from_name ? $o->from_name.' ' : '').'<'.$o->from_address.'>').'<br>Date: '.e($o->date()->toDayDateTimeString()).'<br>Subject: '.e((string) $o->subject).'<br>To: '.e(MailMessage::addressLine($o->to)).'</div><br>'.($o->body_html ? HtmlSanitizer::clean($o->body_html) : nl2br(e((string) $o->body_text)))]);
        }

        return view('webmail.compose', $this->shared() + ['prefill' => $prefill, 'view' => 'compose']);
    }

    public function send(Request $request): RedirectResponse|JsonResponse
    {
        $data = $this->composeData($request);
        $box = $this->box();
        $draft = $this->draftFrom($data['draft'] ?? null);
        if ($request->input('intent') === 'draft') {
            $draft = $this->store->saveDraft($box, $data, $request->file('attachments', []), $draft);
            if ($request->expectsJson()) {
                return response()->json(['draft' => $draft->public_id, 'saved_at' => now()->format('H:i')]);
            }

            return redirect()->route('webmail.folder', 'drafts')->with('success', 'Draft saved.');
        }
        $sent = $this->store->send($box, $data, $request->file('attachments', []), $draft);
        $msg = $sent->delivery_status === 'failed' ? 'Message saved to Sent, but delivery failed: '.$sent->delivery_error : 'Message sent.';

        return redirect()->route('webmail.folder', 'inbox')->with($sent->delivery_status === 'failed' ? 'warning' : 'success', $msg);
    }

    private function composeData(Request $request): array
    {
        return $request->validate([
            'to' => 'nullable|string|max:5000', 'cc' => 'nullable|string|max:5000', 'bcc' => 'nullable|string|max:5000',
            'subject' => 'nullable|string|max:250', 'html' => 'nullable|string|max:1000000',
            'in_reply_to' => 'nullable|string|size:26', 'forward_of' => 'nullable|string|size:26', 'draft' => 'nullable|string|size:26',
            'attachments' => 'nullable|array|max:10', 'attachments.*' => 'file|max:20480',
        ]);
    }

    private function draftFrom(?string $id): ?MailMessage
    {
        if (! $id) {
            return null;
        }
        $d = MailMessage::where('mailbox_id', $this->box()->id)->where('public_id', $id)->where('folder', 'drafts')->first();

        return $d ?? throw ServiceException::make('draft_not_found', 'That draft no longer exists.', 'draft', 404);
    }

    public function actions(Request $request): RedirectResponse|JsonResponse
    {
        $data = $request->validate([
            'ids' => 'required|array|min:1|max:500', 'ids.*' => 'string|size:26',
            'action' => 'required|in:read,unread,star,unstar,important,unimportant,archive,inbox,trash,spam,not_spam,restore,delete_forever,label,unlabel',
            'label' => 'nullable|string|size:26',
        ]);
        $n = $this->store->apply($this->box(), $data['ids'], $data['action'], $data['label'] ?? null);
        if ($request->expectsJson()) {
            return response()->json(['updated' => $n]);
        }
        $words = ['read' => 'marked as read', 'unread' => 'marked as unread', 'star' => 'starred', 'unstar' => 'unstarred', 'important' => 'marked important', 'unimportant' => 'marked not important',
            'archive' => 'archived', 'inbox' => 'moved to Inbox', 'trash' => 'moved to Trash', 'spam' => 'reported as spam', 'not_spam' => 'moved to Inbox', 'restore' => 'restored',
            'delete_forever' => 'deleted forever', 'label' => 'labelled', 'unlabel' => 'label removed'];
        $back = $request->input('return') && str_starts_with((string) $request->input('return'), url('/webmail')) ? $request->input('return') : url()->previous();
        if (in_array($data['action'], ['trash', 'spam', 'archive', 'delete_forever', 'not_spam', 'restore', 'inbox'], true) && str_contains($back, '/webmail/message/')) {
            $back = route('webmail.folder', 'inbox');
        }

        return redirect()->to($back)->with('success', $n.' '.Str::plural('conversation', $n).' '.$words[$data['action']].'.');
    }

    public function star(Request $request, MailMessage $message): RedirectResponse|JsonResponse
    {
        $this->own($message)->update(['is_starred' => ! $message->is_starred]);

        return $request->expectsJson() ? response()->json(['starred' => $message->is_starred]) : back();
    }

    public function empty(string $folder): RedirectResponse
    {
        $n = $this->store->emptyFolder($this->box(), $folder);

        return back()->with('success', ucfirst($folder).' emptied ('.$n.' '.Str::plural('message', $n).' deleted).');
    }

    public function attachment(Request $request, MailAttachment $attachment): StreamedResponse
    {
        abort_unless($attachment->message && $attachment->message->mailbox_id === $this->box()->id, 404);
        $inline = $request->boolean('inline') && Str::startsWith($attachment->mime_type, 'image/') && $attachment->mime_type !== 'image/svg+xml';

        return Storage::disk($attachment->disk)->download($attachment->path, $attachment->filename, [
            'Content-Type' => $inline ? $attachment->mime_type : 'application/octet-stream',
            'Content-Disposition' => ($inline ? 'inline' : 'attachment').'; filename="'.addslashes($attachment->filename).'"',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function storeLabel(Request $request): RedirectResponse
    {
        $box = $this->box();
        $data = $request->validate(['name' => 'required|string|max:40', 'color' => 'nullable|in:'.implode(',', MailLabel::COLORS)]);
        if ($box->labels()->count() >= 50) {
            throw ServiceException::make('too_many_labels', 'You can have up to 50 labels.', 'name');
        }
        if ($box->labels()->whereRaw('lower(name) = ?', [Str::lower($data['name'])])->exists()) {
            throw ServiceException::make('label_exists', 'A label with that name already exists.', 'name');
        }
        $label = $box->labels()->create(['name' => trim($data['name']), 'color' => $data['color'] ?? 'slate']);

        return redirect()->route('webmail.label', $label)->with('success', 'Label created.');
    }

    public function destroyLabel(MailLabel $label): RedirectResponse
    {
        abort_unless($label->mailbox_id === $this->box()->id, 404);
        $label->delete();

        return redirect()->route('webmail.folder', 'inbox')->with('success', 'Label deleted. Messages were kept.');
    }

    public function settings(): View
    {
        return view('webmail.settings', $this->shared() + ['view' => 'settings']);
    }

    public function updateSettings(Request $request): RedirectResponse
    {
        $box = $this->box();
        $data = $request->validate([
            'display_name' => 'nullable|string|max:120', 'signature' => 'nullable|string|max:2000',
            'auto_reply_enabled' => 'nullable|boolean', 'auto_reply_subject' => 'nullable|string|max:200', 'auto_reply_body' => 'nullable|required_if:auto_reply_enabled,1|string|max:5000',
            'auto_reply_until' => 'nullable|date|after_or_equal:today',
            'page_size' => 'nullable|in:25,50,100', 'blocked_senders' => 'nullable|string|max:20000',
        ]);
        $settings = $box->settings ?? [];
        $settings['auto_reply'] = ['enabled' => (bool) ($data['auto_reply_enabled'] ?? false), 'subject' => $data['auto_reply_subject'] ?? '', 'body' => $data['auto_reply_body'] ?? '', 'until' => $data['auto_reply_until'] ?? null];
        $settings['page_size'] = (int) ($data['page_size'] ?? ($settings['page_size'] ?? 50));
        $settings['blocked_senders'] = collect(preg_split('/[\s,;]+/', (string) ($data['blocked_senders'] ?? '')))->map(fn ($s) => Str::lower(trim($s)))->filter(fn ($s) => filter_var($s, FILTER_VALIDATE_EMAIL))->unique()->take(500)->values()->all();
        $box->update(['display_name' => $data['display_name'] ?? null, 'signature' => $data['signature'] ?? null, 'settings' => $settings]);

        return back()->with('success', 'Settings saved.');
    }

    public function updatePassword(Request $request, MailboxService $mailboxes): RedirectResponse
    {
        $box = $this->box();
        $data = $request->validate(['current_password' => 'required|string', 'password' => ['required', 'confirmed', Password::min(10)->letters()->numbers()]]);
        if (! Hash::check($data['current_password'], (string) $box->password)) {
            return back()->withErrors(['current_password' => 'The current password is incorrect.']);
        }
        $mailboxes->setPassword($box->user, $box, $data['password']);

        return back()->with('success', 'Password changed.');
    }

    /** Lightweight polling for new mail (unread counts). */
    public function poll(): JsonResponse
    {
        return response()->json(['counts' => $this->counts($this->box())]);
    }

    private function shared(): array
    {
        $box = $this->box();

        return [
            'box' => $box,
            'counts' => $this->counts($box),
            'labels' => $box->labels()->orderBy('name')->get(),
            'usedBytes' => $this->store->usedBytes($box),
        ];
    }

    private function counts(Mailbox $box): array
    {
        $base = MailMessage::where('mailbox_id', $box->id);

        return [
            'inbox' => (clone $base)->where('folder', 'inbox')->where('is_read', false)->count(),
            'spam' => (clone $base)->where('folder', 'spam')->where('is_read', false)->count(),
            'drafts' => (clone $base)->where('folder', 'drafts')->count(),
            'starred' => (clone $base)->where('is_starred', true)->whereNotIn('folder', ['trash', 'spam'])->count(),
        ];
    }
}
