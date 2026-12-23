<?php

namespace App\Modules\SalonCommission\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Models\Voucher;
use App\Modules\SalonServices\Models\SalonStaff;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M42.04 Commission given to somebody; it stands while its voucher does. Written only by Support\Payments. Added by hand (batch 26). */
class CommissionPayment extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    protected $table = 'salon_commission_payments';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['amount_paisa' => 'integer', 'paid_on' => 'date:Y-m-d'];
    }

    /** The voucher was not taken back, here or on the page of vouchers. */
    public function scopeStanding(Builder $query): Builder
    {
        return $query->whereIn('voucher_id', Voucher::query()->withoutGlobalScope('business')->where('voucher_type', 'salon_commission_paid')->where('status', Voucher::POSTED)->select('id'));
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
