<?php

namespace App\Modules\Sync\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * M25.03 / FR-ID-04 One web Idempotency-Key and the answer given to it
 * (table idempotency_keys). Added by hand. Written only by
 * App\Modules\Sync\Middleware\IdempotentRequest.
 */
class IdempotencyKey extends Model
{
    use HasUuids;

    protected $table = 'idempotency_keys';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'status_code' => 'integer',
            'response' => 'array',
            'expires_at' => 'datetime',
        ];
    }
}
