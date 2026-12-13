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
        try {
            return $this->get('/user/tokens/verify')['result'] ?? [];
        } catch (ProviderException $e) {
            // Account-owned tokens are verified on the account endpoint instead.
            if ($this->accountId && in_array($e->httpStatus, [401, 403, 404], true)) {
                return $this->get("/accounts/{$this->accountId}/tokens/verify")['result'] ?? [];
            }
            throw $e;
        }
    }

    /** Same token, without restricting lists to one account (a token may cover several accounts). */
    public function forAllAccounts(): static
    {
        return new static($this->apiToken);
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

    /** The zone with exactly this name, or null. */
    public function findZoneByName(string $name): ?array
    {
        $query = ['name' => $name, 'per_page' => 5];
        if ($this->accountId) {
            $query['account.id'] = $this->accountId;
        }

        return $this->get('/zones', $query)['result'][0] ?? null;
    }

    /** First account the token can see (used when no zone exists yet to learn the account id). */
    public function firstAccountId(): ?string
    {
        return $this->get('/accounts', ['per_page' => 5])['result'][0]['id'] ?? null;
    }

    /**
     * Adds a domain to the Cloudflare account (full setup). Cloudflare assigns two nameservers that the
     * domain owner must set at the registrar; the zone stays "pending" until that is done.
     * Needs the token permission Zone → Zone → Edit.
     */
    public function createZone(string $accountId, string $name): array
    {
        return $this->send('post', '/zones', ['name' => $name, 'account' => ['id' => $accountId], 'type' => 'full'])['result'];
    }

    /** Removes a zone (and all its DNS records) from Cloudflare. Needs Zone → Zone → Edit. */
    public function deleteZone(string $zoneId): void
    {
        $this->send('delete', "/zones/{$zoneId}");
    }

    /** Asks Cloudflare to re-check the nameservers of a pending zone now (rate limited by Cloudflare). */
    public function recheckNameservers(string $zoneId): void
    {
        $this->send('put', "/zones/{$zoneId}/activation_check", new \stdClass);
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

        $isMail = str_contains($path, '/email/routing') || str_contains($path, '/workers/') || str_contains($path, '/storage/kv/');
        $isZone = $path === '/zones' || preg_match('#^/zones/[^/]+(/activation_check)?$#', $path) === 1 || $path === '/accounts';
        $needs = self::permissionFor($path);
        $safe = match (true) {
            ($status === 401 || $status === 403) && $needs !== null => 'Cloudflare refused: the API token is missing the permission “'.$needs.'”'.(str_starts_with($needs, 'Account') ? ' (and Account Resources must include your account)' : ' for this zone').'. Edit the token in Cloudflare (My Profile → API Tokens), add it, then click “Retry”. Admin → Cloudflare → “Check permissions” shows what is missing.',
            ($status === 401 || $status === 403) && $isMail => 'Cloudflare refused the mail setup: the API token needs the Email Routing Rules, Zone Settings, Workers Scripts and Workers KV Storage permissions.',
            ($status === 401 || $status === 403) && $isZone => 'Cloudflare refused: to add or delete domains the API token needs the Zone → Zone → Edit permission (and Account read access).',
            $status === 401, $status === 403 => 'Cloudflare rejected the API token or it lacks the required permission.',
            str_contains($errors, '1061') => 'This domain already exists in a Cloudflare account.',
            str_contains($errors, '1097') || str_contains($errors, '1099') => 'Cloudflare does not accept this domain name (it must be a registered domain such as example.com).',
            $status === 404 => 'The Cloudflare zone or record was not found.',
            $status === 429 => 'Cloudflare rate limit reached. The operation will be retried.',
            $status >= 500 => 'Cloudflare is temporarily unavailable. The operation will be retried.',
            str_contains($errors, '81053') || str_contains($errors, '81057') || str_contains($errors, '81058') => 'A conflicting DNS record already exists for this name.',
            $isMail => 'Cloudflare rejected the mail setup: '.Str::limit($errors, 160),
            $isZone => 'Cloudflare rejected the request: '.Str::limit($errors, 160),
            default => 'Cloudflare rejected the DNS change. Check the record name and value.',
        };

        throw new ProviderException('cloudflare', $safe, $status === 429 || $status >= 500, $status, null, "Cloudflare {$status}: {$errors}");
    }

    /** The token permission an API path needs to be changed, as shown in the Cloudflare dashboard. */
    public static function permissionFor(string $path): ?string
    {
        return match (true) {
            str_contains($path, '/dns_records') => 'Zone → DNS → Edit',
            str_contains($path, '/email/routing/rules') => 'Zone → Email Routing Rules → Edit',
            str_contains($path, '/email/routing') => 'Zone → Zone Settings → Edit',
            str_contains($path, '/workers/scripts') => 'Account → Workers Scripts → Edit',
            str_contains($path, '/storage/kv') => 'Account → Workers KV Storage → Edit',
            $path === '/zones' || str_contains($path, '/activation_check') || preg_match('#^/zones/[^/]+$#', $path) === 1 => 'Zone → Zone → Edit',
            default => null,
        };
    }

    /**
     * Reads one endpoint per permission so the admin can see which permissions the token lacks.
     * Read access is a good sign but Cloudflare only proves "Edit" when a change is made.
     *
     * @return list<array{permission:string,ok:bool,detail:string}>
     */
    public function checkPermissions(?string $zoneId, ?string $zoneName = null): array
    {
        $fail = fn (string $permission, ProviderException $e) => ['permission' => $permission, 'ok' => false,
            'detail' => (in_array($e->httpStatus, [401, 403], true) ? 'Missing — ' : '').$e->getMessage()];
        $probe = function (string $permission, string $path) use ($fail) {
            try {
                $this->get($path);

                return ['permission' => $permission, 'ok' => true, 'detail' => 'Allowed (read)'];
            } catch (ProviderException $e) {
                return $fail($permission, $e);
            }
        };
        try {
            $verify = $this->verifyToken();
            $out = [['permission' => 'Token', 'ok' => ($verify['status'] ?? null) === 'active', 'detail' => 'Status: '.($verify['status'] ?? 'unknown')]];
        } catch (ProviderException $e) {
            $out = [$fail('Token', $e)];
        }
        $out[] = $probe('Zone → Zone (read)', '/zones');
        if ($zoneId) {
            $out[] = $probe('Zone → Zone (this zone)', "/zones/{$zoneId}");
            // Real write test: create and remove a clearly named TXT record.
            try {
                $rec = $this->createDnsRecord($zoneId, ['type' => 'TXT', 'name' => '_zonely-permission-test'.($zoneName ? '.'.$zoneName : ''), 'content' => 'zonely permission test, safe to delete', 'ttl' => 60, 'comment' => 'zonely permission test']);
                if (! empty($rec['id'])) {
                    $this->deleteDnsRecord($zoneId, $rec['id']);
                }
                $out[] = ['permission' => 'Zone → DNS → Edit', 'ok' => true, 'detail' => 'Allowed: a test TXT record was created and removed'];
            } catch (ProviderException $e) {
                $out[] = $fail('Zone → DNS → Edit', $e);
            }
            $out[] = $probe('Zone → Zone Settings (Email Routing)', "/zones/{$zoneId}/email/routing");
            $out[] = $probe('Zone → Email Routing Rules', "/zones/{$zoneId}/email/routing/rules");
        }
        if ($this->accountId) {
            $out[] = $probe('Account → Workers Scripts', "/accounts/{$this->accountId}/workers/scripts");
            $out[] = $probe('Account → Workers KV Storage', "/accounts/{$this->accountId}/storage/kv/namespaces");
        } else {
            $out[] = ['permission' => 'Account access', 'ok' => false, 'detail' => 'Account id not known yet: add your account under Account Resources, then sync.'];
        }

        return $out;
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

    /** The zone's catch-all Email Routing rule. */
    public function getCatchAll(string $zoneId): array
    {
        return $this->get("/zones/{$zoneId}/email/routing/rules/catch_all")['result'] ?? [];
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

    /** DNS records Cloudflare requires for Email Routing on a zone (MX, SPF), with their live status. */
    public function emailRoutingDns(string $zoneId): array
    {
        $result = $this->get("/zones/{$zoneId}/email/routing/dns")['result'] ?? [];

        return isset($result['record']) ? (array) $result['record'] : (array) $result;
    }

    /* ---------------------------------------------------------------- Workers KV (inbound mail queue) */

    /** Id of the account's KV namespace with this title, created when missing. */
    public function ensureKvNamespace(string $accountId, string $title): string
    {
        $path = "/accounts/{$accountId}/storage/kv/namespaces";
        foreach ($this->get($path, ['per_page' => 100])['result'] ?? [] as $ns) {
            if (($ns['title'] ?? null) === $title) {
                return $ns['id'];
            }
        }

        return $this->send('post', $path, ['title' => $title])['result']['id'];
    }

    /** @return list<array{name:string,metadata?:array}> */
    public function listKvKeys(string $accountId, string $namespaceId, string $prefix = '', int $limit = 100): array
    {
        return $this->get("/accounts/{$accountId}/storage/kv/namespaces/{$namespaceId}/keys", ['prefix' => $prefix, 'limit' => max(10, $limit)])['result'] ?? [];
    }

    /** Raw value bytes, or null when the key no longer exists. */
    public function getKvValue(string $accountId, string $namespaceId, string $key): ?string
    {
        $path = "/accounts/{$accountId}/storage/kv/namespaces/{$namespaceId}/values/".rawurlencode($key);
        try {
            $response = $this->http()->accept('*/*')->get($path);
        } catch (ConnectionException $e) {
            throw new ProviderException('cloudflare', 'Could not reach Cloudflare. The operation will be retried.', true, null, $e);
        }
        if ($response->status() === 404) {
            return null;
        }
        if (! $response->successful()) {
            $this->handle($response, $path);
        }

        return $response->body();
    }

    public function deleteKvValue(string $accountId, string $namespaceId, string $key): void
    {
        $this->send('delete', "/accounts/{$accountId}/storage/kv/namespaces/{$namespaceId}/values/".rawurlencode($key));
    }
}
