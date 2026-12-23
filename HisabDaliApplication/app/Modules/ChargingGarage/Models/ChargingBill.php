<?php

namespace App\Modules\ChargingGarage\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Models\User;
use App\Models\Voucher;
use App\Modules\Parties\Models\Party;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M40.04 The bill of one vehicle for one month. Written only by App\Modules\ChargingGarage\Support\MonthBills (and marked undone by ChargingKeeper). Added by hand (batch 26). */
class ChargingBill extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    protected $table = 'charging_bills';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['month_on' => 'date:Y-m-d', 'nights' => 'integer', 'price_paisa' => 'integer', 'less_paisa' => 'integer', 'amount_paisa' => 'integer', 'undone_at' => 'immutable_datetime'];
    }

    public function scopeStanding(Builder $query): Builder
    {
        return $query->whereNull('charging_bills.undone_at');
    }

    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(ChargingVehicle::class, 'charging_vehicle_id')->withoutGlobalScope('business');
    }

    public function party(): BelongsTo
    {
        return $this->belongsTo(Party::class, 'party_id')->withoutGlobalScope('business');
    }

    public function voucher(): BelongsTo
    {
        return $this->belongsTo(Voucher::class, 'voucher_id')->withoutGlobalScope('business');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function isUndone(): bool
    {
        return $this->undone_at !== null;
    }

    /** "2026-12" */
    public function month(): string
    {
        return $this->month_on->format('Y-m');
    }

    public function paidPaisa(): int
    {
        return (int) $this->voucher?->paid_paisa;
    }

    public function duePaisa(): int
    {
        return $this->amount_paisa - $this->paidPaisa();
    }

    public function auditType(): string
    {
        return 'charging_bill';
    }

    public function auditLabel(): string
    {
        return ($this->vehicle?->name ?? '').' · '.$this->month();
    }
}
