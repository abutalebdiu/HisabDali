<?php

namespace App\Modules\FreeTime\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Models\Membership;
use App\Modules\FreeProjects\Models\FreeProject;
use App\Modules\FreeTime\Support\Minutes;
use App\Modules\Parties\Models\Party;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * M47.01 One piece of work of one person on one day, in whole minutes.
 * Written only by Support\Time and Support\Clocks. Approved or on an
 * invoice: not changed any more. Added by hand (batch 29).
 */
class FreeTime extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    protected $table = 'free_times';

    protected $guarded = ['*'];

    protected $attributes = ['billable' => true];

    protected function casts(): array
    {
        return ['on_day' => 'date:Y-m-d', 'minutes' => 'integer', 'billable' => 'boolean', 'started_at' => 'datetime', 'stopped_at' => 'datetime', 'approved_at' => 'datetime'];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(FreeProject::class, 'project_id')->withoutGlobalScope('business');
    }

    public function membership(): BelongsTo
    {
        return $this->belongsTo(Membership::class)->withoutGlobalScope('business');
    }

    public function party(): BelongsTo
    {
        return $this->belongsTo(Party::class)->withoutGlobalScope('business');
    }

    public function scopeApproved(Builder $query): Builder
    {
        return $query->whereNotNull('free_times.approved_at');
    }

    public function isApproved(): bool
    {
        return $this->approved_at !== null;
    }

    public function isBilled(): bool
    {
        return $this->invoice_id !== null;
    }

    /** May it still be changed? */
    public function isFree(): bool
    {
        return ! $this->isApproved() && ! $this->isBilled();
    }

    /** "২ ঘণ্টা ৩০ মিনিট". */
    public function long(): string
    {
        return Minutes::show($this->minutes);
    }
}
