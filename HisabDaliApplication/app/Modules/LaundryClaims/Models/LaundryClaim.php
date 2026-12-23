<?php

namespace App\Modules\LaundryClaims\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Models\User;
use App\Models\Voucher;
use App\Modules\LaundryOrders\Models\LaundryLine;
use App\Modules\LaundryOrders\Models\LaundryOrder;
use App\Modules\LaundryOrders\Models\LaundryPiece;
use App\Modules\LaundryPrices\Models\LaundryGarment;
use App\Modules\Parties\Models\Party;
use App\Support\Display;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** M43.05 One piece of clothes that cannot be found or was spoilt. Written only by App\Modules\LaundryClaims\Support\Claims. Added by hand (batch 27). */
class LaundryClaim extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    public const MISSING = 'missing';

    public const DAMAGED = 'damaged';

    public const KINDS = [self::MISSING, self::DAMAGED, 'colour', 'shrunk', 'other'];

    public const OPEN = 'open';

    /** Agreed, not all of it paid yet. */
    public const AGREED = 'agreed';

    public const SETTLED = 'settled';

    public const REFUSED = 'refused';

    /** The piece turned up again. */
    public const FOUND = 'found';

    public const STATES = [self::OPEN, self::AGREED, self::SETTLED, self::REFUSED, self::FOUND];

    /** While one of these stands there is no second one for the piece. */
    public const STANDING = [self::OPEN, self::AGREED, self::SETTLED];

    /** How the charge for washing was let off: not on the bill, a return on the bill, paid with the rest. */
    public const BEFORE_BILL = 'bill';

    public const BY_RETURN = 'return';

    public const WITH_CLAIM = 'claim';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['no' => 'integer', 'seen_on' => 'date:Y-m-d', 'worth_paisa' => 'integer', 'age_months' => 'integer', 'proposed_paisa' => 'integer', 'agreed_paisa' => 'integer', 'letoff_paisa' => 'integer', 'decided_at' => 'immutable_datetime', 'closed_at' => 'immutable_datetime'];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(LaundryOrder::class, 'order_id')->withoutGlobalScope('business');
    }

    public function line(): BelongsTo
    {
        return $this->belongsTo(LaundryLine::class, 'line_id')->withoutGlobalScope('business');
    }

    public function piece(): BelongsTo
    {
        return $this->belongsTo(LaundryPiece::class, 'piece_id')->withoutGlobalScope('business');
    }

    public function garment(): BelongsTo
    {
        return $this->belongsTo(LaundryGarment::class, 'garment_id')->withoutGlobalScope('business');
    }

    public function party(): BelongsTo
    {
        return $this->belongsTo(Party::class)->withoutGlobalScope('business');
    }

    public function payments(): HasMany
    {
        return $this->hasMany(LaundryClaimPayment::class, 'claim_id')->withoutGlobalScope('business')->orderBy('created_at');
    }

    public function letoffVoucher(): BelongsTo
    {
        return $this->belongsTo(Voucher::class, 'letoff_voucher_id')->withoutGlobalScope('business');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    public function number(): string
    {
        return Display::digits((string) $this->no);
    }

    /** What is to be paid: what was agreed, and the charge for washing where that is paid with it. */
    public function toPay(): int
    {
        return $this->agreed_paisa + ($this->letoff_how === self::WITH_CLAIM ? $this->letoff_paisa : 0);
    }

    /** Paid with vouchers that stand. */
    public function paid(): int
    {
        return (int) $this->payments->filter->stands()->sum(fn (LaundryClaimPayment $p) => $p->money_paisa + $p->credit_paisa);
    }

    public function left(): int
    {
        return max(0, $this->toPay() - $this->paid());
    }

    public function isOpen(): bool
    {
        return in_array($this->state, [self::OPEN, self::AGREED], true);
    }

    /** "১২৩-৪ · শার্ট, ধোয়া ও ইস্ত্রি" */
    public function what(): string
    {
        return ($this->piece !== null ? $this->piece->tagText() : (string) $this->order?->number()).' · '.(string) $this->line?->label();
    }

    public function auditType(): string
    {
        return 'laundry_claim';
    }

    public function auditLabel(): string
    {
        return (string) $this->no;
    }
}
