<?php

namespace App\Support\Sync;

use RuntimeException;

/**
 * M25.01 / FR-ID-03: a record with this client id already exists in the
 * business with a different payload. The sync API answers it with the error
 * code ID_CONFLICT (the op goes to "Not sent" on the phone).
 */
class ClientIdConflict extends RuntimeException
{
    public const CODE = 'ID_CONFLICT';

    public function __construct(public readonly string $model, public readonly string $clientId)
    {
        parent::__construct("A different {$model} already uses client id {$clientId}.");
    }

    /** The error body of the sync API (SRS Part 1 §3.0.6 error shape). @return array{code: string, message: string, client_id: string} */
    public function toError(): array
    {
        return [
            'code' => self::CODE,
            'message' => __('app_versions.id_conflict'),
            'client_id' => $this->clientId,
        ];
    }
}
