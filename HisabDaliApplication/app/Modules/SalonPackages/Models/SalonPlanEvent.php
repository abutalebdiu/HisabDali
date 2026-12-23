<?php

namespace App\Modules\SalonPackages\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Models\User;
use App\Models\Voucher;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M42.03 What happened to a package or a card besides selling and using: made longer, money given back, taken as income, cancelled. Written only by Packages and Cards. Added by hand (batch 26). */
class SalonPlanEvent extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    public const LONGER = 'longer';

    public const BACK = 'back';

    public const INCOME = 'income';

    public const CANCELLED = 'cancelled';

    protected $table = 'salon_plan_events';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['day' => 'date:Y-m-d', 'was_on' => 'date:Y-m-d', 'ends_on' => 'date:Y-m-d', 'worth_paisa' => 'integer', 'back_paisa' => 'integer', 'lines' => 'array', 'undone_at' => 'datetime'];
    }

    public function package(): BelongsTo
    {
        return $this->belongsTo(SalonPackage::class, 'package_id')->withoutGlobalScope('business');
    }

    public function card(): BelongsTo
    {
        return $this->belongsTo(SalonCard::class, 'card_id')->withoutGlobalScope('business');
    }

    public function voucher(): BelongsTo
    {
        return $this->belongsTo(Voucher::class)->withoutGlobalScope('business');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
