<?php

namespace App\Modules\Livestock\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Models\Operation;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * M30.02 One batch of a group (operation flock) or one cycle of a pond
 * (operation fish_cycle). Title, code, days and state are the operation's.
 * Written only by Batches. Added by hand (batch 25).
 */
class LivestockBatch extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    protected $table = 'livestock_batches';

    protected $guarded = ['*'];

    protected $hidden = ['form_key'];

    public function unit(): BelongsTo
    {
        return $this->belongsTo(LivestockUnit::class, 'livestock_unit_id')->withoutGlobalScope('business');
    }

    public function operation(): BelongsTo
    {
        return $this->belongsTo(Operation::class)->withoutGlobalScope('business');
    }

    public function kinds(): HasMany
    {
        return $this->hasMany(LivestockBatchKind::class)->withoutGlobalScope('business')->orderBy('sort')->orderBy('created_at');
    }

    /** What a poultry farm (M57) knows of it; empty elsewhere. */
    public function flock(): HasOne
    {
        return $this->hasOne(\App\Modules\PoultryFlocks\Models\PoultryFlock::class)->withoutGlobalScope('business');
    }

    /** What a fish farm (M85.02, batch 47) knows of a cycle; empty elsewhere. */
    public function cycle(): HasOne
    {
        return $this->hasOne(\App\Modules\FishCycles\Models\FishCycle::class)->withoutGlobalScope('business');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** Batches whose operation still runs. */
    public function scopeRunning(Builder $query): Builder
    {
        return $query->whereIn('livestock_batches.operation_id', Operation::query()->withoutGlobalScope('business')->where('status', 'active')->select('id'));
    }

    /** Needs operation. */
    public function isRunning(): bool
    {
        return $this->operation?->status === 'active';
    }

    /** Read again from the database: it may have been finished since the page was opened. */
    public function runsNow(): bool
    {
        return $this->setRelation('operation', Operation::query()->withoutGlobalScope('business')->findOrFail($this->operation_id))->isRunning();
    }

    /** "ব্রয়লার ডিসেম্বর · FB-26-…". Needs operation. */
    public function label(): string
    {
        return $this->operation->title.' · '.$this->operation->code;
    }

    /** Age in days on a day, or null when it is not known. Needs operation. */
    public function ageOn(string $day): ?int
    {
        return $this->age_days === null ? null : (int) $this->age_days + max(0, (int) $this->operation->starts_on->startOfDay()->diffInDays(\Carbon\CarbonImmutable::parse($day)));
    }

    public function auditType(): string
    {
        return 'livestock_batch';
    }

    public function auditLabel(): string
    {
        return $this->label();
    }
}
