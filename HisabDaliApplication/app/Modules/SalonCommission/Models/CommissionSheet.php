<?php

namespace App\Modules\SalonCommission\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Models\Voucher;
use App\Modules\SalonServices\Models\SalonStaff;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** M42.04 What one person has of a closed month. Written only by Support\Months. Added by hand (batch 26). */
class CommissionSheet extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    protected $table = 'salon_commission_sheets';

    protected $guarded = ['*'];

    /** Owed by a voucher of its own. */
    public const HERE = 'here';

    /** Goes with the pay of the month (M79.05). */
    public const SALARY = 'salary';

    protected function casts(): array
    {
        return ['services_paisa' => 'integer', 'goods_paisa' => 'integer', 'back_paisa' => 'integer', 'changes_paisa' => 'integer', 'carried_paisa' => 'integer', 'total_paisa' => 'integer'];
    }

    public function lines(): HasMany
    {
        return $this->hasMany(CommissionLine::class, 'sheet_id')->withoutGlobalScope('business')->orderBy('day')->orderBy('created_at')->orderBy('id');
    }

    public function monthRow(): BelongsTo
    {
        return $this->belongsTo(CommissionMonth::class, 'month_id')->withoutGlobalScope('business');
    }

    public function staff(): BelongsTo
    {
        return $this->belongsTo(SalonStaff::class, 'staff_id')->withoutGlobalScope('business');
    }

    public function voucher(): BelongsTo
    {
        return $this->belongsTo(Voucher::class)->withoutGlobalScope('business');
    }
}
