<?php

namespace App\Modules\OnlinePayments\Models;

use App\Models\Business;
use App\Models\User;
use App\Modules\OnlinePayments\Purposes\Purposes;
use App\Modules\ShopOrders\Models\ShopOrder;
use App\Support\BanglaInput;
use App\Support\Casts\JsonObject;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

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

    protected $attributes = ['state' => self::STARTED, 'sandbox' => false, 'purpose' => Purposes::ORDER];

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

    /** The business HisabDali's own fee, SMS or credit is for (M32.05); none for an order. */
    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    public function isForOrder(): bool
    {
        return $this->purpose === Purposes::ORDER;
    }

    /** The number of what is paid for. */
    public function about(): string
    {
        return Purposes::of($this)->about($this);
    }

    public function purposeLabel(): string
    {
        return (string) __('online_payment.purposes.'.$this->purpose);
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
            ->orWhereHas('shopOrder', fn (Builder $o) => $o->whereRaw('lower(shop_orders.number) like ?', [$like]))
            // HisabDali's own bills (M32.05).
            ->orWhereIn('about_id', DB::table('platform_invoices')->select('id')->whereRaw('lower(number) like ?', [$like])
                ->unionAll(DB::table('sms_orders')->select('id')->whereRaw('lower(number) like ?', [$like]))->unionAll(DB::table('ai_credit_orders')->select('id')->whereRaw('lower(number) like ?', [$like]))
                ->unionAll(DB::table('ad_orders')->select('id')->whereRaw('lower(number) like ?', [$like]))->unionAll(DB::table('ad_package_orders')->select('id')->whereRaw('lower(number) like ?', [$like]))
                ->unionAll(DB::table('safe_deals')->select('id')->whereRaw('lower(number) like ?', [$like]))
                ->unionAll(DB::table('service_memberships')->select('id')->whereRaw('lower(number) like ?', [$like]))
                // Bills of services, also by the number of the booking (M81.09).
                ->unionAll(DB::table('service_bills')->select('service_bills.id')->join('service_bookings', 'service_bookings.id', '=', 'service_bills.service_booking_id')
                    ->where(fn ($w) => $w->whereRaw('lower(service_bills.number) like ?', [$like])->orWhereRaw('lower(service_bookings.number) like ?', [$like])))));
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
