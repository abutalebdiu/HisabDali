<?php

namespace App\Modules\Sync\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * M25.02 A change the server could not take because of its own fault
 * (SERVER_ERROR), counted per change (table sync_failures). Added by hand.
 * Shown on the "মেলাতে হবে" page, tab "আটকে আছে", with its support code.
 */
class SyncFailure extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    public const OPEN = 'open';

    /** The same change went through later. */
    public const APPLIED = 'applied';

    /** Someone with the page marked it "দেখা হয়েছে". */
    public const SEEN = 'seen';

    protected $table = 'sync_failures';

    protected $guarded = ['id'];

    protected $attributes = [
        'error_code' => 'SERVER_ERROR',
        'attempts' => 1,
        'stuck' => false,
        'status' => self::OPEN,
    ];

    protected function casts(): array
    {
        return [
            'attempts' => 'integer',
            'stuck' => 'boolean',
            'first_failed_at' => 'datetime',
            'last_failed_at' => 'datetime',
            'seen_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function scopeOpen(Builder $query): Builder
    {
        return $query->where('status', self::OPEN);
    }

    /** Support code shown to the person and to support: first 8 characters of the change's UUID and the last trace id (FR-M25.02-05). */
    public function supportCode(): string
    {
        return strtoupper(substr(str_replace('-', '', (string) $this->client_uuid), 0, 8)).'-'.strtoupper((string) $this->trace_id);
    }
}
