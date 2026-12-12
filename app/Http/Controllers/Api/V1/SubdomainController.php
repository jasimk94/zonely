<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\DomainOptionResource;
use App\Http\Resources\SubdomainResource;
use App\Models\Domain;
use App\Models\Subdomain;
use App\Services\Domains\DomainEligibilityService;
use App\Services\Subdomains\SubdomainService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SubdomainController extends Controller
{
    public function __construct(private SubdomainService $service, private DomainEligibilityService $eligibility) {}

    /** Picker: only domains with Subdomain service ON and capacity for this customer. */
    public function domains(Request $request): JsonResponse
    {
        return ApiResponse::ok(DomainOptionResource::collection($this->eligibility->subdomainDomains($request->user())));
    }

    public function index(Request $request): JsonResponse
    {
        $q = Subdomain::visibleTo($request->user())->with('domain')
            ->when($request->query('status'), fn ($q, $s) => $q->where('status', $s))
            ->when($request->query('search'), fn ($q, $s) => $q->where('fqdn', 'ilike', '%'.str_replace(['%', '_'], ['\%', '\_'], $s).'%'))
            ->latest();

        return ApiResponse::ok($q->paginate(min(100, (int) $request->query('per_page', 25)))->through(fn ($s) => new SubdomainResource($s)));
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'domain_id' => 'required|string',
            'label' => 'required|string|max:63',
            'record_type' => 'nullable|in:A,AAAA,CNAME',
            'target' => 'nullable|string|max:253',
        ]);
        $domain = Domain::where('public_id', $data['domain_id'])->firstOrFail();
        $subdomain = $this->service->create($request->user(), $domain, $data['label'], $data['record_type'] ?? null, $data['target'] ?? null, $request->header('Idempotency-Key'));

        return ApiResponse::ok(new SubdomainResource($subdomain->load('domain')), 201);
    }

    public function show(Request $request, Subdomain $subdomain): JsonResponse
    {
        $this->authorize('view', $subdomain);

        return ApiResponse::ok(new SubdomainResource($subdomain->load('domain')));
    }

    public function update(Request $request, Subdomain $subdomain): JsonResponse
    {
        $this->authorize('update', $subdomain);
        $data = $request->validate(['record_type' => 'nullable|in:A,AAAA,CNAME', 'target' => 'required|string|max:253']);
        $this->service->updateTarget($request->user(), $subdomain, $data['record_type'] ?? null, $data['target']);

        return ApiResponse::ok(new SubdomainResource($subdomain->refresh()->load('domain')));
    }

    public function retry(Request $request, Subdomain $subdomain): JsonResponse
    {
        $this->authorize('update', $subdomain);
        $this->service->retry($request->user(), $subdomain);

        return ApiResponse::ok(new SubdomainResource($subdomain->refresh()->load('domain')), 202);
    }

    public function destroy(Request $request, Subdomain $subdomain): JsonResponse
    {
        $this->authorize('delete', $subdomain);
        $this->service->delete($request->user(), $subdomain);

        return ApiResponse::ok(['id' => $subdomain->public_id, 'status' => 'deleting'], 202);
    }
}
