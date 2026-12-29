<?php

namespace App\Modules\FurnitureOrders\Support;

use App\Models\Business;
use App\Models\Operation;
use App\Modules\FurnitureOrders\Models\FurnitureOrder;
use App\Modules\FurnitureOrders\Models\FurnitureOrderChange;
use App\Modules\FurnitureOrders\Models\FurnitureOrderPiece;
use App\Modules\Ledger\Support\Money;
use App\Modules\Operations\Support\Operations;
use App\Modules\Parties\Models\Party;
use App\Modules\Sales\Support\DiscountLimits;
use App\Modules\Sales\Support\SaleBuilder;
use App\Modules\Sales\Support\SalesException;
use App\Modules\TailorMeasures\Support\Customers;
use App\Modules\TailorMeasures\Support\TailorException;
use App\Support\Audit\Audit;
use App\Support\BanglaInput;
use App\Support\Display;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M71.01 The only writer of furniture_orders, their pieces and changes. The
 * bill and the money are FurnitureMoney, the pictures OrderPhotos.
 *
 *  - A quote may be for a passer-by (a name in words, encrypted) and may have
 *    pieces without a price. An order has a customer and a price for each piece.
 *  - Pieces and prices change by hand until the bill is written; what was
 *    changed, when and by whom is kept.
 *  - Nobody proposes a price, an advance or a percent.
 *  - Locks: the business first (as every voucher does), then the order, then
 *    its vouchers.
 *
 * Added by hand (batch 42).
 */
final class FurnitureOrders
{
    // -------------------------------------------------------------- writing

    /**
     * A new quote or order. The same form sent twice gives the first one back.
     *
     * @param  array<string, mixed>  $data  form_key; quote (bool); party_id, or name and mobile, same_person; ready_on, valid_until, place, note;
     *                                      pieces (list of [what, qty, length, width, height, unit, wood, finish, design, price_paisa]); discount_type, discount_value;
     *                                      amount (taka) and account_id: money that came with the order
     *
     * @throws FurnitureException|SalesException
     */
    public static function create(Business $business, array $data, string $userId): FurnitureOrder
    {
        return DB::transaction(function () use ($business, $data, $userId) {
            $key = is_string($data['form_key'] ?? null) && Str::isUuid($data['form_key']) ? strtolower($data['form_key']) : throw new FurnitureException('form');
            Business::query()->whereKey($business->getKey())->lockForUpdate()->first();

            if (($before = self::query($business)->where('form_key', $key)->first()) !== null) {
                return $before->load(['pieces', 'operation', 'party']);
            }

            $quote = ! empty($data['quote']);
            $today = FurnitureOrder::today();
            $facts = self::facts($data);
            $pieces = self::pieces((array) ($data['pieces'] ?? []), $quote);
            $passer = $quote && blank($data['party_id'] ?? null) && blank($data['mobile'] ?? null);
            $party = $passer ? null : self::customer($business, $data);
            $row = new FurnitureOrder;
            $row->forceFill($facts + self::sum($business, array_sum(array_column($pieces, 'paisa')), $data, $userId) + [
                'business_id' => $business->getKey(), 'state' => $quote ? FurnitureOrder::QUOTE : FurnitureOrder::ORDERED, 'party_id' => $party?->getKey(), 'buyer_name' => $passer ? self::text($data['name'] ?? null, 100) : null,
                'quoted_on' => $quote ? $today : null, 'ordered_on' => $quote ? null : $today, 'form_key' => $key, 'created_by' => $userId,
            ]);
            $operation = Operations::create($business, Operation::FURNITURE_ORDER, ['title' => self::title($pieces), 'planned_start_on' => $today, 'planned_end_on' => max($today, $facts['ready_on'] ?? $today), 'party_id' => $party?->getKey()], $userId);
            $row->forceFill(['id' => $operation->getKey(), 'operation_id' => $operation->getKey()])->setRelation('operation', $operation)->save();
            self::addPieces($row, $pieces);
            Audit::record('commerce.furniture.order.created', $operation, summary: __('furniture_orders.audit.'.($quote ? 'quoted' : 'created'), ['code' => $operation->code], 'bn'), business: $business);
            ! $quote && filled($data['amount'] ?? null) && Money::toPaisa((string) $data['amount']) > 0 && FurnitureMoney::take($row, ['form_key' => $key, 'amount' => $data['amount'], 'account_id' => $data['account_id'] ?? null], $userId);

            return $row->refresh()->load(['pieces', 'operation', 'party']);
        });
    }

    /**
     * Anything of it is changed until the bill is written.
     *
     * @param  array<string, mixed>  $data  as create(), a key that is not there stays; a piece with its id keeps the price that is not typed; reason
     *
     * @throws FurnitureException|SalesException
     */
    public static function change(FurnitureOrder $order, array $data, string $userId): FurnitureOrder
    {
        return DB::transaction(function () use ($order, $data, $userId) {
            $row = self::lock($order);
            $row->canChange() || throw self::state($row);
            $business = Business::query()->findOrFail($row->business_id);
            $before = self::snapshot($row->load('pieces'));
            $row->forceFill(self::facts($data + ['ready_on' => $row->ready_on?->toDateString(), 'valid_until' => $row->valid_until?->toDateString()] + $row->only(['place', 'note']), $row));

            if ($row->isQuote() && array_key_exists('name', $data)) {
                $party = blank($data['party_id'] ?? null) && blank($data['mobile'] ?? null) ? null : self::customer($business, $data);
                $row->forceFill(['party_id' => $party?->getKey(), 'buyer_name' => $party === null ? self::text($data['name'], 100) : null]);
            }
            if (array_key_exists('pieces', $data)) {
                $pieces = self::pieces((array) $data['pieces'], $row->isQuote(), $row->pieces->keyBy(fn (FurnitureOrderPiece $p) => (string) $p->getKey())->all());
                $row->pieces()->delete();
                self::addPieces($row, $pieces);
                $row->operation->title = self::title($pieces);
            }

            $row->load('pieces')->forceFill(self::sum($business, (int) $row->pieces->sum('paisa'), $data + ['discount_type' => $row->discount_type, 'discount_value' => $row->discount_value], $userId, $row))->save();
            $row->operation->forceFill(['party_id' => $row->party_id, 'planned_end_on' => max($row->operation->planned_start_on->toDateString(), $row->ready_on?->toDateString() ?? '')])->save();
            $after = self::snapshot($row);
            $reason = self::text($data['reason'] ?? null, 200);

            if ($before != $after) {
                $keys = array_keys(array_filter($after, fn ($v, $k) => $v != $before[$k], ARRAY_FILTER_USE_BOTH));
                (new FurnitureOrderChange)->forceFill(['order_id' => $row->getKey(), 'business_id' => $business->getKey(), 'before' => array_intersect_key($before, array_flip($keys)), 'after' => array_intersect_key($after, array_flip($keys)), 'reason' => $reason, 'created_by' => $userId])->save();
                // The sums themselves are on the page, not here.
                Audit::record('commerce.furniture.order.updated', $row->operation, summary: __('furniture_orders.audit.updated', ['code' => $row->code()], 'bn'), meta: array_filter(['fields' => $keys, 'reason' => $reason]), business: $business);
            }

            $row->isQuote() || FurnitureMoney::settle($row);

            return $order->setRawAttributes($row->getAttributes(), true)->setRelations([]);
        });
    }

    /**
     * "অর্ডার হলো": a quote becomes an order. A customer is needed: the one of the quote, or one that is given now.
     *
     * @param  array<string, mixed>  $data  party_id, or name and mobile, same_person; ready_on
     *
     * @throws FurnitureException state, price, customer
     */
    public static function order(FurnitureOrder $order, array $data, string $userId): FurnitureOrder
    {
        return DB::transaction(function () use ($order, $data) {
            $row = self::lock($order);

            if ($row->isOpen()) {
                return $order->setRawAttributes($row->getAttributes(), true);
            }

            $row->isQuote() || throw self::state($row);
            $row->load('pieces')->pieces->contains(fn (FurnitureOrderPiece $p) => $p->price_paisa === null) && throw new FurnitureException('price');
            $business = Business::query()->findOrFail($row->business_id);
            $row->party_id === null && $row->forceFill(['party_id' => self::customer($business, $data + ['name' => $row->buyer_name])->getKey(), 'buyer_name' => null]);
            $ready = self::day($data['ready_on'] ?? null, 'ready_on') ?? $row->ready_on?->toDateString();
            $row->forceFill(['state' => FurnitureOrder::ORDERED, 'ordered_on' => FurnitureOrder::today(), 'ready_on' => $ready])->save();
            $row->operation->forceFill(['party_id' => $row->party_id, 'planned_end_on' => max($row->operation->planned_start_on->toDateString(), $ready ?? '')])->save();
            Audit::record('commerce.furniture.order.ordered', $row->operation, summary: __('furniture_orders.audit.ordered', ['code' => $row->code()], 'bn'), business: $business);

            return $order->setRawAttributes($row->getAttributes(), true)->setRelations([]);
        });
    }

    /** The work goes on or back by one press: ordered, making, ready. The same press twice is no fault. @throws FurnitureException state */
    public static function step(FurnitureOrder $order, string $to): FurnitureOrder
    {
        return DB::transaction(function () use ($order, $to) {
            $row = self::lock($order);
            $row->isOpen() && in_array($to, FurnitureOrder::OPEN, true) || throw self::state($row);

            if ($row->state !== $to) {
                $today = FurnitureOrder::today();
                $days = match ($to) {
                    FurnitureOrder::ORDERED => ['started_on' => null, 'finished_on' => null],
                    FurnitureOrder::MAKING => ['started_on' => $row->started_on?->toDateString() ?? $today, 'finished_on' => null],
                    default => ['started_on' => $row->started_on?->toDateString() ?? $today, 'finished_on' => $today],
                };
                self::move($row, $to, null, $days);
                Audit::record('commerce.furniture.order.'.$to, $row->operation, summary: __('furniture_orders.audit.'.$to, ['code' => $row->code()], 'bn'), business: (string) $row->business_id);
            }

            return $order->setRawAttributes($row->getAttributes(), true)->setRelations([]);
        });
    }

    /** The customer said that sizes and design are right, or that they are not after all. @throws FurnitureException state */
    public static function fits(FurnitureOrder $order, bool $yes, string $userId): void
    {
        DB::transaction(function () use ($order, $yes, $userId) {
            $row = self::lock($order);
            $row->isQuote() || $row->isOpen() || throw self::state($row);

            if (($row->fits_on !== null) !== $yes) {
                $row->forceFill(['fits_on' => $yes ? FurnitureOrder::today() : null, 'fits_by' => $yes ? $userId : null])->save();
                Audit::record('commerce.furniture.order.fits', $row->operation, summary: __('furniture_orders.audit.'.($yes ? 'fits' : 'fits_not'), ['code' => $row->code()], 'bn'), business: (string) $row->business_id);
            }

            $order->setRawAttributes($row->getAttributes(), true)->setRelations([]);
        });
    }

    /** It is with the customer. The bill comes first (FurnitureMoney::bill does both at once); an order without anything to pay needs none. @throws FurnitureException state, bill_first */
    public static function deliver(FurnitureOrder $order, ?string $day = null): FurnitureOrder
    {
        return DB::transaction(function () use ($order, $day) {
            $row = self::lock($order);

            if ($row->state !== FurnitureOrder::DELIVERED) {
                $row->isOpen() || throw self::state($row);
                $row->isBilled() || throw new FurnitureException('bill_first');
                self::delivered($row, $day ?? FurnitureOrder::today());
            }

            return $order->setRawAttributes($row->getAttributes(), true)->setRelations([]);
        });
    }

    /** "ডেলিভারি হয়নি": it was written by mistake; the bill stays. @throws FurnitureException state */
    public static function undoDelivery(FurnitureOrder $order): void
    {
        DB::transaction(function () use ($order) {
            $row = self::lock($order);
            $row->state === FurnitureOrder::DELIVERED || throw self::state($row);
            self::undelivered($row);
            $order->setRawAttributes($row->getAttributes(), true)->setRelations([]);
        });
    }

    /** A quote that was not taken is put away. An order is called off with its money: FurnitureMoney::callOff(). @throws FurnitureException state */
    public static function decline(FurnitureOrder $order, ?string $reason): void
    {
        DB::transaction(function () use ($order, $reason) {
            $row = self::lock($order);

            if ($row->state !== FurnitureOrder::CANCELLED) {
                $row->isQuote() || throw self::state($row);
                self::move($row, FurnitureOrder::CANCELLED, self::text($reason, 200), ['cancel_reason' => self::text($reason, 200), 'cancelled_at' => now()]);
                Audit::record('commerce.furniture.order.declined', $row->operation, summary: __('furniture_orders.audit.declined', ['code' => $row->code()], 'bn'), business: (string) $row->business_id);
            }

            $order->setRawAttributes($row->getAttributes(), true)->setRelations([]);
        });
    }

    /** An old quote or order as a new quote for the same customer, with the pieces and prices as they stand there; no discount, no day, no pictures. @throws FurnitureException */
    public static function copy(Business $business, FurnitureOrder $order, string $formKey, string $userId): FurnitureOrder
    {
        $order->load('pieces');

        return self::create($business, [
            'form_key' => $formKey, 'quote' => true, 'party_id' => $order->party_id, 'name' => $order->buyer_name, 'note' => $order->note, 'place' => $order->place,
            'pieces' => $order->pieces->map(fn (FurnitureOrderPiece $p) => $p->only(['what', 'qty', 'length', 'width', 'height', 'unit', 'wood', 'finish', 'design', 'price_paisa']))->all(),
        ], $userId);
    }

    /** Inside a transaction that has the lock; FurnitureMoney calls it with the bill. */
    public static function delivered(FurnitureOrder $row, string $day): void
    {
        // The operation goes through "active", as its transitions want it.
        FurnitureOrder::OPERATION[$row->state] === 'planned' && Operations::transition($row->operation, 'active', $day, null, true);
        self::move($row, FurnitureOrder::DELIVERED, null, ['delivered_on' => $day, 'started_on' => $row->started_on?->toDateString() ?? $day, 'finished_on' => min($row->finished_on?->toDateString() ?? $day, $day)], $day);
        Audit::record('commerce.furniture.order.delivered', $row->operation, summary: __('furniture_orders.audit.delivered', ['code' => $row->code()], 'bn'), business: (string) $row->business_id);
    }

    /** Inside a transaction that has the lock. */
    public static function undelivered(FurnitureOrder $row): void
    {
        self::move($row, FurnitureOrder::READY, (string) __('furniture_orders.papers.undelivered', ['code' => $row->code()], 'bn'), ['delivered_on' => null]);
        Audit::record('commerce.furniture.order.undelivered', $row->operation, summary: __('furniture_orders.audit.undelivered', ['code' => $row->code()], 'bn'), business: (string) $row->business_id);
    }

    /** The operation and the row go to another state together. Inside a transaction that has the lock. @param array<string, mixed> $more */
    public static function move(FurnitureOrder $row, string $state, ?string $reason = null, array $more = [], ?string $day = null): void
    {
        $row->operation->status === FurnitureOrder::OPERATION[$state] || Operations::transition($row->operation, FurnitureOrder::OPERATION[$state], $day, $reason, true);
        $row->forceFill(['state' => $state] + $more)->save();
    }

    /** The order as it is now, for nobody else until the transaction ends. */
    public static function lock(FurnitureOrder $order): FurnitureOrder
    {
        Business::query()->whereKey($order->business_id)->lockForUpdate()->first();

        return FurnitureOrder::query()->withoutGlobalScope('business')->whereKey($order->getKey())->lockForUpdate()->firstOrFail()->load(['operation', 'party']);
    }

    /** The owner deletes the account: words about customers and the pictures in the closed workshops go; days and sums stay with the books. */
    public static function forget(string $userId): void
    {
        $closed = DB::table('businesses')->where('owner_id', $userId)->where('status', 'closed')->select('id');
        $ids = fn () => DB::table('furniture_orders')->whereIn('business_id', clone $closed)->select('id');
        OrderPhotos::remove(DB::table('furniture_order_photos')->whereIn('business_id', clone $closed)->pluck('path')->all());
        DB::table('furniture_order_photos')->whereIn('business_id', clone $closed)->delete();
        DB::table('furniture_orders')->whereIn('business_id', clone $closed)->update(['buyer_name' => null, 'place' => null, 'note' => null, 'cancel_reason' => null]);
        DB::table('furniture_order_pieces')->whereIn('order_id', $ids())->update(['design' => null]);
        DB::table('furniture_order_changes')->whereIn('order_id', $ids())->update(['before' => '{}', 'after' => '{}', 'reason' => null]);
    }

    // -------------------------------------------------------------- reading

    /** @return Builder<FurnitureOrder> */
    public static function query(Business $business): Builder
    {
        return FurnitureOrder::query()->withoutGlobalScope('business')->where('furniture_orders.business_id', $business->getKey());
    }

    /** One of this business, or 404. */
    public static function find(Business $business, string $id): FurnitureOrder
    {
        return (Str::isUuid($id) ? self::query($business)->with(['operation', 'party', 'pieces'])->find($id) : null) ?? abort(404);
    }

    /** By its number, what was ordered, or the name or mobile of the customer. @return Builder<FurnitureOrder> */
    public static function search(Business $business, string $words): Builder
    {
        $words = trim((string) BanglaInput::digits($words));
        $digits = ltrim((string) preg_replace('/\D/', '', $words), '0');
        $like = '%'.addcslashes(mb_strtolower($words), '\\%_').'%';

        return self::query($business)->where(fn ($q) => $q->whereHas('operation', fn ($o) => $o->whereRaw('lower(code) like ?', [$like])->orWhereRaw('lower(title) like ?', [$like]))
            ->orWhereHas('party', fn ($p) => $p->whereRaw('lower(name) like ?', [$like])->when(strlen($digits) >= 4, fn ($w) => $w->orWhere('mobile', 'like', '%'.$digits.'%'))));
    }

    /** Orders whose day is over and that are not delivered. @return Builder<FurnitureOrder> */
    public static function late(Business $business): Builder
    {
        return self::query($business)->whereIn('state', FurnitureOrder::OPEN)->where('ready_on', '<', FurnitureOrder::today());
    }

    /** What was agreed, as the history keeps it. @return array<string, mixed> */
    public static function snapshot(FurnitureOrder $row): array
    {
        return [
            'pieces' => $row->pieces->map(fn (FurnitureOrderPiece $p) => ['text' => implode(' · ', array_filter([$p->what, $p->words('bn')], filled(...))), 'qty' => $p->qty, 'price' => $p->price_paisa])->values()->all(),
            'discount' => $row->discount_paisa, 'total' => $row->total_paisa, 'ready_on' => $row->ready_on?->toDateString(), 'valid_until' => $row->valid_until?->toDateString(),
        ];
    }

    // --------------------------------------------------------------- inside

    private static function state(FurnitureOrder $row): FurnitureException
    {
        return $row->isBilled() && $row->state !== FurnitureOrder::CANCELLED ? new FurnitureException('billed') : new FurnitureException('state', ['state' => $row->stateLabel()]);
    }

    /** @return array<string, mixed> @throws FurnitureException */
    private static function facts(array $data, ?FurnitureOrder $row = null): array
    {
        $valid = self::day($data['valid_until'] ?? null, 'valid_until');
        // One that is over already stays as it was written.
        $valid !== null && $valid < FurnitureOrder::today() && $valid !== $row?->valid_until?->toDateString() && throw new FurnitureException('valid_past', [], 'valid_until');

        return ['ready_on' => self::day($data['ready_on'] ?? null, 'ready_on'), 'valid_until' => $valid, 'place' => self::text($data['place'] ?? null, 300), 'note' => self::text($data['note'] ?? null, 500)];
    }

    /**
     * @param  list<array<string, mixed>>  $given
     * @param  array<string, FurnitureOrderPiece>  $old  by id
     * @return list<array<string, mixed>>
     *
     * @throws FurnitureException pieces, pieces_many, what, qty, price, price_big
     */
    private static function pieces(array $given, bool $quote, array $old = []): array
    {
        $out = [];

        foreach ($given as $at => $one) {
            $at = $one['at'] ?? $at;
            $was = $old[(string) ($one['id'] ?? '')] ?? null;
            $words = fn (string $k, int $most) => self::text($one[$k] ?? null, $most);
            $what = $words('what', 80);

            // A row nobody wrote in, or one that is taken off.
            if (! empty($one['gone']) || ($what === null && ! array_filter(['length', 'width', 'height', 'wood', 'finish', 'design', 'price_paisa'], fn ($k) => filled($one[$k] ?? null)))) {
                continue;
            }

            $what ?? throw new FurnitureException('what', [], "pieces.$at.what");
            $qty = (int) ($one['qty'] ?? 1);
            $qty >= 1 && $qty <= (int) FurnitureSettings::get('qty_max') || throw new FurnitureException('qty', ['name' => $what], "pieces.$at.qty");
            // Who does not see prices types none: what was agreed stays.
            $price = array_key_exists('price_paisa', $one) ? ($one['price_paisa'] === null ? null : (int) $one['price_paisa']) : $was?->price_paisa;
            $price === null && ! $quote && throw new FurnitureException('price', [], "pieces.$at.price");
            $price !== null && ($price < 0 || $price > (int) FurnitureSettings::get('price_max') * 100) && throw new FurnitureException('price_big', ['name' => $what], "pieces.$at.price");
            $out[] = ['what' => $what, 'qty' => $qty, 'length' => $words('length', 24), 'width' => $words('width', 24), 'height' => $words('height', 24), 'unit' => ($one['unit'] ?? null) === 'ft' ? 'ft' : 'inch', 'wood' => $words('wood', 80), 'finish' => $words('finish', 80), 'design' => $words('design', 300), 'price_paisa' => $price, 'paisa' => ($price ?? 0) * $qty] + ($was === null ? [] : ['id' => (string) $was->getKey()]);
        }

        $out === [] && throw new FurnitureException('pieces', [], 'pieces.0.what');
        count($out) > (int) FurnitureSettings::get('pieces_max') && throw new FurnitureException('pieces_many', ['n' => Display::number((int) FurnitureSettings::get('pieces_max'))]);

        return $out;
    }

    /** @param list<array<string, mixed>> $pieces */
    private static function addPieces(FurnitureOrder $row, array $pieces): void
    {
        foreach ($pieces as $i => $columns) {
            (new FurnitureOrderPiece)->forceFill($columns + ['order_id' => $row->getKey(), 'business_id' => $row->business_id, 'position' => $i])->save();
        }
    }

    /** "খাট (2), আলমারি": no size and no price. @param list<array<string, mixed>> $pieces */
    private static function title(array $pieces): string
    {
        return mb_substr(implode(', ', array_map(fn (array $p) => $p['what'].($p['qty'] > 1 ? ' ('.$p['qty'].')' : ''), $pieces)), 0, 100);
    }

    /** @return array<string, mixed> columns of the order @throws FurnitureException discount_over|\App\Modules\Sales\Support\SalesException */
    private static function sum(Business $business, int $goods, array $data, string $userId, ?FurnitureOrder $row = null): array
    {
        [$type, $value] = [($data['discount_type'] ?? null) === 'percent' ? 'percent' : 'amount', blank($data['discount_value'] ?? null) || (float) $data['discount_value'] <= 0 ? null : (string) $data['discount_value']];
        $discount = SaleBuilder::discount($type, $value, $goods);

        if ($discount > $goods || ($type === 'percent' && (float) $value > 100)) {
            throw new FurnitureException('discount_over', [], 'discount_value');
        }

        // What somebody else agreed to before is not asked about again, as long as it is no bigger part.
        $same = $row !== null && $row->discount_paisa > 0 && ($type === 'percent' && $row->discount_type === 'percent' ? (float) $value <= (float) $row->discount_value : $discount * max(1, $row->goods_paisa) <= $row->discount_paisa * $goods);
        $discount > 0 && ! $same && DiscountLimits::check($business, $userId, $goods, $discount);

        return ['goods_paisa' => $goods, 'discount_type' => $type, 'discount_value' => $value, 'discount_paisa' => $discount, 'discount_by' => $discount === 0 ? null : ($same ? $row->discount_by : $userId), 'total_paisa' => $goods - $discount];
    }

    /** @throws FurnitureException */
    private static function customer(Business $business, array $data): Party
    {
        try {
            return Customers::of($business, $data);
        } catch (TailorException $e) {
            throw new FurnitureException('party_'.$e->reason(), $e->values, $e->field);
        }
    }

    /** @throws FurnitureException day */
    private static function day(mixed $value, string $field): ?string
    {
        return blank($value) ? null : (is_string($value) && preg_match('/^20\d\d-\d\d-\d\d$/', $value) === 1 ? $value : throw new FurnitureException('day', [], $field));
    }

    private static function text(mixed $value, int $max): ?string
    {
        $value = is_string($value) ? trim($value) : '';

        return $value === '' ? null : mb_substr($value, 0, $max);
    }
}
