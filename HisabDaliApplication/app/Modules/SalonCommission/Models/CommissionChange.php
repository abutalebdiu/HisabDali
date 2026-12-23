<?php

namespace App\Modules\SalonCommission\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Models\User;
use App\Modules\SalonServices\Models\SalonStaff;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M42.04 More or less by hand, with a reason, before a month is closed. Written only by Support\Months. Added by hand (batch 26). */
class CommissionChange extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    protected $table = 'salon_commission_changes';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['amount_paisa' => 'integer', 'removed_at' => 'datetime'];
    }

    public function scopeStanding(Builder $query): Builder
    {
        return $query->whereNull('removed_at');
    }

    public function staff(): BelongsTo
    {
        return $this->belongsTo(SalonStaff::class, 'staff_id')->withoutGlobalScope('business');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function auditType(): string
    {
        return 'salon_commission_change';
    }

    public function auditLabel(): string
    {
        return (string) $this->staff?->name;
    }
}
