<?php

namespace App\Services\Audit;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;

class AuditLogger
{
    private const REDACT = ['password', 'api_token', 'token', 'secret', 'app_secret', 'credentials', 'two_factor_secret'];

    public function log(string $action, ?Model $target = null, array $metadata = [], ?User $actor = null): AuditLog
    {
        $actor ??= auth()->user();
        $request = app()->runningInConsole() && ! app()->runningUnitTests() ? null : request();

        return AuditLog::create([
            'actor_id' => $actor?->id,
            'tenant_id' => $actor?->tenant_id ?? ($target?->tenant_id ?? null),
            'action' => $action,
            'target_type' => $target ? class_basename($target) : null,
            'target_id' => $target?->getKey(),
            'metadata' => $this->redact($metadata),
            'ip_address' => $request?->ip(),
            'user_agent' => $request ? substr((string) $request->userAgent(), 0, 250) : null,
        ]);
    }

    private function redact(array $data): array
    {
        foreach ($data as $key => $value) {
            if (is_array($value)) {
                $data[$key] = $this->redact($value);
            } elseif (is_string($key) && in_array(strtolower($key), self::REDACT, true)) {
                $data[$key] = '[redacted]';
            }
        }

        return Arr::where($data, fn ($v) => true);
    }
}
