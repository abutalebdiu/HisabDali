<?php

namespace App\Modules\ShopOrders\Models;

use App\Models\User;
use App\Modules\SellerOrders\Models\SellerOrder;
use App\Support\Site\Locations;
use App\Support\Site\SampleCatalog;
use App\Support\Site\Upazilas;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * M17.01 The buyer's whole order, with one order per seller under it
 * (parts). Made only by App\Modules\ShopOrders\Support\Checkout; its state
 * is worked out from its parts and never kept. Added by hand (batch 13).
 */
class ShopOrder extends Model
{
    use HasUuids;

    /** What a buyer sees of the whole, in this order of importance. */
    public const STATUSES = ['unpaid', 'waiting', 'preparing', 'on_the_way', 'done', 'cancelled'];

    private const OF = [
        SellerOrder::UNPAID => 'unpaid',
        SellerOrder::NEW => 'waiting', SellerOrder::ACCEPTED => 'preparing', SellerOrder::PACKED => 'preparing', SellerOrder::HANDED_OVER => 'on_the_way',
        SellerOrder::DELIVERED => 'done', SellerOrder::PICKED_UP => 'done',
        SellerOrder::CAME_BACK => 'cancelled', SellerOrder::REFUSED => 'cancelled', SellerOrder::CANCELLED => 'cancelled',
    ];

    protected $table = 'shop_orders';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'sellers' => 'integer', 'items_paisa' => 'integer', 'vat_paisa' => 'integer', 'delivery_paisa' => 'integer', 'total_paisa' => 'integer',
            'placed_at' => 'datetime',
        ];
    }

    /** One order per seller. A buyer has no business open, so never on the business scope. */
    public function parts(): HasMany
    {
        return $this->hasMany(SellerOrder::class)->withoutGlobalScope('business')->orderBy('number');
    }

    public function buyer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'buyer_user_id');
    }

    /** The least finished part speaks for the whole; cancelled only when every part is. */
    public function status(): string
    {
        $have = $this->parts->map(fn (SellerOrder $p) => self::OF[$p->state])->unique()->all();

        foreach (self::STATUSES as $status) {
            if (in_array($status, $have, true)) {
                return $status;
            }
        }

        return 'cancelled';
    }

    /** This person's orders, the newest first, with what a list shows. */
    public static function ofBuyer(User $user): Builder
    {
        return self::query()->where('buyer_user_id', $user->getKey())->with(['parts.lines', 'parts.business'])->orderByDesc('placed_at')->orderByDesc('id');
    }

    /** Orders whose status() is this one: a part in one of its states, and none in the state of an earlier status. */
    public function scopeWithStatus(Builder $query, string $status): Builder
    {
        $earlier = array_merge([], ...array_map(self::statesOf(...), array_slice(self::STATUSES, 0, (int) array_search($status, self::STATUSES, true))));

        return $query->whereHas('parts', fn (Builder $p) => $p->whereIn('state', self::statesOf($status)))
            ->when($earlier !== [], fn (Builder $q) => $q->whereDoesntHave('parts', fn (Builder $p) => $p->whereIn('state', $earlier)));
    }

    /** The states of the parts behind one status, for a list's filter. @return list<string> */
    public static function statesOf(string $status): array
    {
        return array_keys(self::OF, $status, true);
    }

    /** What is still to be paid or was paid: parts that were not called off. */
    public function liveTotalPaisa(): int
    {
        return (int) $this->parts->filter(fn (SellerOrder $p) => self::OF[$p->state] !== 'cancelled')->sum('total_paisa');
    }

    /** "সাভার, ঢাকা". */
    public function areaLabel(): string
    {
        $district = Locations::district($this->buyer_district);

        return collect([
            $this->buyer_upazila ? Upazilas::label($this->buyer_district, $this->buyer_upazila) : null,
            $district ? SampleCatalog::t($district) : null,
        ])->filter()->join(', ');
    }

    public function auditType(): string
    {
        return 'shop_order';
    }

    public function auditLabel(): string
    {
        return (string) $this->number;
    }
}
