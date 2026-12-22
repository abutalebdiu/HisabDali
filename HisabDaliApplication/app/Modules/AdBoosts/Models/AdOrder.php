<?php

namespace App\Modules\AdBoosts\Models;

use App\Models\User;
use App\Modules\Classifieds\Models\Ad;
use App\Modules\Classifieds\Models\AdCategory;
use App\Modules\Classifieds\Support\AdSettings;
use App\Modules\Ledger\Support\Money;
use App\Support\BanglaInput;
use App\Support\Display;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * M80.10, M80.11 One thing bought for one ad: open → paid | cancelled. Made
 * and changed only by App\Modules\AdBoosts\Support\AdOrders and AdBoosts;
 * never bound to a route: the poster's pages ask AdOrders::mine(). Added by
 * hand (batch 20).
 */
class AdOrder extends Model
{
    use HasUuids;

    public const OPEN = 'open';

    public const PAID = 'paid';

    public const CANCELLED = 'cancelled';

    /** What becomes of money that has to be given back. */
    public const DUE = 'due';

    public const REFUND = 'refund';

    public const DONE = 'done';

    public const WAIVED = 'waived';

    protected $table = 'ad_orders';

    protected $guarded = ['*'];

    protected $attributes = ['state' => self::OPEN];

    protected function casts(): array
    {
        return [
            'days' => 'integer', 'total_paisa' => 'integer', 'back_paisa' => 'integer', 'paid_at' => 'datetime', 'cancelled_at' => 'datetime', 'starts_at' => 'datetime', 'ends_at' => 'datetime',
            'told_over_at' => 'datetime', 'back_at' => 'datetime', 'back_done_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function ad(): BelongsTo
    {
        return $this->belongsTo(Ad::class);
    }

    public function priceCategory(): BelongsTo
    {
        return $this->belongsTo(AdCategory::class, 'price_category_id');
    }

    public function backBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'back_by');
    }

    public function payments(): HasMany
    {
        return $this->hasMany(AdOrderPayment::class, 'order_id')->orderByDesc('created_at')->orderByDesc('id');
    }

    /** Paid, and its money not given back: it counts for the ad. */
    public function scopeStanding(Builder $query): Builder
    {
        return $query->where('ad_orders.state', self::PAID)->whereNull('ad_orders.back_state');
    }

    /** By the number of the order or the ad, a transaction ID, or the name of the person. */
    public function scopeSearch(Builder $query, ?string $term): Builder
    {
        $term = mb_strtolower(trim((string) BanglaInput::digits((string) $term)));

        if ($term === '') {
            return $query;
        }

        $like = '%'.addcslashes($term, '%_\\').'%';

        return $query->where(fn (Builder $q) => $q->whereRaw('lower(ad_orders.number) like ?', [$like])->orWhereRaw('lower(ad_number) like ?', [$like])
            ->orWhereHas('payments', fn (Builder $p) => $p->whereRaw('lower(txn_id) like ?', [$like]))
            ->orWhereHas('user', fn (Builder $u) => $u->whereRaw('lower(name) like ?', [$like])));
    }

    public function isOpen(): bool
    {
        return $this->state === self::OPEN;
    }

    public function isPaid(): bool
    {
        return $this->state === self::PAID;
    }

    public function waiting(): ?AdOrderPayment
    {
        return $this->payments->firstWhere('status', AdOrderPayment::PENDING);
    }

    /** Takes payment details now: open and nothing is being checked. */
    public function canPay(): bool
    {
        return $this->isOpen() && $this->waiting() === null;
    }

    public function approved(): ?AdOrderPayment
    {
        return $this->payments->firstWhere('status', AdOrderPayment::APPROVED);
    }

    /** Where it stands, as a word of ad_boosts.stages: open, checking, cancelled, waiting, running, over, back. */
    public function stage(): string
    {
        return match (true) {
            $this->state === self::CANCELLED => 'cancelled',
            $this->isOpen() => $this->waiting() === null ? 'open' : 'checking',
            in_array($this->back_state, [self::DUE, self::REFUND], true) => 'back',
            $this->back_state === self::DONE => 'given_back',
            $this->starts_at === null => 'waiting',
            $this->feature !== 'bump' && ($this->ends_at === null || $this->ends_at->isFuture()) => 'running',
            default => 'over',
        };
    }

    public function featureLabel(?string $locale = null): string
    {
        return (string) __('ad_prices.options.feature.'.$this->feature, [], $locale);
    }

    /** "TOP, ৭ দিন", in the language of the page. */
    public function what(): string
    {
        return $this->featureLabel().($this->days === null ? '' : ', '.__('ad_boosts.days', ['days' => Display::number($this->days)]));
    }

    public function totalText(): string
    {
        return Money::show((int) $this->total_paisa);
    }

    /** The last day it waits for its money. */
    public function cancelsAt(): Carbon
    {
        return $this->created_at->copy()->addDays((int) AdSettings::get('order_days'));
    }

    public static function day(?Carbon $at): string
    {
        return $at === null ? '' : Display::date($at->copy()->timezone('Asia/Dhaka'));
    }

    public function auditLabel(): string
    {
        return (string) $this->number;
    }
}
