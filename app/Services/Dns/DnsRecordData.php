<?php

namespace App\Services\Dns;

/** Provider-neutral DNS record value object. `name` is always a fully-qualified name. */
final class DnsRecordData
{
    public function __construct(
        public readonly string $type,
        public readonly string $name,
        public readonly string $content,
        public readonly int $ttl = 1,
        public readonly bool $proxied = false,
        public readonly ?int $priority = null,
        public readonly ?string $id = null,
        public readonly ?string $comment = null,
    ) {}

    public static function fromArray(array $a): self
    {
        return new self(
            strtoupper($a['type']),
            strtolower(rtrim($a['name'], '.')),
            (string) $a['content'],
            (int) ($a['ttl'] ?? 1),
            (bool) ($a['proxied'] ?? false),
            isset($a['priority']) ? (int) $a['priority'] : null,
            $a['id'] ?? null,
            $a['comment'] ?? null,
        );
    }

    public function toArray(): array
    {
        return array_filter([
            'id' => $this->id,
            'type' => $this->type,
            'name' => $this->name,
            'content' => $this->content,
            'ttl' => $this->ttl,
            'proxied' => $this->proxied,
            'priority' => $this->priority,
            'comment' => $this->comment,
        ], fn ($v) => $v !== null);
    }
}
