<?php

namespace App\Exceptions;

use RuntimeException;
use Throwable;

/**
 * An infrastructure provider (Cloudflare, mail host, bKash, registrar) failed.
 * `safeMessage` is suitable for display; the raw detail is only logged.
 */
class ProviderException extends RuntimeException
{
    public function __construct(
        public readonly string $provider,
        public readonly string $safeMessage,
        public readonly bool $retryable = true,
        public readonly ?int $httpStatus = null,
        ?Throwable $previous = null,
        string $detail = '',
    ) {
        parent::__construct($detail !== '' ? $detail : $safeMessage, 0, $previous);
    }

    public function isNotFound(): bool
    {
        return $this->httpStatus === 404;
    }
}
