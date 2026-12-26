<?php

namespace App\Modules\SalePlans\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Models\Voucher;
use App\Modules\Parties\Models\Party;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** M63.05 The instalments of one sale. Written by Support\SalePlans only; money is read by Support\PlanMoney. Added by hand (batch 38). */
class SalePlan extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    public const ACTIVE = 'active';

    public const DONE = 'done';

    public const ENDED = 'ended';

    protected $table = 'sale_plans';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['before_paisa' => 'integer', 'remind_days' => 'integer'];
    }

    public function sale(): BelongsTo
    {
        return $this->belongsTo(Voucher::class, 'voucher_id')->withoutGlobalScope('business');
    }

    public function party(): BelongsTo
    {
        return $this->belongsTo(Party::class)->withoutGlobalScope('business');
    }

    public function guarantor(): BelongsTo
    {
        return $this->belongsTo(Party::class, 'guarantor_id')->withoutGlobalScope('business');
    }

    public function rows(): HasMany
    {
        return $this->hasMany(SalePlanRow::class, 'plan_id')->withoutGlobalScope('business')->orderBy('no');
    }

    public function changes(): HasMany
    {
        return $this->hasMany(SalePlanChange::class, 'plan_id')->withoutGlobalScope('business')->orderByDesc('created_at');
    }

    public function auditType(): string
    {
        return 'sale_plan';
    }

    /** Never whose. */
    public function auditLabel(): string
    {
        return (string) $this->sale?->number;
    }
}
