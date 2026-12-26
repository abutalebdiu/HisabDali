<?php

namespace App\Modules\TailorOrders\Support;

use App\Models\Business;
use App\Models\Operation;
use App\Modules\Items\Models\Item;
use App\Modules\Ledger\Support\Money;
use App\Modules\Operations\Support\Operations;
use App\Modules\Operations\Support\StatusFlow;
use App\Modules\Parties\Models\Party;
use App\Modules\Sales\Support\DiscountLimits;
use App\Modules\Sales\Support\SaleBuilder;
use App\Modules\Sales\Support\SalesBook;
use App\Modules\Sales\Support\SalesForms;
use App\Modules\Sales\Support\SalesService;
use App\Modules\Stock\Support\ItemUnits;
use App\Modules\Stock\Support\Num;
use App\Modules\TailorMeasures\Models\TailorGarment;
use App\Modules\TailorMeasures\Support\Customers;
use App\Modules\TailorMeasures\Support\Figures;
use App\Modules\TailorMeasures\Support\Garments;
use App\Modules\TailorMeasures\Support\Measures;
use App\Modules\TailorMeasures\Support\TailorException;
use App\Modules\TailorMeasures\Support\TailorSettings;
use App\Modules\TailorOrders\Models\TailorBill;
use App\Modules\TailorOrders\Models\TailorLine;
use App\Modules\TailorOrders\Models\TailorOrder;
use App\Modules\TailorOrders\Models\TailorPiece;
use App\Support\Audit\Audit;
use App\Support\BanglaInput;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M62.02 The only writer of tailor_orders, their lines and pieces when they
 * are taken, changed and called off. The steps of the pieces are
 * App\Modules\TailorWork\Support\Work, the money OrderMoney.
 *
 *  - The charge is that of the list; another one is written only by who may
 *    set prices (own_price). A discount counts against the limit of the
 *    person. An order keeps its charges whatever happens to the list.
 *  - Cloth out of the stock is sold with the order, so the stock goes down
 *    that day.
 *  - The measurements of a line are an encrypted copy: later changes of the
 *    customer's measurements do not touch the order.
 *  - A tag ("123-2") belongs to one piece for ever.
 *  - Locks: the order before anything else of it (lock()); the running number
 *    has a lock of its own.
 *
 * Added by hand (batch 37).
 */
final class Orders
{
    // -------------------------------------------------------------- writing

    /**
     * An order is taken. The same form sent twice gives the first order back.
     *
     * @param  array<string, mixed>  $data  form_key; party_id, or name and mobile; lines: list of [garment_id, for_whom, pieces, price_paisa (null = the list), model,
     *                                      cloth (own|shop), cloth_words, swatch, cloth_item_id, cloth_qty, cloth_rate_paisa, figures (typed), sit]; own_price, own_figures (bool: this person may write them);
     *                                      trial_on, due_on (empty = proposeDue()), urgent, urgent_paisa, discount_type, discount_value, notes; amount and account_id (money now), override_reason
     *
     * @throws TailorException|\App\Modules\Sales\Support\SalesException
     */
    public static function create(Business $business, array $data, string $userId): TailorOrder
    {
        return DB::transaction(function () use ($business, $data, $userId) {
            $key = is_string($data['form_key'] ?? null) && Str::isUuid($data['form_key']) ? strtolower($data['form_key']) : throw new TailorException('tailor_orders.form');
            // One at a time in a business: the form, the running number, the customer.
            DB::select('select pg_advisory_xact_lock(hashtext(?))', ['tailor.order:'.$business->getKey()]);

            if (($before = self::query($business)->where('form_key', $key)->first()) !== null) {
                return $before;
            }

            $lines = self::lines($business, array_values((array) ($data['lines'] ?? [])), (bool) ($data['own_price'] ?? false));
            $party = Customers::of($business, $data);
            $today = OrderMoney::today();
            $due = filled($data['due_on'] ?? null) ? (string) $data['due_on'] : self::proposeDue($business, array_column($lines, 'garment'));
            $trial = filled($data['trial_on'] ?? null) ? (string) $data['trial_on'] : null;
            self::days($today, $trial, $due);
            $sum = self::sum($business, $lines, $data, $userId);

            $row = new TailorOrder;
            $row->forceFill([
                'business_id' => $business->getKey(), 'serial' => 1 + (int) TailorOrder::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->max('serial'), 'state' => TailorOrder::PLANNED, 'party_id' => $party->getKey(),
                'taken_on' => $today, 'taken_at' => now(), 'trial_on' => $trial, 'due_on' => $due, 'notes' => self::text($data['notes'] ?? null, 500), 'form_key' => $key, 'created_by' => $userId,
            ] + $sum);
            $operation = Operations::create($business, Operation::TAILOR_ORDER, ['title' => mb_substr($row->serial.' '.$party->name, 0, 120), 'planned_start_on' => $today, 'planned_end_on' => $due, 'party_id' => $party->getKey()], $userId);
            $row->forceFill(['id' => $operation->getKey(), 'operation_id' => $operation->getKey()])->setRelation('operation', $operation)->setRelation('party', $party)->save();

            foreach ($lines as $i => $line) {
                [$figures, $day] = self::figures($business, $party, $line, (bool) ($data['own_figures'] ?? false), $userId, "lines.{$line['at']}.figures");
                $one = new TailorLine;
                $one->forceFill([
                    'order_id' => $row->getKey(), 'business_id' => $business->getKey(), 'position' => $i, 'garment_id' => $line['garment']->getKey(), 'name' => $line['garment']->name_bn, 'for_whom' => $line['who'], 'pieces' => $line['pieces'],
                    'list_paisa' => $line['list'], 'price_paisa' => $line['price'], 'model' => $line['model'], 'cloth' => $line['cloth'], 'cloth_words' => $line['cloth_words'], 'swatch' => $line['swatch'], 'cloth_item_id' => $line['item']?->getKey(), 'figures' => $figures, 'measured_on' => $day,
                ])->save();
                self::addPieces($row, $one, $line['pieces']);
            }

            $row->save();
            $paisa = filled($data['amount'] ?? null) ? Money::toPaisa((string) $data['amount']) : 0;
            // The money first, so that the credit limit sees what is really owed.
            $paisa > 0 && OrderMoney::collect($row, $paisa, $data['account_id'] ?? null, $key, $userId);
            self::sellCloth($business, $row, $lines, $data, $userId);

            if ($paisa > 0) {
                OrderMoney::settle($row);

                if (($over = OrderMoney::figures($row)['over']) > 0) {
                    throw new TailorException('tailor_orders.over_left', ['left' => Money::show($paisa - $over)], 'paid');
                }
            }

            Audit::record('commerce.tailoring.order.created', $operation, summary: __('tailor_orders.audit.created', ['code' => $operation->code, 'n' => array_sum(array_column($lines, 'pieces')), 'total' => Money::toTaka($row->total_paisa)], 'bn'), business: $business);

            return $row->load(['lines.garment', 'pieces']);
        });
    }

    /**
     * Days, model, charge, discount and measurements, and how many pieces, as long as nothing of it is billed or cut.
     *
     * @param  array<string, mixed>  $data  as create(); lines by line id: [pieces, price_paisa, model, cloth_words, swatch, figures, sit]; a key that is not there stays
     *
     * @throws TailorException state, billed, cut|\App\Modules\Sales\Support\SalesException
     */
    public static function change(TailorOrder $order, array $data, string $userId): TailorOrder
    {
        return DB::transaction(function () use ($order, $data, $userId) {
            $row = self::lock($order);
            self::open($row);
            $row->load(['lines.garment', 'pieces', 'party']);
            $business = Business::query()->findOrFail($row->business_id);
            $facts = fn () => ['lines' => $row->lines->map(fn (TailorLine $l) => $l->name.' x '.$l->pieces.' @ '.Money::toTaka($l->price_paisa))->implode('; '), 'trial_on' => $row->trial_on?->toDateString(), 'due_on' => $row->due_on->toDateString(), 'urgent_paisa' => $row->urgent_paisa, 'discount_paisa' => $row->discount_paisa, 'total_paisa' => $row->total_paisa];
            $before = $facts();
            $billed = $row->bills()->where('state', TailorBill::OPEN)->exists();
            $figures = false;

            foreach ($row->lines as $line) {
                $given = (array) (($data['lines'] ?? [])[(string) $line->getKey()] ?? []);
                $at = 'lines.'.$line->getKey();

                if (isset($given['pieces']) && (int) $given['pieces'] !== $line->pieces) {
                    self::resize($row, $line, (int) $given['pieces'], $at);

                    if (! $line->exists) {
                        continue;
                    }
                }
                if (isset($given['price_paisa']) && (int) $given['price_paisa'] !== $line->price_paisa) {
                    empty($data['own_price']) && throw new TailorException('tailor_orders.price_right', ['name' => $line->name], $at.'.price');
                    $row->pieces->where('line_id', $line->getKey())->contains(fn (TailorPiece $p) => $p->bill_id !== null) && throw new TailorException('tailor_orders.billed', [], $at.'.price');
                    $line->forceFill(['price_paisa' => (int) $given['price_paisa']]);
                }

                array_key_exists('model', $given) && $line->forceFill(['model' => self::text($given['model'], 300)]);
                array_key_exists('cloth_words', $given) && $line->forceFill(['cloth_words' => self::text($given['cloth_words'], 200), 'swatch' => ! empty($given['swatch'])]);

                if (! empty($data['own_figures']) && ($set = Figures::of($line->garment, (array) ($given['figures'] ?? []), $given['sit'] ?? null, $at.'.figures')) !== null && $set != $line->figures) {
                    $kept = Measures::save($business, $row->party, $line->garment, (string) $line->for_whom, $set, null, $userId);
                    $line->forceFill(['figures' => $set, 'measured_on' => $kept->measured_on]);
                    $figures = true;
                }

                $line->isDirty() && $line->save();
            }

            $row->load(['lines.garment', 'pieces']);

            if ($row->pieces->isEmpty()) {
                throw new TailorException('tailor_orders.empty', [], 'lines');
            }

            $trial = array_key_exists('trial_on', $data) ? ($data['trial_on'] ?: null) : $row->trial_on?->toDateString();
            $due = filled($data['due_on'] ?? null) ? (string) $data['due_on'] : $row->due_on->toDateString();

            // What was agreed before may be over by now; only a new day is asked about.
            if ($trial !== $row->trial_on?->toDateString() || $due !== $row->due_on->toDateString()) {
                self::days($row->taken_on->toDateString(), $trial, $due);
            }

            $money = self::sum($business, $row->lines->map(fn (TailorLine $l) => ['price' => $l->price_paisa, 'pieces' => $l->pieces, 'name' => $l->name])->all(), $data + ['urgent' => $row->urgent, 'urgent_paisa' => $row->urgent_paisa, 'discount_type' => $row->discount_type, 'discount_value' => $row->discount_value], $userId, $row);

            if ($billed && ($money['urgent_paisa'] !== $row->urgent_paisa || $money['discount_type'] !== $row->discount_type || (float) $money['discount_value'] !== (float) $row->discount_value)) {
                throw new TailorException('tailor_orders.billed', [], 'discount_value');
            }

            $row->forceFill($money + ['trial_on' => $trial, 'due_on' => $due] + (array_key_exists('notes', $data) ? ['notes' => self::text($data['notes'], 500)] : []))->save();
            $row->operation->forceFill(['planned_end_on' => $due])->save();
            \App\Modules\TailorWork\Support\Work::follow($row);
            OrderMoney::settle($row);
            $changes = Audit::compare($before, $facts());

            if ($changes !== [] || $figures) {
                Audit::record('commerce.tailoring.order.updated', $row->operation, summary: __('tailor_orders.audit.changed', ['code' => $row->code()], 'bn'), changes: $changes, business: $business);
            }

            return $order->setRawAttributes($row->getAttributes(), true);
        });
    }

    /**
     * The order is called off. Before anything is cut the cloth of the shop comes back with the common return. Then he says what he
     * charges for work that was done, and what of the money goes back; the rest stays for the customer or is kept as an income.
     *
     * @param  array<string, mixed>  $data  form_key, reason, cloth_back (bool), charge_paisa, back_paisa, rest (later|keep), account_id, override_reason
     *
     * @throws TailorException state, given, reason, cut, back_over|\App\Modules\Sales\Support\SalesException
     */
    public static function cancel(TailorOrder $order, array $data, string $userId): TailorOrder
    {
        return DB::transaction(function () use ($order, $data, $userId) {
            $row = self::lock($order);

            if ($row->state === TailorOrder::CANCELLED) {
                return $order->setRawAttributes($row->getAttributes(), true);
            }

            self::open($row);
            $business = Business::query()->findOrFail($row->business_id);
            $reason = self::text($data['reason'] ?? null, 200);
            $key = is_string($data['form_key'] ?? null) && Str::isUuid($data['form_key']) ? strtolower($data['form_key']) : throw new TailorException('tailor_orders.form');

            if ($reason === null || mb_strlen($reason) < 3) {
                throw new TailorException('tailor_orders.reason', [], 'reason');
            }
            if ($row->bills()->where('state', TailorBill::OPEN)->exists() || $row->pieces()->where('step', TailorPiece::GIVEN)->exists()) {
                throw new TailorException('tailor_orders.given', [], 'reason');
            }

            if (! empty($data['cloth_back']) && $row->clothVoucher?->status === SalesBook::POSTED) {
                if ($row->pieces()->where('step', '!=', TailorPiece::NEW)->exists()) {
                    throw new TailorException('tailor_orders.cut', [], 'cloth_back');
                }

                $lines = SalesBook::lines($row->clothVoucher, 'item');
                $gone = SalesBook::returned($lines->pluck('id')->map(fn ($id) => (string) $id)->all());
                $back = $lines->mapWithKeys(fn ($l) => [(string) $l->id => ['qty' => Num::format(max(0, Num::parse((string) $l->qty, Num::QTY) - ($gone[(string) $l->id]['qty'] ?? 0)), 3)]])->filter(fn ($l) => (float) $l['qty'] > 0)->all();
                $back !== [] && SalesService::createReturn($business, $row->clothVoucher, ['voucher_date' => OrderMoney::today(), 'return_reason' => __('tailor_orders.papers.cloth_back', ['n' => $row->serial], 'bn'), 'lines' => $back], $userId);
            }

            $charge = max(0, (int) ($data['charge_paisa'] ?? 0));
            $charge > 0 && OrderMoney::chargeWork($business, $row, $charge, $key, $data['override_reason'] ?? null, $userId);
            Operations::transition($row->operation, TailorOrder::CANCELLED, null, $reason, true);
            $row->forceFill(['state' => TailorOrder::CANCELLED, 'cancel_reason' => $reason, 'cancelled_at' => now()])->save();
            Audit::record('commerce.tailoring.order.cancelled', $row->operation, summary: __('tailor_orders.audit.cancelled', ['code' => $row->code()], 'bn'), meta: ['reason' => $reason], business: $business);
            OrderMoney::settle($row);
            $back = max(0, (int) ($data['back_paisa'] ?? 0));
            $back > 0 && OrderMoney::giveBack($row, $back, $data['account_id'] ?? null, $userId);

            if (($data['rest'] ?? 'later') === 'keep' && ($over = OrderMoney::figures($row)['over']) > 0) {
                OrderMoney::keep($row, $over, $userId);
            }

            return $order->setRawAttributes($row->getAttributes(), true);
        });
    }

    /** The order as it is now, for nobody else until the transaction ends. */
    public static function lock(TailorOrder $order): TailorOrder
    {
        return TailorOrder::query()->withoutGlobalScope('business')->whereKey($order->getKey())->lockForUpdate()->firstOrFail()->load('operation');
    }

    /** The owner deletes the account: words about customers and who sewed what in the closed shops go; charges and days stay with the books. The measurements are erased by Measures::forget(). */
    public static function forget(string $userId): void
    {
        $closed = DB::table('businesses')->where('owner_id', $userId)->where('status', 'closed')->select('id');
        DB::table('tailor_orders')->whereIn('business_id', clone $closed)->update(['notes' => null, 'cancel_reason' => null]);
        DB::table('tailor_order_lines')->whereIn('business_id', clone $closed)->update(['for_whom' => '', 'model' => null, 'cloth_words' => null]);
        DB::table('tailor_pieces')->whereIn('business_id', clone $closed)->update(['worker_name' => null, 'worker_party_id' => null, 'fix_note' => null]);
    }

    // -------------------------------------------------------------- reading

    /** @return Builder<TailorOrder> */
    public static function query(Business $business): Builder
    {
        return TailorOrder::query()->withoutGlobalScope('business')->where('tailor_orders.business_id', $business->getKey());
    }

    /** By a tag, the running number, the number of the operation, a mobile or a name of the customer. @return Builder<TailorOrder> */
    public static function search(Business $business, string $words): Builder
    {
        $words = trim((string) BanglaInput::digits($words));

        if (preg_match('/^#?0*(\d{1,9})(?:\s*[-–\/.]\s*\d{1,4})?$/u', $words, $m) === 1 && strlen($m[1]) < 7) {
            return self::query($business)->where('serial', (int) $m[1]);
        }

        $digits = ltrim((string) preg_replace('/\D/', '', $words), '0');
        $like = '%'.addcslashes(mb_strtolower($words), '\\%_').'%';

        return self::query($business)->where(fn ($q) => $q->whereHas('operation', fn ($o) => $o->whereRaw('lower(code) like ?', [$like]))
            ->orWhereHas('party', fn ($p) => $p->whereRaw('lower(name) like ?', [$like])->when(strlen($digits) >= 4, fn ($w) => $w->orWhere('mobile', 'like', '%'.$digits.'%'))));
    }

    /**
     * The day clothes are usually ready: the days of the longest kind, not on a closed day, and not on a day that is full.
     *
     * @param  iterable<TailorGarment>  $garments
     */
    public static function proposeDue(Business $business, iterable $garments): string
    {
        $set = TailorSettings::of($business);
        $closed = array_map(intval(...), (array) $set['closed_days']);
        $day = CarbonImmutable::parse(OrderMoney::today())->addDays((int) collect($garments)->max('days'));
        $most = (int) $set['day_orders'];
        $busy = $most > 0 ? self::dueDays($business) : [];

        for ($i = 0; $i < 60 && (in_array($day->dayOfWeek, $closed, true) || ($most > 0 && ($busy[$day->toDateString()] ?? 0) >= $most)); $i++) {
            $day = $day->addDay();
        }

        return $day->toDateString();
    }

    /** Orders to be delivered by day, from today on. @return array<string, int> */
    public static function dueDays(Business $business, int $days = 400): array
    {
        $today = CarbonImmutable::parse(OrderMoney::today());

        return self::query($business)->whereIn('state', TailorOrder::OPEN)->whereBetween('due_on', [$today->toDateString(), $today->addDays($days)->toDateString()])->groupBy('due_on')->orderBy('due_on')->selectRaw('due_on::text as day, count(*) as n')->toBase()->pluck('n', 'day')->map(fn ($n) => (int) $n)->all();
    }

    // --------------------------------------------------------------- inside

    /**
     * @param  list<array<string, mixed>>  $given
     * @return list<array<string, mixed>>
     *
     * @throws TailorException empty, many_lines, garment, qty, price_right, no_price, cloth_item, cloth_qty, cloth_rate, many_pieces
     */
    private static function lines(Business $business, array $given, bool $ownPrice): array
    {
        $most = (int) TailorSettings::get('lines_max');

        if ($given === [] || count($given) > $most) {
            throw new TailorException($given === [] ? 'tailor_orders.empty' : 'tailor_orders.many_lines', ['n' => Display::number($most)], 'lines');
        }

        $garments = Garments::of($business)->keyBy(fn (TailorGarment $g) => (string) $g->getKey());
        $out = [];

        foreach ($given as $i => $one) {
            $at = $one['at'] ?? $i;
            $garment = $garments->get((string) ($one['garment_id'] ?? '')) ?? throw new TailorException('tailor_orders.garment', [], "lines.$at.garment_id");
            $pieces = (int) ($one['pieces'] ?? 1);
            $price = isset($one['price_paisa']) ? (int) $one['price_paisa'] : $garment->wage_paisa;

            if ($pieces < 1) {
                throw new TailorException('tailor_orders.qty', ['name' => $garment->label()], "lines.$at.pieces");
            }
            if ($price === null) {
                throw new TailorException($ownPrice ? 'tailor_orders.no_price_own' : 'tailor_orders.no_price', ['name' => $garment->label()], "lines.$at.price");
            }
            if ($price !== $garment->wage_paisa && ! $ownPrice) {
                throw new TailorException('tailor_orders.price_right', ['name' => $garment->label()], "lines.$at.price");
            }

            $line = ['at' => $at, 'garment' => $garment, 'name' => $garment->name_bn, 'who' => Measures::who($one['for_whom'] ?? ''), 'pieces' => $pieces, 'list' => $garment->wage_paisa, 'price' => $price, 'model' => self::text($one['model'] ?? null, 300),
                'cloth' => ($one['cloth'] ?? 'own') === 'shop' ? 'shop' : 'own', 'cloth_words' => self::text($one['cloth_words'] ?? null, 200), 'swatch' => ! empty($one['swatch']), 'item' => null, 'typed' => (array) ($one['figures'] ?? []), 'sit' => $one['sit'] ?? null];
            $out[] = $line['cloth'] === 'shop' ? self::clothOf($business, $one, $at) + $line : $line;
        }

        if (array_sum(array_column($out, 'pieces')) > ($max = (int) TailorSettings::get('pieces_max'))) {
            throw new TailorException('tailor_orders.many_pieces', ['n' => Display::number($max)], 'lines');
        }

        return $out;
    }

    /** Cloth out of the stock. @return array<string, mixed> item, unit_id, cloth_qty, cloth_rate */
    private static function clothOf(Business $business, array $one, int|string $at): array
    {
        $id = $one['cloth_item_id'] ?? null;
        $item = Str::isUuid($id) ? Item::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('status', Item::ACTIVE)->where('item_type', '!=', 'service')->with(['baseUnit', 'packUnit'])->find($id) : null;
        $item ?? throw new TailorException('tailor_orders.cloth_item', [], "lines.$at.cloth_item_id");
        $qty = Num::parse((string) ($one['cloth_qty'] ?? '0'), Num::QTY);

        if ($qty <= 0) {
            throw new TailorException('tailor_orders.cloth_qty', ['name' => $item->name], "lines.$at.cloth_qty");
        }

        $rate = isset($one['cloth_rate_paisa']) ? (int) $one['cloth_rate_paisa'] : ($item->sell_price === null ? null : Money::toPaisa(SaleBuilder::taka($item->sell_price)));

        if ($rate === null || $rate <= 0) {
            throw new TailorException('tailor_orders.cloth_rate', ['name' => $item->name], "lines.$at.cloth_rate");
        }

        return ['item' => $item, 'unit_id' => ItemUnits::defaultUnit($item, $business) ?? (string) $item->base_unit_id, 'cloth_qty' => Num::format($qty, 3), 'cloth_rate' => $rate];
    }

    private static function sellCloth(Business $business, TailorOrder $row, array $lines, array $data, string $userId): void
    {
        $rows = array_values(array_filter($lines, fn (array $l) => $l['item'] !== null));

        if ($rows === []) {
            return;
        }

        $store = SalesForms::defaultStore($business);
        [$voucher] = SalesService::createSale($business, [
            'party_id' => (string) $row->party_id, 'voucher_date' => OrderMoney::today(), 'notes' => __('tailor_orders.papers.cloth', ['n' => $row->serial], 'bn'), 'override_reason' => $data['override_reason'] ?? null,
            'items' => array_map(fn (array $l) => ['item_id' => (string) $l['item']->getKey(), 'unit_id' => $l['unit_id'], 'qty' => $l['cloth_qty'], 'rate' => Money::toTaka($l['cloth_rate']), 'stock_location_id' => $l['item']->track_stock ? $store : null], $rows),
            'extra_meta' => ['tailor_order_id' => (string) $row->getKey(), 'tailor_order_number' => (string) $row->serial],
        ], $userId);
        $row->forceFill(['cloth_voucher_id' => $voucher->getKey()])->save();
    }

    /** What was typed, else the last measurements of this person. @return array{0: ?array<string, mixed>, 1: ?string} */
    private static function figures(Business $business, Party $party, array $line, bool $may, string $userId, string $field): array
    {
        $typed = $may ? Figures::of($line['garment'], $line['typed'], $line['sit'], $field) : null;

        if ($typed !== null) {
            return [$typed, Measures::save($business, $party, $line['garment'], $line['who'], $typed, null, $userId)->measured_on->toDateString()];
        }

        $last = Measures::last($business, (string) $party->getKey(), (string) $line['garment']->getKey(), $line['who']);

        return [$last?->figures, $last?->measured_on?->toDateString()];
    }

    /** @param list<array{price: int, pieces: int, name: string}> $lines @return array<string, mixed> columns of the order @throws TailorException discount_over, urgent_sum|\App\Modules\Sales\Support\SalesException */
    private static function sum(Business $business, array $lines, array $data, string $userId, ?TailorOrder $order = null): array
    {
        $sewing = array_sum(array_map(fn (array $l) => $l['price'] * $l['pieces'], $lines));
        $urgent = ! empty($data['urgent']);
        $extra = $urgent ? max(0, (int) ($data['urgent_paisa'] ?? 0)) : 0;
        [$type, $value] = [($data['discount_type'] ?? null) === 'percent' ? 'percent' : 'amount', blank($data['discount_value'] ?? null) || (float) $data['discount_value'] <= 0 ? null : (string) $data['discount_value']];
        $base = $sewing + $extra;
        $discount = SaleBuilder::discount($type, $value, $base);

        if ($discount > $base || ($type === 'percent' && (float) $value > 100)) {
            throw new TailorException('tailor_orders.discount_over', [], 'discount_value');
        }

        // What somebody else agreed to before is not asked about again, as long as it is no bigger part.
        $same = $order !== null && $order->discount_paisa > 0 && $discount * max(1, $order->sewing_paisa + $order->urgent_paisa) <= $order->discount_paisa * $base;
        $discount > 0 && ! $same && DiscountLimits::check($business, $userId, $base, $discount);

        return ['urgent' => $urgent, 'urgent_paisa' => $extra, 'sewing_paisa' => $sewing, 'discount_type' => $type, 'discount_value' => $value, 'discount_paisa' => $discount, 'discount_by' => $discount === 0 ? null : ($same ? $order->discount_by : $userId), 'total_paisa' => $base - $discount];
    }

    /** @throws TailorException due_past, due_far, trial_late */
    private static function days(string $takenOn, ?string $trial, string $due): void
    {
        $most = (int) TailorSettings::get('due_days_max');

        if ($due < $takenOn) {
            throw new TailorException('tailor_orders.due_past', [], 'due_on');
        }
        if ($due > CarbonImmutable::parse($takenOn)->addDays($most)->toDateString()) {
            throw new TailorException('tailor_orders.due_far', ['n' => Display::number($most)], 'due_on');
        }
        if ($trial !== null && ($trial < $takenOn || $trial > $due)) {
            throw new TailorException('tailor_orders.trial_late', [], 'trial_on');
        }
    }

    private static function addPieces(TailorOrder $order, TailorLine $line, int $count): void
    {
        $rows = [];

        for ($i = 0; $i < $count; $i++) {
            $order->last_no++;
            $rows[] = ['id' => (string) Str::uuid7(), 'order_id' => $order->getKey(), 'line_id' => $line->getKey(), 'business_id' => $order->business_id, 'no' => $order->last_no, 'tag' => $order->serial.'-'.$order->last_no, 'step' => TailorPiece::NEW, 'created_at' => now(), 'updated_at' => now()];
        }

        TailorPiece::query()->withoutGlobalScope('business')->insert($rows);
    }

    /** More pieces, or fewer: only those nobody has cut; none left = the line goes. @throws TailorException qty, many_pieces, cut */
    private static function resize(TailorOrder $order, TailorLine $line, int $count, string $at): void
    {
        $most = (int) TailorSettings::get('pieces_max');

        if ($count < 0 || $order->pieces->count() - $line->pieces + $count > $most) {
            throw new TailorException('tailor_orders.many_pieces', ['n' => Display::number($most)], $at.'.pieces');
        }
        if ($count > $line->pieces) {
            self::addPieces($order, $line, $count - $line->pieces);
        } else {
            $free = TailorPiece::query()->withoutGlobalScope('business')->where('line_id', $line->getKey())->where('step', TailorPiece::NEW)->whereNull('bill_id')->orderByDesc('no')->limit($line->pieces - $count)->pluck('id');

            if ($free->count() < $line->pieces - $count) {
                throw new TailorException('tailor_orders.piece_cut', ['name' => $line->name], $at.'.pieces');
            }

            TailorPiece::query()->withoutGlobalScope('business')->whereIn('id', $free)->delete();
        }

        $count === 0 ? $line->delete() : $line->forceFill(['pieces' => $count]);
    }

    /** @throws TailorException state */
    private static function open(TailorOrder $row): void
    {
        if (! $row->isOpen() || ! StatusFlow::for('operation', Operation::TAILOR_ORDER)->allows($row->state, TailorOrder::CANCELLED)) {
            throw new TailorException('tailor_orders.state', ['state' => __('tailor_orders.states.'.$row->state)]);
        }
    }

    private static function text(mixed $value, int $max): ?string
    {
        $value = is_string($value) ? trim($value) : '';

        return $value === '' ? null : mb_substr($value, 0, $max);
    }
}
