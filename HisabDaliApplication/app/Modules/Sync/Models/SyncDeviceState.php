<?php

namespace App\Modules\Sync\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Models\User;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Where one phone of one member stands with one business (M25.05, M25.02).
 * The sync code reads it with withoutGlobalScope('business') and names the
 * business itself. Added by hand.
 */
class SyncDeviceState extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    /** device_uuid of requests that send no device id (the web panel). */
    public const WEB = 'web';

    protected $table = 'sync_device_states';

    protected $fillable = ['business_id', 'user_id', 'device_uuid', 'platform', 'app_build'];

    protected $attributes = [
        'last_push_counts' => '{}',
        'last_config' => '{}',
    ];

    protected function casts(): array
    {
        return [
            'app_build' => 'integer',
            'pending_ops' => 'integer',
            'last_pull_at' => 'datetime',
            'last_full_pull_at' => 'datetime',
            'last_push_at' => 'datetime',
            'last_push_counts' => 'array',
            'last_config' => 'array',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
