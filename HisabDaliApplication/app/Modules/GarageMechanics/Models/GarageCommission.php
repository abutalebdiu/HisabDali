<?php

namespace App\Modules\GarageMechanics\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Modules\GarageBills\Models\GarageBill;
use App\Modules\GarageJobs\Models\GarageJob;
use App\Modules\WorkWages\Models\WorkEntry;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M84.04 What one line of labour on a bill gave one mechanic; null = no rule for that day yet. Written by App\Modules\GarageMechanics\Support\Commission only. Added by hand (batch 47). */
class GarageCommission extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['bill_on' => 'date:Y-m-d', 'free' => 'boolean', 'books' => 'boolean', 'line_paisa' => 'integer', 'base_paisa' => 'integer', 'amount_paisa' => 'integer', 'back_paisa' => 'integer', 'back_base_paisa' => 'integer', 'share_from' => 'integer', 'share' => 'integer', 'share_all' => 'integer', 'gone_at' => 'immutable_datetime'];
    }

    public function scopeStanding(Builder $query): Builder
    {
        return $query->whereNull('garage_commissions.gone_at');
    }

    public function mechanic(): BelongsTo
    {
        return $this->belongsTo(GarageMechanic::class, 'mechanic_id')->withoutGlobalScope('business');
    }

    public function rule(): BelongsTo
    {
        return $this->belongsTo(GarageCommissionRule::class, 'rule_id')->withoutGlobalScope('business');
    }

    public function job(): BelongsTo
    {
        return $this->belongsTo(GarageJob::class, 'job_id')->withoutGlobalScope('business');
    }

    public function bill(): BelongsTo
    {
        return $this->belongsTo(GarageBill::class, 'bill_id')->withoutGlobalScope('business');
    }

    public function entry(): BelongsTo
    {
        return $this->belongsTo(WorkEntry::class, 'entry_id')->withoutGlobalScope('business');
    }
}
