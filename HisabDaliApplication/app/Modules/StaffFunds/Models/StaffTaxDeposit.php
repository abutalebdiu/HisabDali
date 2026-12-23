<?php

namespace App\Modules\StaffFunds\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Models\User;
use App\Models\Voucher;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M79.10 Kept tax handed over to the government, by challan. Written only by TaxDeposits. Added by hand (batch 26). */
class StaffTaxDeposit extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    protected $table = 'staff_tax_deposits';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['amount_paisa' => 'integer', 'challan_on' => 'date:Y-m-d', 'undone_at' => 'datetime'];
    }

    public function voucher(): BelongsTo
    {
        return $this->belongsTo(Voucher::class)->withoutGlobalScope('business');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function scopeStanding(Builder $query): Builder
    {
        return $query->whereNull('undone_at');
    }
}
