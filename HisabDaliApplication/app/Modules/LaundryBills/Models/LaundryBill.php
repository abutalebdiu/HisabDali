<?php

namespace App\Modules\LaundryBills\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Models\User;
use App\Models\Voucher;
use App\Modules\LaundryOrders\Models\LaundryOrder;
use App\Modules\Parties\Models\Party;
use App\Modules\Pos\Models\Outlet;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** M43.05 The bill of an order: what the POS sale behind it (voucher_id) does not know. state follows the voucher (LaundryKeeper). Written only by Bills. Added by hand (batch 27). */
class LaundryBill extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    public const OPEN = 'open';

    public const REVERSED = 'reversed';

    protected $table = 'laundry_bills';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['day' => 'date:Y-m-d', 'total_paisa' => 'integer', 'discount_paisa' => 'integer', 'vat_paisa' => 'integer', 'advance_paisa' => 'integer', 'tendered_paisa' => 'integer', 'change_paisa' => 'integer', 'reversed_at' => 'datetime'];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(LaundryOrder::class, 'order_id')->withoutGlobalScope('business');
    }

    public function lines(): HasMany
    {
        return $this->hasMany(LaundryBillLine::class)->withoutGlobalScope('business')->orderBy('line_no');
    }

    public function voucher(): BelongsTo
    {
        return $this->belongsTo(Voucher::class)->withoutGlobalScope('business');
    }

    public function party(): BelongsTo
    {
        return $this->belongsTo(Party::class)->withoutGlobalScope('business');
    }

    public function outlet(): BelongsTo
    {
        return $this->belongsTo(Outlet::class)->withoutGlobalScope('business');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function scopeStanding(Builder $query): Builder
    {
        return $query->where('laundry_bills.state', self::OPEN);
    }

    public function stands(): bool
    {
        return $this->state === self::OPEN;
    }

    /** The number people see: the sale's. */
    public function number(): string
    {
        return (string) $this->voucher?->number;
    }

    /** Customer on paper: the account, the name on the order, or "customer". */
    public function customerLabel(?string $locale = null): string
    {
        return (string) ($this->party?->name ?: ($this->order?->customer_name ?: __('laundry_bills.walk_in', [], $locale)));
    }

    public function dayString(): string
    {
        return $this->day->toDateString();
    }

    public function auditType(): string
    {
        return 'laundry_bill';
    }

    public function auditLabel(): string
    {
        return $this->number();
    }
}
