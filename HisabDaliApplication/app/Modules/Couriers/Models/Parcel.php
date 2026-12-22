<?php

namespace App\Modules\Couriers\Models;

use App\Models\Business;
use App\Models\Concerns\BelongsToBusiness;
use App\Modules\SellerOrders\Models\SellerOrder;
use App\Support\BanglaInput;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * M19.04 An order's parcel at a courier; written only by Parcels.
 *
 *     asked (the courier's server was asked, no clear answer yet) ─▶ booked ─▶ with_courier ─▶ moving ─▶ out ─▶ delivered or partly
 *                                                    └▶ cancelled        └▶ held, returning ─▶ returned, lost
 *
 * It tells where the goods are; the order itself is finished by the seller
 * (or by itself where the seller switched that on). Added by hand (batch 17).
 */
class Parcel extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    public const ASKED = 'asked';

    public const BOOKED = 'booked';

    public const WITH = 'with_courier';

    public const MOVING = 'moving';

    public const OUT = 'out';

    public const HELD = 'held';

    public const DELIVERED = 'delivered';

    public const PARTLY = 'partly';

    public const RETURNING = 'returning';

    public const RETURNED = 'returned';

    public const LOST = 'lost';

    public const CANCELLED = 'cancelled';

    /** Not given to the courier yet. */
    public const HERE = [self::ASKED, self::BOOKED];

    /** With the courier, news may come. */
    public const AWAY = [self::WITH, self::MOVING, self::OUT, self::HELD, self::RETURNING];

    public const OVER = [self::DELIVERED, self::PARTLY, self::RETURNED, self::LOST, self::CANCELLED];

    /** What a person may write down after the goods left. */
    public const SAID = [self::MOVING, self::OUT, self::HELD, self::DELIVERED, self::PARTLY, self::RETURNING, self::RETURNED, self::LOST];

    public const HAND = 'hand';

    public const SERVER = 'server';

    protected $table = 'parcels';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'cod_paisa' => 'integer', 'grams' => 'integer', 'charge_paisa' => 'integer', 'given_at' => 'datetime', 'moved_at' => 'datetime',
            'looked_at' => 'datetime', 'late_told_at' => 'datetime', 'over_at' => 'datetime',
        ];
    }

    public function courier(): BelongsTo
    {
        return $this->belongsTo(Courier::class);
    }

    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(SellerOrder::class, 'seller_order_id')->withoutGlobalScope('business');
    }

    /** The first one first. */
    public function steps(): HasMany
    {
        return $this->hasMany(ParcelStep::class)->orderBy('happened_at')->orderBy('id');
    }

    public function isOver(): bool
    {
        return in_array($this->state, self::OVER, true);
    }

    public function isHere(): bool
    {
        return in_array($this->state, self::HERE, true);
    }

    public function isAway(): bool
    {
        return in_array($this->state, self::AWAY, true);
    }

    /** With the courier and no news for longer than the admin says for this company. */
    public function isLate(): bool
    {
        return $this->isAway() && $this->moved_at !== null && $this->moved_at->copy()->addDays((int) $this->courier->late_days)->isPast();
    }

    public function scopeLate(Builder $query): Builder
    {
        return $query->whereIn('state', self::AWAY)->whereRaw("moved_at + (select c.late_days from couriers c where c.id = parcels.courier_id) * interval '1 day' < ?", [now()]);
    }

    /** By order number, the courier's numbers, or the buyer's name and mobile. */
    public function scopeSearch(Builder $query, ?string $term): Builder
    {
        $term = trim((string) $term);

        if ($term === '') {
            return $query;
        }

        $like = '%'.addcslashes(mb_strtolower((string) BanglaInput::digits($term)), '%_\\').'%';
        $digits = (string) preg_replace('/\D/', '', (string) BanglaInput::digits($term));

        return $query->where(fn (Builder $q) => $q->whereRaw('lower(coalesce(consignment_no, \'\')) like ?', [$like])->orWhereRaw('lower(coalesce(tracking_no, \'\')) like ?', [$like])
            ->orWhereHas('order', fn (Builder $o) => $o->whereRaw('lower(number) like ?', [$like])->orWhereRaw('lower(buyer_name) like ?', ['%'.addcslashes(mb_strtolower($term), '%_\\').'%'])
                ->when(strlen($digits) >= 4, fn (Builder $m) => $m->orWhere('buyer_mobile', 'like', '%'.ltrim($digits, '0').'%'))));
    }

    /** The number to show people: the courier's tracking number, else its consignment number. */
    public function shownNo(): ?string
    {
        return $this->tracking_no ?: $this->consignment_no;
    }

    /** The company's own page about this parcel, when the admin wrote its address. */
    public function trackUrl(): ?string
    {
        $no = $this->shownNo();

        return $no === null || blank($this->courier?->track_url) ? null : str_replace('{no}', rawurlencode($no), (string) $this->courier->track_url);
    }

    public function stateLabel(?string $locale = null): string
    {
        return (string) __('parcel.states.'.$this->state, [], $locale);
    }

    public function auditType(): string
    {
        return 'parcel';
    }

    public function auditLabel(): string
    {
        return (string) $this->invoice;
    }
}
