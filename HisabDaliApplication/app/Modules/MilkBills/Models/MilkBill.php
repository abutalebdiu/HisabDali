<?php

namespace App\Modules\MilkBills\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Models\User;
use App\Modules\LivestockBooks\Models\LivestockTrade;
use App\Modules\MilkCustomers\Models\MilkCustomer;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M58.05 The bill of one customer for some days. Its money is the trade and its voucher; whether it stands is read from the trade. Written only by Support\MilkBills. Added by hand (batch 36). */
class MilkBill extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    protected $table = 'milk_bills';

    protected $guarded = ['*'];

    protected $hidden = ['form_key'];

    protected function casts(): array
    {
        return ['from_on' => 'date:Y-m-d', 'to_on' => 'date:Y-m-d', 'litres' => 'float', 'gross_paisa' => 'integer', 'less_paisa' => 'integer', 'total_paisa' => 'integer'];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(MilkCustomer::class, 'milk_customer_id')->withoutGlobalScope('business');
    }

    public function trade(): BelongsTo
    {
        return $this->belongsTo(LivestockTrade::class, 'livestock_trade_id')->withoutGlobalScope('business');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function scopeStanding(Builder $query): Builder
    {
        return $query->whereExists(fn ($q) => $q->selectRaw('1')->from('livestock_trades as t')->whereColumn('t.id', 'milk_bills.livestock_trade_id')->whereNull('t.undone_at'));
    }

    public function isUndone(): bool
    {
        return $this->trade->isUndone();
    }

    public function auditType(): string
    {
        return 'milk_bill';
    }

    public function auditLabel(): string
    {
        return (string) $this->customer?->party?->name.' '.$this->to_on?->toDateString();
    }
}
