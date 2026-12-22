<?php

namespace App\Modules\OnlinePayments\Models;

use App\Models\User;
use App\Modules\ShopOrders\Models\ShopOrder;
use App\Support\BanglaInput;
use App\Support\Casts\JsonObject;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * M18.03 One try of a buyer to pay an order online. Made and moved only by
 * OnlinePayments, by what the gateway's own server says. Added by hand
 * (batch 15).
 *
 *     started ─▶ waiting ─▶ paid
 *                   ├─▶ failed, cancelled, expired   (money that comes after all still makes it paid)
 *                   └─▶ review ─▶ paid or failed     (another amount, or the gateway's own warning: an admin looks)
 */
class OnlinePayment extends Model
{
    use HasUuids;

    public const STARTED = 'started';

    public const WAITING = 'waiting';

    public const PAID = 'paid';

    public const REVIEW = 'review';

    public const FAILED = 'failed';

    public const CANCELLED = 'cancelled';

    public const EXPIRED = 'expired';

    public const STATES = [self::STARTED, self::WAITING, self::PAID, self::REVIEW, self::FAILED, self::CANCELLED, self::EXPIRED];

    /** The gateway's word changes nothing any more. */
    public const SETTLED = [self::PAID, self::REVIEW];

    protected $table = 'online_payments';

    protected $guarded = ['*'];

    protected $attributes = ['state' => self::STARTED, 'sandbox' => false];

    protected function casts(): array
    {
        return [
            'sandbox' => 'boolean', 'amount_paisa' => 'integer', 'received_paisa' => 'integer', 'parts' => JsonObject::class,
            'paid_at' => 'datetime', 'checked_at' => 'datetime', 'closed_at' => 'datetime',
        ];
    }

    public function shopOrder(): BelongsTo
    {
        return $this->belongsTo(ShopOrder::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function events(): HasMany
    {
        return $this->hasMany(OnlinePaymentEvent::class)->orderBy('created_at')->orderBy('id');
    }

    public function refunds(): HasMany
    {
        return $this->hasMany(PaymentRefund::class)->orderBy('created_at')->orderBy('id');
    }

    public function holds(): HasMany
    {
        return $this->hasMany(PaymentHold::class)->withoutGlobalScope('business');
    }

    /** By its number, the order's, or the transaction ID. */
    public function scopeSearch(Builder $query, ?string $term): Builder
    {
        $term = mb_strtolower(trim((string) BanglaInput::digits((string) $term)));

        if ($term === '') {
            return $query;
        }

        $like = '%'.addcslashes($term, '%_\\').'%';

        return $query->where(fn (Builder $q) => $q->whereRaw('lower(online_payments.number) like ?', [$like])->orWhereRaw('lower(txn_id) like ?', [$like])
            ->orWhereHas('shopOrder', fn (Builder $o) => $o->whereRaw('lower(shop_orders.number) like ?', [$like])));
    }

    public function isPaid(): bool
    {
        return $this->state === self::PAID;
    }

    public function stateLabel(): string
    {
        return (string) __('online_payment.states.'.$this->state);
    }

    public function gatewayLabel(): string
    {
        return (string) __('site.checkout.payments.'.$this->gateway.'.title');
    }

    public function auditType(): string
    {
        return 'online_payment';
    }

    public function auditLabel(): string
    {
        return (string) $this->number;
    }
}
