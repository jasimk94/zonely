<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * A business-rule rejection (capability off, quota exceeded, invalid label...).
 * Rendered as a consistent JSON error for the API and a validation-style error for the web UI.
 */
class ServiceException extends RuntimeException
{
    public function __construct(
        public readonly string $errorCode,
        string $message,
        public readonly int $status = 422,
        public readonly string $field = 'general',
    ) {
        parent::__construct($message);
    }

    public static function make(string $code, string $message, string $field = 'general', int $status = 422): self
    {
        return new self($code, $message, $status, $field);
    }
}
