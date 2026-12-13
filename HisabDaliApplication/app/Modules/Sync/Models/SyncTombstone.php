<?php

namespace App\Modules\Sync\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * A synced record deleted for good (FR-M25.05-06). Not business-scoped by
 * the global scope: the sync code always names the business. Added by hand.
 */
class SyncTombstone extends Model
{
    use HasUuids;

    public const UPDATED_AT = null;

    protected $table = 'sync_tombstones';

    protected $fillable = ['business_id', 'entity', 'record_id', 'module_key', 'deleted_at'];

    protected function casts(): array
    {
        return ['deleted_at' => 'datetime'];
    }
}
