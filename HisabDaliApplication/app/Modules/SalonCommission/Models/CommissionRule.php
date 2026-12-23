<?php

namespace App\Modules\SalonCommission\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Models\User;
use App\Modules\SalonServices\Models\SalonService;
use App\Modules\SalonServices\Models\SalonStaff;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M42.04 Who gets what for which service, from a day on. Written only by Support\Rules. Added by hand (batch 26). */
class CommissionRule extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    protected $table = 'salon_commission_rules';

    protected $guarded = ['*'];

    public const SCOPES = ['service', 'kind', 'all', 'goods'];

    public const WAYS = ['percent', 'fixed'];

    protected function casts(): array
    {
        return ['starts_on' => 'date:Y-m-d', 'value' => 'integer', 'taken_back_at' => 'datetime'];
    }

    public function scopeStanding(Builder $query): Builder
    {
        return $query->whereNull('taken_back_at');
    }

    public function service(): BelongsTo
    {
        return $this->belongsTo(SalonService::class, 'service_id')->withoutGlobalScope('business');
    }

    public function staff(): BelongsTo
    {
        return $this->belongsTo(SalonStaff::class, 'staff_id')->withoutGlobalScope('business');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** The same thing for the same person; the latest start of one key counts. */
    public function key(): string
    {
        return $this->scope.'|'.($this->service_id ?? $this->kind ?? '').'|'.($this->staff_id ?? '');
    }

    public function auditType(): string
    {
        return 'salon_commission_rule';
    }

    public function auditLabel(): string
    {
        return $this->starts_on->toDateString();
    }
}
