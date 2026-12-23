<?php

namespace App\Modules\SalonCommission\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** M42.04 A month whose commission was closed. Written only by Support\Months. Added by hand (batch 26). */
class CommissionMonth extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    protected $table = 'salon_commission_months';

    protected $guarded = ['*'];

    public const CLOSED = 'closed';

    public const OPENED = 'opened';

    protected function casts(): array
    {
        return ['opened_at' => 'datetime'];
    }

    public function sheets(): HasMany
    {
        return $this->hasMany(CommissionSheet::class, 'month_id')->withoutGlobalScope('business')->orderBy('name');
    }

    public function scopeClosed(Builder $query): Builder
    {
        return $query->where('state', self::CLOSED);
    }

    public function closer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'closed_by');
    }

    public function auditType(): string
    {
        return 'salon_commission_month';
    }

    public function auditLabel(): string
    {
        return (string) $this->month;
    }
}
