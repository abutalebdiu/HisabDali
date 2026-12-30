<?php

namespace App\Modules\FishPonds\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Models\Schedule;
use App\Modules\Parties\Models\Party;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** M85.01 The lease of one or several ponds. Written only by Support\Leases. Added by hand (batch 47). */
class FishLease extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    public const RUNNING = 'running';

    public const RETURNED = 'returned';

    public const RENEWED = 'renewed';

    public const CANCELLED = 'cancelled';

    protected $table = 'fish_leases';

    protected $guarded = ['*'];

    protected $hidden = ['form_key'];

    protected function casts(): array
    {
        return ['from_on' => 'date:Y-m-d', 'to_on' => 'date:Y-m-d', 'first_due_on' => 'date:Y-m-d', 'ended_on' => 'date:Y-m-d', 'end_told_on' => 'date:Y-m-d', 'amount_paisa' => 'integer', 'remind_days' => 'integer'];
    }

    public function party(): BelongsTo
    {
        return $this->belongsTo(Party::class)->withoutGlobalScope('business');
    }

    public function ponds(): HasMany
    {
        return $this->hasMany(FishLeasePond::class)->withoutGlobalScope('business')->orderBy('created_at')->orderBy('id');
    }

    public function schedule(): BelongsTo
    {
        return $this->belongsTo(Schedule::class)->withoutGlobalScope('business');
    }

    public function renewedFrom(): BelongsTo
    {
        return $this->belongsTo(self::class, 'renewed_from_id')->withoutGlobalScope('business');
    }

    public function scopeRunning(Builder $query): Builder
    {
        return $query->where('state', self::RUNNING);
    }

    public function isRunning(): bool
    {
        return $this->state === self::RUNNING;
    }

    /** The last day it counts for: given back or renewed earlier, else the end of the paper; null when it is open. */
    public function lastDay(): ?string
    {
        return ($this->ended_on ?? $this->to_on)?->toDateString();
    }

    /** "উত্তর পুকুর, দক্ষিণ পুকুর". Needs ponds.unit.asset. */
    public function pondNames(): string
    {
        return $this->ponds->map(fn (FishLeasePond $p) => $p->unit->asset->name)->implode(', ');
    }

    public function auditType(): string
    {
        return 'fish_lease';
    }

    public function auditLabel(): string
    {
        return $this->loadMissing('ponds.unit.asset')->pondNames();
    }
}
