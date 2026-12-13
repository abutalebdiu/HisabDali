<?php

namespace App\Modules\Help\Support;

use RuntimeException;

/**
 * M01.07 A refused feedback action in the SRS error shape (§3.0.13):
 * VALIDATION_FAILED, RATE_LIMITED, ID_CONFLICT, VERSION_CONFLICT,
 * INVALID_TRANSITION. Web pages show the message; the API answers
 * {"error": {"code", "message", "fields"}} with status().
 */
final class FeedbackError extends RuntimeException
{
    /** @param array<string, string> $fields */
    public function __construct(public readonly string $errorCode, string $message, public readonly array $fields = [])
    {
        parent::__construct($message);
    }

    public function status(): int
    {
        return match ($this->errorCode) {
            'RATE_LIMITED' => 429,
            'ID_CONFLICT', 'VERSION_CONFLICT', 'INVALID_TRANSITION' => 409,
            default => 422,
        };
    }

    /** @return array{error: array{code: string, message: string, fields: array<string, string>}} */
    public function toArray(): array
    {
        return ['error' => ['code' => $this->errorCode, 'message' => $this->getMessage(), 'fields' => $this->fields]];
    }
}
