<?php

namespace App\Modules\Sync\Models;

use App\Models\Business;
use App\Models\User;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * M25.03 One stored answer to a phone's change (table sync_receipts; the
 * SRS's sync_op_results). Added by hand. Written and read only through
 * App\Modules\Sync\Support\Idempotency; no business scope, because the sync
 * code always names the business itself.
 */
class SyncReceipt extends Model
{
    use HasUuids;

    protected $table = 'sync_receipts';

    protected $guarded = ['id'];

    protected $attributes = [
        'flags' => '[]',
        'noop' => false,
        'is_final' => true,
    ];

    protected function casts(): array
    {
        return [
            'version' => 'integer',
            'flags' => 'array',
            'merged_fields' => 'array',
            'conflict' => 'array',
            'noop' => 'boolean',
            'is_final' => 'boolean',
            'result' => 'array',
            'client_time' => 'datetime',
        ];
    }

    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
