<?php

namespace App\Services\Cloudflare;

use App\Exceptions\ProviderException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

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

    private function send(string $method, string $path, array|object $data = []): array
    {
        try {
            /** @var Response $response */
            $response = $this->http()->{$method}($path, $data);
        } catch (ConnectionException $e) {
            throw new ProviderException('cloudflare', 'Could not reach Cloudflare. The operation will be retried.', true, null, $e);
        }

        return $this->handle($response, $path);
    }

    private function handle(Response $response, string $path): array
    {
        $json = $response->json() ?? [];
        if ($response->successful() && ($json['success'] ?? false)) {
            return $json;
        }

        $status = $response->status();
        $errors = collect($json['errors'] ?? [])->map(fn ($e) => ($e['code'] ?? '').': '.($e['message'] ?? ''))->implode('; ');
        Log::warning('Cloudflare API error', ['path' => $path, 'status' => $status, 'errors' => $errors]);

        $isMail = str_contains($path, '/email/routing') || str_contains($path, '/workers/');
        $safe = match (true) {
            ($status === 401 || $status === 403) && $isMail => 'Cloudflare refused the mail setup: the API token needs the Email Routing Rules, Zone Settings and Workers Scripts permissions.',
            $status === 401, $status === 403 => 'Cloudflare rejected the API token or it lacks the required permission.',
            $status === 404 => 'The Cloudflare zone or record was not found.',
            $status === 429 => 'Cloudflare rate limit reached. The operation will be retried.',
            $status >= 500 => 'Cloudflare is temporarily unavailable. The operation will be retried.',
            str_contains($errors, '81053') || str_contains($errors, '81057') || str_contains($errors, '81058') => 'A conflicting DNS record already exists for this name.',
            $isMail => 'Cloudflare rejected the mail setup: '.Str::limit($errors, 160),
            default => 'Cloudflare rejected the DNS change. Check the record name and value.',
        };

        throw new ProviderException('cloudflare', $safe, $status === 429 || $status >= 500, $status, null, "Cloudflare {$status}: {$errors}");
    }

    /* ---------------------------------------------------------------- Email Routing + Worker (built-in mail) */

    /**
     * Uploads (or replaces) an ES-module Worker with plain-text and secret bindings.
     * PUT /accounts/{account_id}/workers/scripts/{script_name} (multipart: metadata + module file).
     */
    public function uploadWorker(string $accountId, string $name, string $script, array $bindings): array
    {
        $metadata = [
            'main_module' => 'worker.js',
            'compatibility_date' => '2024-09-23',
            'bindings' => $bindings,
        ];
        $path = "/accounts/{$accountId}/workers/scripts/{$name}";
        try {
            $response = $this->http()
                ->attach('metadata', json_encode($metadata, JSON_UNESCAPED_SLASHES), 'metadata.json', ['Content-Type' => 'application/json'])
                ->attach('worker.js', $script, 'worker.js', ['Content-Type' => 'application/javascript+module'])
                ->put($path);
        } catch (ConnectionException $e) {
            throw new ProviderException('cloudflare', 'Could not reach Cloudflare. The operation will be retried.', true, null, $e);
        }

        return $this->handle($response, $path)['result'] ?? [];
    }

    /** Current Email Routing settings of a zone (enabled flag and status). */
    public function getEmailRouting(string $zoneId): array
    {
        return $this->get("/zones/{$zoneId}/email/routing")['result'] ?? [];
    }

    /**
     * Turns Email Routing on for a zone; Cloudflare adds and locks its own MX and SPF records.
     * Uses POST /email/routing/dns, falling back to the older POST /email/routing/enable.
     */
    public function enableEmailRouting(string $zoneId): array
    {
        try {
            return $this->send('post', "/zones/{$zoneId}/email/routing/dns", new \stdClass)['result'] ?? [];
        } catch (ProviderException $e) {
            if (! in_array($e->httpStatus, [404, 405], true)) {
                throw $e;
            }

            return $this->send('post', "/zones/{$zoneId}/email/routing/enable", new \stdClass)['result'] ?? [];
        }
    }

    /** Sends every address of the zone (catch-all) to a Worker. */
    public function setCatchAllWorker(string $zoneId, string $workerName): array
    {
        return $this->send('put', "/zones/{$zoneId}/email/routing/rules/catch_all", [
            'name' => 'Zonely built-in mail',
            'enabled' => true,
            'matchers' => [['type' => 'all']],
            'actions' => [['type' => 'worker', 'value' => [$workerName]]],
        ])['result'] ?? [];
    }
}
