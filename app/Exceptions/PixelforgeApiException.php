<?php

namespace App\Exceptions;

use RuntimeException;

class PixelforgeApiException extends RuntimeException
{
    /**
     * @param  array<string, list<string>>  $validationErrors
     */
    public function __construct(
        string $message,
        public readonly int $statusCode,
        public readonly string $errorCode,
        public readonly string $errorType = 'api_error',
        public readonly ?string $param = null,
        public readonly array $validationErrors = [],
        public readonly ?int $retryAfterSeconds = null,
    ) {
        parent::__construct($message, $statusCode);
    }

    public function isRetryable(): bool
    {
        return in_array($this->errorCode, [
            'rate_limit_exceeded',
            'concurrency_limit_exceeded',
            'overloaded',
        ], true) || in_array($this->statusCode, [429, 503], true);
    }

    public function isClientRejection(): bool
    {
        return in_array($this->errorCode, [
            'content_policy_violation',
            'validation_failed',
            'idempotency_key_reused',
        ], true) || in_array($this->statusCode, [400, 422], true);
    }
}
