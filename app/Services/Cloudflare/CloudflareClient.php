<?php

namespace App\Services\Cloudflare;

use App\Exceptions\ProviderException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Thin Cloudflare API v4 client using a scoped API token (never a global API key).
 * Errors are converted to ProviderException with a display-safe message.
 */
class CloudflareClient
{
    public function __construct(private string $apiToken, private ?string $accountId = null) {}

    /** Verify the token is valid and active. */
    public function verifyToken(): array
    {
        $path = $this->accountId ? "/accounts/{$this->accountId}/tokens/verify" : '/user/tokens/verify';

        return $this->get($path)['result'] ?? [];
    }

    /** @return array<int, array> all zones visible to the token */
    public function listZones(): array
    {
        $zones = [];
        $page = 1;
        do {
            $query = ['page' => $page, 'per_page' => 50];
            if ($this->accountId) {
                $query['account.id'] = $this->accountId;
            }
            $res = $this->get('/zones', $query);
            $zones = array_merge($zones, $res['result'] ?? []);
            $totalPages = $res['result_info']['total_pages'] ?? 1;
            $page++;
        } while ($page <= $totalPages && $page <= 100);

        return $zones;
    }

    public function getZone(string $zoneId): array
    {
        return $this->get("/zones/{$zoneId}")['result'];
    }

    public function listDnsRecords(string $zoneId, array $filters = []): array
    {
        $records = [];
        $page = 1;
        do {
            $res = $this->get("/zones/{$zoneId}/dns_records", array_merge($filters, ['page' => $page, 'per_page' => 100]));
            $records = array_merge($records, $res['result'] ?? []);
            $totalPages = $res['result_info']['total_pages'] ?? 1;
            $page++;
        } while ($page <= $totalPages && $page <= 50);

        return $records;
    }

    public function getDnsRecord(string $zoneId, string $recordId): array
    {
        return $this->get("/zones/{$zoneId}/dns_records/{$recordId}")['result'];
    }

    public function createDnsRecord(string $zoneId, array $payload): array
    {
        return $this->send('post', "/zones/{$zoneId}/dns_records", $payload)['result'];
    }

    public function updateDnsRecord(string $zoneId, string $recordId, array $payload): array
    {
        return $this->send('put', "/zones/{$zoneId}/dns_records/{$recordId}", $payload)['result'];
    }

    public function deleteDnsRecord(string $zoneId, string $recordId): void
    {
        $this->send('delete', "/zones/{$zoneId}/dns_records/{$recordId}");
    }

    private function http(): PendingRequest
    {
        return Http::baseUrl(rtrim(config('services.cloudflare.base_url'), '/'))
            ->withToken($this->apiToken)
            ->acceptJson()
            ->timeout((int) config('services.cloudflare.timeout', 20))
            ->retry(2, 500, fn ($e) => $e instanceof ConnectionException, throw: false);
    }

    private function get(string $path, array $query = []): array
    {
        return $this->send('get', $path, $query);
    }

    private function send(string $method, string $path, array $data = []): array
    {
        try {
            /** @var Response $response */
            $response = $this->http()->{$method}($path, $data);
        } catch (ConnectionException $e) {
            throw new ProviderException('cloudflare', 'Could not reach Cloudflare. The operation will be retried.', true, null, $e);
        }

        $json = $response->json() ?? [];
        if ($response->successful() && ($json['success'] ?? false)) {
            return $json;
        }

        $status = $response->status();
        $errors = collect($json['errors'] ?? [])->map(fn ($e) => ($e['code'] ?? '').': '.($e['message'] ?? ''))->implode('; ');
        Log::warning('Cloudflare API error', ['path' => $path, 'status' => $status, 'errors' => $errors]);

        $safe = match (true) {
            $status === 401, $status === 403 => 'Cloudflare rejected the API token or it lacks the required permission.',
            $status === 404 => 'The Cloudflare zone or record was not found.',
            $status === 429 => 'Cloudflare rate limit reached. The operation will be retried.',
            $status >= 500 => 'Cloudflare is temporarily unavailable. The operation will be retried.',
            str_contains($errors, '81053') || str_contains($errors, '81057') || str_contains($errors, '81058') => 'A conflicting DNS record already exists for this name.',
            default => 'Cloudflare rejected the DNS change. Check the record name and value.',
        };

        throw new ProviderException('cloudflare', $safe, $status === 429 || $status >= 500, $status, null, "Cloudflare {$status}: {$errors}");
    }
}
