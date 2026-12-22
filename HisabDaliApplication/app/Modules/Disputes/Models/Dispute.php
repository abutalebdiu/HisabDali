<?php

namespace App\Modules\Disputes\Models;

use App\Models\Business;
use App\Models\User;
use App\Models\Voucher;
use App\Modules\Complaints\Models\Complaint;
use App\Modules\Ledger\Support\Money;
use App\Modules\OrderReturns\Models\OrderReturn;
use App\Modules\SellerOrders\Models\SellerOrder;
use App\Support\BanglaInput;
use App\Support\Casts\JsonObject;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * M20.02 One dispute; made and moved only by Disputes. It has no business
 * scope because the buyer and HisabDali open it with no business open: the
 * seller's pages ask with ofSeller().
 *
 *     seller ─(answer, or none in time)─▶ support ─decision─▶ decided ─(both agree, or nobody appeals in time)─┐
 *                                                               └─appeal─▶ appeal ─second decision─────────────┤
 *     withdrawn ◀─ the buyer takes it back                                                                      ▼
 *        done ◀─ goods go back, nothing, or the provider still had the money ─────────────────────────────  carried out
 *        done ◀─ the buyer has it ─ paid ◀─ the seller gave it back ─ paying ◀─ the seller has to pay ─────────┘
 *                                    └─ it did not come ─▶ check ─▶ done or paying again
 *
 * Added by hand (batch 16).
 */
class Dispute extends Model
{
    use HasUuids;

    /** Waits for the seller's answer. */
    public const SELLER = 'seller';

    /** Waits for HisabDali's decision. */
    public const SUPPORT = 'support';

    /** Decided; either side may still appeal. */
    public const DECIDED = 'decided';

    /** Waits for the second decision. */
    public const APPEAL = 'appeal';

    /** The seller has to give the money back. */
    public const PAYING = 'paying';

    /** The seller says it was given back; the buyer looks. */
    public const PAID = 'paid';

    /** The buyer says it did not come; HisabDali looks. */
    public const CHECK = 'check';

    public const DONE = 'done';

    public const WITHDRAWN = 'withdrawn';

    /** Nothing is final yet: money held for the order waits. */
    public const UNDECIDED = [self::SELLER, self::SUPPORT, self::DECIDED, self::APPEAL];

    public const OVER = [self::DONE, self::WITHDRAWN];

    public const RETURN = 'return';

    public const PART = 'part';

    public const ALL = 'all';

    public const NOTHING = 'nothing';

    public const WANTS = [self::RETURN, self::PART, self::ALL];

    public const DECISIONS = [self::RETURN, self::PART, self::ALL, self::NOTHING];

    public const FROM_REFUSED = 'return_refused';

    public const FROM_LATE = 'return_late';

    public const FROM_COMPLAINT = 'complaint';

    /** How the seller gave the money back. */
    public const HOW = ['cash', 'bkash', 'nagad', 'rocket', 'bank', 'other'];

    protected $table = 'disputes';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'lines' => JsonObject::class, 'wants_paisa' => 'integer', 'decision_paisa' => 'integer', 'first_paisa' => 'integer', 'given_paisa' => 'integer',
            'opened_at' => 'datetime', 'answer_by' => 'datetime', 'decide_by' => 'datetime', 'told_late_at' => 'datetime', 'decided_at' => 'datetime', 'appeal_by' => 'datetime',
            'appealed_at' => 'datetime', 'buyer_agreed_at' => 'datetime', 'seller_agreed_at' => 'datetime', 'final_at' => 'datetime', 'pay_by' => 'datetime', 'late_at' => 'datetime',
            'paid_on' => 'date:Y-m-d', 'paid_at' => 'datetime', 'confirm_by' => 'datetime', 'not_come_at' => 'datetime', 'closed_at' => 'datetime',
        ];
    }

    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(SellerOrder::class, 'seller_order_id')->withoutGlobalScope('business');
    }

    public function orderReturn(): BelongsTo
    {
        return $this->belongsTo(OrderReturn::class, 'order_return_id')->withoutGlobalScope('business');
    }

    public function complaint(): BelongsTo
    {
        return $this->belongsTo(Complaint::class);
    }

    public function voucher(): BelongsTo
    {
        return $this->belongsTo(Voucher::class)->withoutGlobalScope('business');
    }

    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    public function messages(): HasMany
    {
        return $this->hasMany(DisputeMessage::class)->orderBy('message_no');
    }

    public function scopeOfSeller(Builder $query, Business $business): Builder
    {
        return $query->where('business_id', $business->getKey());
    }

    /** By its number, the order's or the seller's name. */
    public function scopeSearch(Builder $query, ?string $term): Builder
    {
        $term = trim((string) $term);

        if ($term === '') {
            return $query;
        }

        $number = '%'.addcslashes(mb_strtolower((string) BanglaInput::digits($term)), '%_\\').'%';

        return $query->where(fn (Builder $q) => $q->whereRaw('lower(disputes.number) like ?', [$number])
            ->orWhereHas('order', fn (Builder $o) => $o->whereRaw('lower(seller_orders.number) like ?', [$number]))
            ->orWhereHas('business', fn (Builder $b) => $b->whereRaw('lower(name) like ?', ['%'.addcslashes(mb_strtolower($term), '%_\\').'%'])));
    }

    public function isOver(): bool
    {
        return in_array($this->state, self::OVER, true);
    }

    /** Is anything still to be decided? */
    public function isUndecided(): bool
    {
        return in_array($this->state, self::UNDECIDED, true);
    }

    /** HisabDali's turn to decide. */
    public function waitsForSupport(): bool
    {
        return in_array($this->state, [self::SUPPORT, self::APPEAL], true);
    }

    /** Past its time: ours to decide, or the seller's to pay. */
    public function isLate(): bool
    {
        return $this->late_at !== null && $this->state === self::PAYING || $this->waitsForSupport() && $this->decide_by?->isPast();
    }

    public function stateLabel(): string
    {
        return (string) __('dispute.states.'.$this->state);
    }

    public function wantsLabel(?string $locale = null): string
    {
        return self::words($this->wants, $this->wants_paisa, $locale);
    }

    public function decisionLabel(?string $locale = null): string
    {
        return $this->decision === null ? '' : self::words($this->decision, $this->decision === self::PART ? $this->decision_paisa : null, $locale);
    }

    /** "দামের একটা অংশ ফেরত: ৳১০০.০০". */
    public static function words(string $what, ?int $paisa = null, ?string $locale = null): string
    {
        return (string) __('dispute.what.'.$what, [], $locale).($what === self::PART && $paisa ? ': '.Money::show($paisa) : '');
    }

    public function auditType(): string
    {
        return 'dispute';
    }

    public function auditLabel(): string
    {
        return (string) $this->number;
    }
}
