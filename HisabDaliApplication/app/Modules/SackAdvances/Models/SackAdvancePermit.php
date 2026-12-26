<?php

namespace App\Modules\SackAdvances\Models;

use App\Models\Business;
use App\Models\User;
use App\Modules\Parties\Models\Party;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * M61.04 A paper that opens advances against sacks: of the whole platform (no
 * business) or of one lender for one storage. Not bound to the business open
 * in the panel, since admins write it. Support\AdvancePermits is the only
 * writer. Added by hand (batch 37).
 */
class SackAdvancePermit extends Model
{
    use HasUuids;

    public const OPINION = 'opinion';

    /** What a lender can be. */
    public const KINDS = ['bank', 'mfi', 'other'];

    protected $table = 'sack_advance_permits';

    protected $fillable = [];

    protected function casts(): array
    {
        return ['issued_on' => 'date:Y-m-d', 'valid_until' => 'date:Y-m-d', 'shut_at' => 'datetime'];
    }

    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    public function lender(): BelongsTo
    {
        return $this->belongsTo(Party::class, 'lender_party_id')->withoutGlobalScope('business');
    }

    public function opener(): BelongsTo
    {
        return $this->belongsTo(User::class, 'opened_by');
    }

    public function shutter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'shut_by');
    }

    /** Not shut by an admin; its last day may still be over (counts()). */
    public function scopeNotShut(Builder $query): Builder
    {
        return $query->whereNull('shut_at');
    }

    public function counts(string $day): bool
    {
        return $this->shut_at === null && $this->issued_on->toDateString() <= $day && ($this->valid_until === null || $this->valid_until->toDateString() >= $day);
    }

    /** shut, ended or open, on a day. */
    public function state(string $day): string
    {
        return match (true) {
            $this->shut_at !== null => 'shut',
            $this->counts($day) => 'open',
            default => 'ended',
        };
    }

    public function kindLabel(?string $locale = null): string
    {
        return (string) __('sack_advance_permits.kinds.'.$this->kind, [], $locale);
    }
}
