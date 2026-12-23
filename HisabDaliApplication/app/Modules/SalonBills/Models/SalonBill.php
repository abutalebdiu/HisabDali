<?php

namespace App\Modules\SalonBills\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Models\User;
use App\Models\Voucher;
use App\Modules\Parties\Models\Party;
use App\Modules\Pos\Models\Outlet;
use App\Modules\SalonPackages\Models\SalonCardTerm;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** M42.03 A bill of a salon: what the POS sale behind it (voucher_id) does not know. state follows the voucher (SalonBillKeeper). total_paisa is the whole bill with VAT; package_paisa of it was paid out of packages. Written only by Bills. Added by hand (batch 26). */
class SalonBill extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    public const OPEN = 'open';

    public const REVERSED = 'reversed';

    /** Made on the bill page. */
    public const BILL = 'bill';

    /** Sold at the plain POS counter; who did it was written later. */
    public const POS = 'pos';

    protected $table = 'salon_bills';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['day' => 'date:Y-m-d', 'total_paisa' => 'integer', 'discount_paisa' => 'integer', 'card_paisa' => 'integer', 'package_paisa' => 'integer', 'vat_paisa' => 'integer', 'tendered_paisa' => 'integer', 'change_paisa' => 'integer', 'reversed_at' => 'datetime'];
    }

    public function lines(): HasMany
    {
        return $this->hasMany(SalonBillLine::class)->withoutGlobalScope('business')->orderBy('line_no');
    }

    public function voucher(): BelongsTo
    {
        return $this->belongsTo(Voucher::class)->withoutGlobalScope('business');
    }

    public function packageVoucher(): BelongsTo
    {
        return $this->belongsTo(Voucher::class, 'package_voucher_id')->withoutGlobalScope('business');
    }

    public function party(): BelongsTo
    {
        return $this->belongsTo(Party::class)->withoutGlobalScope('business');
    }

    public function outlet(): BelongsTo
    {
        return $this->belongsTo(Outlet::class)->withoutGlobalScope('business');
    }

    public function cardTerm(): BelongsTo
    {
        return $this->belongsTo(SalonCardTerm::class)->withoutGlobalScope('business');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function scopeStanding(Builder $query): Builder
    {
        return $query->where('salon_bills.state', self::OPEN);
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

    /** Customer on paper: the party, the name of a walk-in, or "customer". */
    public function customerLabel(?string $locale = null): string
    {
        return (string) ($this->party?->name ?: ($this->customer_name ?: __('salon_bills.walk_in', [], $locale)));
    }

    public function dayString(): string
    {
        return $this->day->toDateString();
    }

    public function auditType(): string
    {
        return 'salon_bill';
    }

    public function auditLabel(): string
    {
        return $this->number();
    }
}
