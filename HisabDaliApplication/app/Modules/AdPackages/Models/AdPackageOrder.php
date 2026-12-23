<?php

namespace App\Modules\AdPackages\Models;

use App\Models\Business;
use App\Models\User;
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
 * M80.12 So many months of a package for one business: open → paid |
 * cancelled. What it gives was copied from the package. Made and changed only
 * by App\Modules\AdPackages\Support\AdPackageOrders and AdPackages. Not tied
 * to the open business: public pages, the admin and the jobs read it too, so
 * the panel asks AdPackageOrders::mine(). Added by hand (batch 22).
 */
class AdPackageOrder extends Model
{
    use GivesPackage, HasUuids;

    public const OPEN = 'open';

    public const PAID = 'paid';

    public const CANCELLED = 'cancelled';

    /** What becomes of money that has to be given back. */
    public const DUE = 'due';

    public const REFUND = 'refund';

    public const DONE = 'done';

    public const WAIVED = 'waived';

    protected $table = 'ad_package_orders';

    protected $guarded = ['*'];

    protected $attributes = ['state' => self::OPEN];

    protected function casts(): array
    {
        return [
            'ads_more' => 'integer', 'lift_hours' => 'integer', 'top_count' => 'integer', 'has_stats' => 'boolean', 'has_shop_page' => 'boolean', 'months' => 'integer', 'month_paisa' => 'integer', 'total_paisa' => 'integer', 'back_paisa' => 'integer',
            'warned_days' => 'integer', 'paid_at' => 'datetime', 'cancelled_at' => 'datetime', 'starts_at' => 'datetime', 'ends_at' => 'datetime', 'begun_at' => 'datetime', 'told_over_at' => 'datetime', 'back_at' => 'datetime', 'back_done_at' => 'datetime',
        ];
    }

    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function backBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'back_by');
    }

    public function payments(): HasMany
    {
        return $this->hasMany(AdPackagePayment::class, 'order_id')->orderByDesc('created_at')->orderByDesc('id');
    }

    /** Paid, and not taken away. */
    public function scopeStanding(Builder $query): Builder
    {
        return $query->where('ad_package_orders.state', self::PAID)->whereNull('ad_package_orders.back_state');
    }

    /** Its months are now. */
    public function scopeRunning(Builder $query): Builder
    {
        return $query->standing()->where('ad_package_orders.starts_at', '<=', now())->where('ad_package_orders.ends_at', '>', now());
    }

    /** By the number of the order, a transaction ID, or the name of the business. */
    public function scopeSearch(Builder $query, ?string $term): Builder
    {
        $term = mb_strtolower(trim((string) BanglaInput::digits((string) $term)));

        if ($term === '') {
            return $query;
        }

        $like = '%'.addcslashes($term, '%_\\').'%';

        return $query->where(fn (Builder $q) => $q->whereRaw('lower(ad_package_orders.number) like ?', [$like])
            ->orWhereHas('payments', fn (Builder $p) => $p->whereRaw('lower(txn_id) like ?', [$like]))
            ->orWhereHas('business', fn (Builder $b) => $b->whereRaw('lower(name) like ?', [$like])));
    }

    public function isOpen(): bool
    {
        return $this->state === self::OPEN;
    }

    public function isPaid(): bool
    {
        return $this->state === self::PAID;
    }

    public function isStanding(): bool
    {
        return $this->isPaid() && $this->back_state === null;
    }

    public function waiting(): ?AdPackagePayment
    {
        return $this->payments->firstWhere('status', AdPackagePayment::PENDING);
    }

    /** Takes payment details now: open and nothing is being checked. */
    public function canPay(): bool
    {
        return $this->isOpen() && $this->waiting() === null;
    }

    public function approved(): ?AdPackagePayment
    {
        return $this->payments->firstWhere('status', AdPackagePayment::APPROVED);
    }

    /** Where it stands, as a word of ad_package.stages: open, checking, cancelled, later, running, over, back, given_back, stopped. */
    public function stage(): string
    {
        return match (true) {
            $this->state === self::CANCELLED => 'cancelled',
            $this->isOpen() => $this->waiting() === null ? 'open' : 'checking',
            in_array($this->back_state, [self::DUE, self::REFUND], true) => 'back',
            $this->back_state === self::DONE => 'given_back',
            $this->back_state === self::WAIVED => 'stopped',
            $this->starts_at->isFuture() => 'later',
            $this->ends_at->isFuture() => 'running',
            default => 'over',
        };
    }

    /** "ছোট দোকান, ৩ মাস", in the language of the page. */
    public function what(): string
    {
        return $this->label().', '.self::monthsText((int) $this->months);
    }

    public static function monthsText(int $months): string
    {
        return trans_choice('ad_package.months', $months, ['count' => Display::number($months)]);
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
