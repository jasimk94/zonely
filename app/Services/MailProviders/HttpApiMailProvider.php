<?php

namespace App\Services\MailProviders;

use App\Exceptions\ProviderException;
use App\Models\MailDomain;
use App\Models\Mailbox;
use App\Models\TempInbox;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Generic REST adapter for a managed mail host or a self-hosted stack's provisioning API.
 * Endpoint paths live in the profile settings so the adapter can be mapped onto the chosen
 * vendor; for vendors with very different APIs, add a dedicated driver implementing
 * MailProviderInterface and register it in MailProviderManager.
 *
 * settings: base_url, paths.{register_domain,mailboxes,mailbox,suspend,resume,password,usage,quota,forwardings}
 * credentials: api_token
 */
class HttpApiMailProvider extends AbstractMailProvider
{
    private const DEFAULT_PATHS = [
        'register_domain' => '/domains',
        'mailboxes' => '/mailboxes',
        'mailbox' => '/mailboxes/{id}',
        'suspend' => '/mailboxes/{id}/suspend',
        'resume' => '/mailboxes/{id}/resume',
        'password' => '/mailboxes/{id}/password',
        'usage' => '/mailboxes/{id}/usage',
        'quota' => '/mailboxes/{id}/quota',
        'forwardings' => '/forwardings',
        'forwarding' => '/forwardings/{id}',
    ];

    public function registerDomain(MailDomain $mailDomain): ?string
    {
        $res = $this->call('post', 'register_domain', [], ['domain' => $mailDomain->domain->name]);

        return (string) ($res['id'] ?? $res['domain_id'] ?? $mailDomain->domain->name);
    }

    public function createMailbox(Mailbox $mailbox, string $password): string
    {
        $res = $this->call('post', 'mailboxes', [], [
            'address' => $mailbox->address,
            'password' => $password,
            'quota_mb' => $mailbox->quota_mb,
        ]);

        return (string) ($res['id'] ?? $mailbox->address);
    }

    public function createForwarding(Mailbox $mailbox): string
    {
        $res = $this->call('post', 'forwardings', [], ['address' => $mailbox->address, 'forward_to' => $mailbox->forward_to]);

        return (string) ($res['id'] ?? $mailbox->address);
    }

    public function suspendMailbox(Mailbox $mailbox): void
    {
        $this->call('post', 'suspend', ['id' => $mailbox->provider_mailbox_id]);
    }

    public function resumeMailbox(Mailbox $mailbox): void
    {
        $this->call('post', 'resume', ['id' => $mailbox->provider_mailbox_id]);
    }

    public function deleteMailbox(Mailbox $mailbox): void
    {
        if (! $mailbox->provider_mailbox_id) {
            return;
        }
        try {
            $this->call('delete', $mailbox->type === 'forwarding' ? 'forwarding' : 'mailbox', ['id' => $mailbox->provider_mailbox_id]);
        } catch (ProviderException $e) {
            if (! $e->isNotFound()) {
                throw $e;
            }
        }
    }

    public function resetPassword(Mailbox $mailbox, string $password): void
    {
        $this->call('put', 'password', ['id' => $mailbox->provider_mailbox_id], ['password' => $password]);
    }

    public function getUsageMb(Mailbox $mailbox): int
    {
        $res = $this->call('get', 'usage', ['id' => $mailbox->provider_mailbox_id]);

        return (int) ($res['used_mb'] ?? 0);
    }

    public function setQuota(Mailbox $mailbox, int $quotaMb): void
    {
        $this->call('put', 'quota', ['id' => $mailbox->provider_mailbox_id], ['quota_mb' => $quotaMb]);
    }

    public function createTempInbox(TempInbox $inbox): void
    {
        if (! in_array('temp_mail', $this->capabilities(), true)) {
            $this->unsupported('temp_mail');
        }
    }

    private function http(): PendingRequest
    {
        $s = $this->profile->settings ?? [];
        if (empty($s['base_url'])) {
            throw new ProviderException('mail', 'The mail provider is not configured.', false);
        }

        return Http::baseUrl(rtrim($s['base_url'], '/'))
            ->withToken($this->profile->credentials['api_token'] ?? '')
            ->acceptJson()->asJson()->timeout(20);
    }

    private function call(string $method, string $pathKey, array $params = [], array $body = []): array
    {
        $path = ($this->profile->settings['paths'][$pathKey] ?? null) ?: self::DEFAULT_PATHS[$pathKey];
        foreach ($params as $k => $v) {
            $path = str_replace('{'.$k.'}', rawurlencode((string) $v), $path);
        }
        try {
            $response = $this->http()->{$method}($path, $body);
        } catch (ConnectionException $e) {
            throw new ProviderException('mail', 'The mail provider is unavailable. Please try again later.', true, null, $e);
        }
        if ($response->successful()) {
            return $response->json() ?? [];
        }
        Log::warning('Mail provider error', ['path' => $path, 'status' => $response->status()]);
        $status = $response->status();
        $safe = match (true) {
            $status === 409 => 'The address already exists at the mail provider.',
            $status === 404 => 'The mailbox was not found at the mail provider.',
            $status === 401, $status === 403 => 'The mail provider rejected our credentials.',
            $status >= 500 => 'The mail provider is unavailable. Please try again later.',
            default => 'The mail provider rejected the request.',
        };

        throw new ProviderException('mail', $safe, $status >= 500 || $status === 429, $status, null, "Mail provider {$status}");
    }
}
