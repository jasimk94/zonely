<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\DomainOptionResource;
use App\Http\Resources\EmailMessageResource;
use App\Http\Resources\MailboxResource;
use App\Http\Resources\TempInboxResource;
use App\Models\Domain;
use App\Models\Mailbox;
use App\Models\TempInbox;
use App\Services\Domains\DomainEligibilityService;
use App\Services\Mail\MailboxService;
use App\Services\MailProviders\MailProviderManager;
use App\Services\TemporaryMail\TempInboxService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class MailController extends Controller
{
    public function __construct(
        private DomainEligibilityService $eligibility,
        private TempInboxService $temp,
        private MailboxService $mailboxes,
    ) {}

    /** Picker: only domains with Mail service ON, an active provider and plan capacity. */
    public function domains(Request $request): JsonResponse
    {
        $user = $request->user();
        $product = $request->query('product');
        $domains = $this->eligibility->mailDomains($user, in_array($product, DomainEligibilityService::MAIL_PRODUCTS, true) ? $product : null)
            ->each(fn (Domain $d) => $d->mail_products = $this->eligibility->availableMailProducts($user, $d));

        return ApiResponse::ok(DomainOptionResource::collection($domains));
    }

    public function tempInboxes(Request $request): JsonResponse
    {
        return ApiResponse::ok(TempInbox::ownedBy($request->user())->withCount('messages')->latest()->paginate(25)->through(fn ($i) => new TempInboxResource($i)));
    }

    public function createTempInbox(Request $request): JsonResponse
    {
        $data = $request->validate(['domain_id' => 'required|string', 'local_part' => 'nullable|string|max:64']);
        $domain = Domain::where('public_id', $data['domain_id'])->firstOrFail();
        $inbox = $this->temp->create($request->user(), $domain, $request->ip(), null, $data['local_part'] ?? null);

        return ApiResponse::ok(new TempInboxResource($inbox), 201);
    }

    public function tempInbox(Request $request, TempInbox $inbox): JsonResponse
    {
        $this->authorize('view', $inbox);

        return ApiResponse::ok(new TempInboxResource($inbox->loadCount('messages')));
    }

    public function tempMessages(Request $request, TempInbox $inbox): JsonResponse
    {
        $this->authorize('view', $inbox);

        return ApiResponse::ok($inbox->messages()->paginate(50)->through(fn ($m) => new EmailMessageResource($m)));
    }

    public function tempMessage(Request $request, TempInbox $inbox, string $message): JsonResponse
    {
        $this->authorize('view', $inbox);
        $msg = $inbox->messages()->where('public_id', $message)->firstOrFail();
        $msg->update(['is_read' => true]);
        $res = new EmailMessageResource($msg);
        $res->full = true;

        return ApiResponse::ok($res);
    }

    public function deleteTempInbox(Request $request, TempInbox $inbox): JsonResponse
    {
        $this->authorize('delete', $inbox);
        $this->temp->delete($request->user(), $inbox);

        return ApiResponse::ok(['deleted' => true]);
    }

    public function mailboxes(Request $request): JsonResponse
    {
        return ApiResponse::ok(Mailbox::ownedBy($request->user())->latest()->paginate(25)->through(fn ($m) => new MailboxResource($m)));
    }

    public function createMailbox(Request $request): JsonResponse
    {
        $data = $request->validate([
            'domain_id' => 'required|string',
            'local_part' => 'required|string|max:64',
            'type' => 'required|in:mailbox,forwarding',
            'forward_to' => 'nullable|email|max:254',
        ]);
        $domain = Domain::where('public_id', $data['domain_id'])->firstOrFail();
        [$mailbox, $password] = $this->mailboxes->create($request->user(), $domain, $data['local_part'], $data['type'], $data['forward_to'] ?? null);

        return ApiResponse::ok(array_filter([
            'mailbox' => new MailboxResource($mailbox),
            'password' => $password, // shown once; never stored by the platform
            'connection' => $mailbox->type === 'mailbox' ? app(MailProviderManager::class)->for($mailbox->mailDomain->provider)->connectionDetails($mailbox) : null,
        ]), 201);
    }

    public function mailbox(Request $request, Mailbox $mailbox): JsonResponse
    {
        $this->authorize('view', $mailbox);

        return ApiResponse::ok(new MailboxResource($mailbox));
    }

    public function resetPassword(Request $request, Mailbox $mailbox): JsonResponse
    {
        $this->authorize('update', $mailbox);

        return ApiResponse::ok(['password' => $this->mailboxes->resetPassword($request->user(), $mailbox)]);
    }

    public function deleteMailbox(Request $request, Mailbox $mailbox): JsonResponse
    {
        $this->authorize('delete', $mailbox);
        $this->mailboxes->delete($request->user(), $mailbox);

        return ApiResponse::ok(['id' => $mailbox->public_id, 'status' => 'deleting'], 202);
    }
}
