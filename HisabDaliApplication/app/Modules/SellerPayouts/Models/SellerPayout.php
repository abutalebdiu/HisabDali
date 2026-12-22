<?php

namespace App\Modules\SellerPayouts\Models;

use App\Models\Business;
use App\Models\User;
use App\Modules\OnlinePayments\Models\PaymentHold;
use App\Support\BanglaInput;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * M18.11 Money of several online orders sent to one seller at once. No
 * business scope: admins open it; the seller's pages ask with ofSeller().
 * Written only by Payouts. Added by hand (batch 16).
 *
 *     draft ─▶ approved ─▶ sent
 *       └────────┴─▶ cancelled (the orders can go into another one)
 */
class SellerPayout extends Model
{
    use HasUuids;

    public const DRAFT = 'draft';

    public const APPROVED = 'approved';

    public const SENT = 'sent';

    public const CANCELLED = 'cancelled';

    public const STATES = [self::DRAFT, self::APPROVED, self::SENT, self::CANCELLED];

    public const OPEN = [self::DRAFT, self::APPROVED];

    protected $table = 'seller_payouts';

    protected $guarded = ['*'];

    protected $attributes = ['state' => self::DRAFT, 'orders' => 0, 'left_paisa' => 0, 'withheld_paisa' => 0, 'fee_paisa' => 0, 'offset_paisa' => 0, 'net_paisa' => 0];

    protected function casts(): array
    {
        return [
            'orders' => 'integer', 'left_paisa' => 'integer', 'withheld_paisa' => 'integer', 'fee_paisa' => 'integer', 'offset_paisa' => 'integer', 'net_paisa' => 'integer',
            'approved_at' => 'datetime', 'sent_at' => 'datetime', 'cancelled_at' => 'datetime', 'sent_on' => 'date:Y-m-d',
        ];
    }

    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(SellerPayoutAccount::class, 'payout_account_id');
    }

    public function holds(): HasMany
    {
        return $this->hasMany(PaymentHold::class, 'payout_id')->withoutGlobalScope('business')->orderBy('created_at')->orderBy('id');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sent_by');
    }

    public function scopeOfSeller(Builder $query, Business $business): Builder
    {
        return $query->where('business_id', $business->getKey());
    }

    /** By its number, the reference or the seller's name. */
    public function scopeSearch(Builder $query, ?string $term): Builder
    {
        $term = trim((string) $term);

        if ($term === '') {
            return $query;
        }

        $like = '%'.addcslashes(mb_strtolower((string) BanglaInput::digits($term)), '%_\\').'%';

        return $query->where(fn (Builder $q) => $q->whereRaw('lower(seller_payouts.number) like ?', [$like])->orWhereRaw('lower(reference) like ?', [$like])
            ->orWhereHas('business', fn (Builder $b) => $b->whereRaw('lower(name) like ?', ['%'.addcslashes(mb_strtolower($term), '%_\\').'%'])));
    }

    public function isOpen(): bool
    {
        return in_array($this->state, self::OPEN, true);
    }

    public function stateLabel(): string
    {
        return (string) __('seller_payout.states.'.$this->state);
    }

    public function gatewayLabel(): string
    {
        return (string) __('site.checkout.payments.'.$this->gateway.'.title');
    }

    public function auditType(): string
    {
        return 'seller_payout';
    }

    public function auditLabel(): string
    {
        return (string) $this->number;
    }
}
