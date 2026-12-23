<?php

namespace App\Modules\LaundryOrders\Support;

use App\Models\Business;
use App\Models\Operation;
use App\Models\Voucher;
use App\Modules\LaundryBills\Support\Bills;
use App\Modules\LaundryClaims\Models\LaundryClaim;
use App\Modules\LaundryOrders\Models\LaundryLine;
use App\Modules\LaundryOrders\Models\LaundryOrder;
use App\Modules\LaundryOrders\Models\LaundryPiece;
use App\Modules\LaundryPrices\Models\LaundryGarment;
use App\Modules\LaundryPrices\Models\LaundryWork;
use App\Modules\LaundryPrices\Support\Catalog;
use App\Modules\LaundryPrices\Support\LaundrySettings;
use App\Modules\LaundryPrices\Support\LaundryWords;
use App\Modules\LaundryPrices\Support\Prices;
use App\Modules\Ledger\Support\Money;
use App\Modules\Operations\Support\Operations;
use App\Modules\Operations\Support\StatusFlow;
use App\Modules\Parties\Models\Party;
use App\Modules\Parties\Support\PartyRoles;
use App\Modules\Sales\Support\DiscountLimits;
use App\Modules\Sales\Support\SaleBuilder;
use App\Modules\Stock\Support\Num;
use App\Support\Audit\Audit;
use App\Support\BanglaInput;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M43.01 The only writer of laundry_orders, their lines and pieces at the
 * intake, when they are changed and called off. What happens to the clothes
 * after that is App\Modules\LaundryWork\Support\Work, the money
 * App\Modules\LaundryBills\Support\Bills.
 *
 *  - The price is the one of the list. Another one is written by hand only by
 *    who may set prices; lower is a discount and counts, with the discount
 *    of the order, against the limit of the person.
 *  - An order keeps its prices whatever happens to the list.
 *  - A tag ("123-4") belongs to one piece for ever, also when it is taken
 *    off the order again.
 *  - Locks: an order is locked before anything else of it (lock()); the
 *    running number has a lock of its own.
 *
 * Added by hand (batch 27).
 */
final class Orders
{
    // -------------------------------------------------------------- writing

    /**
     * Clothes come in. The same form sent twice gives the first order back.
     *
     * @param  array<string, mixed>  $data  key (uuid); party_id, or name and mobile (a mobile makes or finds the customer), same_person;
     *                                      lines: list of [garment_id, work_id, qty (string), pieces (kilo work: how many), price_paisa (null = the list), note];
     *                                      own_price (bool: this person may write other prices); due_on ("2026-12-25"; empty = proposeDue()), due_time ("18:00" or null);
     *                                      express (bool), express_seen (paisa shown before; null = not shown, false = do not ask);
     *                                      discount_type (amount, percent), discount_value (taka or percent, a string); carry_paisa; trip_id; notes
     *
     * @throws OrderException|\App\Modules\Sales\Support\SalesException
     */
    public static function create(Business $business, array $data, string $userId): LaundryOrder
    {
        return DB::transaction(function () use ($business, $data, $userId) {
            $key = self::key($data['key'] ?? null);
            // One at a time in a business: the form, the running number, the customer by mobile.
            DB::select('select pg_advisory_xact_lock(hashtext(?))', ['laundry.order:'.$business->getKey()]);

            if (($before = self::query($business)->where('form_key', $key)->first()) !== null) {
                return $before;
            }

            $now = CarbonImmutable::now();
            $data = self::withDue($business, $data);
            $sum = self::figures($business, $data, $userId);
            $party = self::customer($business, $data);
            [$dueOn, $dueAt] = self::due($data, LaundryWords::today(), $now);
            self::expressSeen($data, $sum);

            $row = new LaundryOrder;
            $row->forceFill([
                'business_id' => $business->getKey(), 'serial' => 1 + (int) LaundryOrder::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->max('serial'), 'state' => LaundryOrder::PLANNED,
                'party_id' => $party?->getKey(), 'customer_name' => $party?->name ?? self::name($data), 'mobile' => $party?->mobile,
                'taken_on' => LaundryWords::today(), 'taken_at' => $now, 'due_on' => $dueOn, 'due_at' => $dueAt,
                'trip_id' => Str::isUuid($data['trip_id'] ?? null) ? $data['trip_id'] : null, 'notes' => self::text($data['notes'] ?? null, 500), 'form_key' => $key, 'created_by' => $userId,
            ] + self::money($sum, $userId));
            $operation = Operations::create($business, Operation::LAUNDRY, ['title' => self::title($row), 'planned_start_on' => LaundryWords::today(), 'planned_end_on' => $dueOn, 'party_id' => $row->party_id], $userId);
            $row->forceFill(['id' => $operation->getKey(), 'operation_id' => $operation->getKey()])->setRelation('operation', $operation)->save();

            foreach ($sum['lines'] as $i => $line) {
                self::addPieces($row, self::writeLine($row, new LaundryLine, $line, $i), $line['pieces']);
            }

            $row->save();
            // M43.04: fetched clothes; what the way costs goes to the order.
            $row->trip_id !== null && \App\Modules\LaundryTrips\Support\Trips::ordered((string) $row->trip_id, $row);
            Audit::record('service.laundry.order.created', $operation, summary: __('laundry_orders.audit.created', ['code' => $operation->code, 'n' => $row->pieces()->count(), 'total' => Money::toTaka($row->total_paisa)], 'bn'), business: $business);

            return $row->load(['lines.garment', 'lines.work', 'pieces', 'party']);
        });
    }

    /**
     * Clothes come in and money is paid at once: before the bill (an advance), or for the whole when it is billed at once.
     *
     * @param  array<string, mixed>  $data  as create()
     * @param  list<array{account_id: string, amount: ?string}>  $payments  as Bills takes them; [] = nothing paid now
     * @param  bool  $bill  make the bill now
     * @param  array<string, mixed>  $more  as the $data of Bills
     */
    public static function take(Business $business, array $data, array $payments, bool $bill, string $userId, array $more = []): LaundryOrder
    {
        return DB::transaction(function () use ($business, $data, $payments, $bill, $userId, $more) {
            $order = self::create($business, $data, $userId);

            // A form that is sent again has paid already.
            if (! $order->wasRecentlyCreated) {
                return $order;
            }

            if ($bill) {
                Bills::create($order, $payments, $userId, $more + ['form_key' => (string) $order->form_key]);
            } elseif ($payments !== []) {
                Bills::advance($order, $payments, $userId, $more + ['form_key' => (string) $order->form_key]);
            }

            return $order->refresh();
        });
    }

    /**
     * While nothing is billed and the clothes are here. A line that is there already (line_id) keeps its garment, its
     * work and its price; fewer pieces take away those with the highest numbers nobody has worked on; a line that is
     * not given goes. Without the key "lines" they stay as they are.
     *
     * @param  array<string, mixed>  $data  as create(), without key; lines may carry line_id
     *
     * @throws OrderException billed, state, piece_worked|\App\Modules\Sales\Support\SalesException
     */
    public static function change(LaundryOrder $order, array $data, string $userId): LaundryOrder
    {
        return DB::transaction(function () use ($order, $data, $userId) {
            $row = self::lock($order);
            self::mayChange($row);
            $business = Business::query()->findOrFail($row->business_id);
            $row->load(['lines.garment', 'lines.work', 'pieces', 'party']);
            $before = self::facts($row);

            if (filled($data['party_id'] ?? null) || filled($data['mobile'] ?? null) || filled($data['name'] ?? null)) {
                $party = self::customer($business, $data);

                // Money paid before stands with the customer it came from.
                if ($party?->getKey() !== $row->party_id && Bills::figures($row)['paid'] > 0) {
                    throw new OrderException('paid_by_other', ['name' => $row->name()], 'name');
                }

                $row->forceFill(['party_id' => $party?->getKey(), 'customer_name' => $party?->name ?? self::name($data), 'mobile' => $party?->mobile]);
            }

            [$dueOn, $dueAt] = isset($data['due_on']) ? self::due($data, $row->taken_on->toDateString(), $row->taken_at, $row) : [$row->due_on->toDateString(), $row->due_at];
            $given = $data + ['express' => $row->express, 'discount_type' => $row->discount_type, 'discount_value' => $row->discount_value];
            $given['lines'] ??= $row->lines->map(fn (LaundryLine $l) => ['line_id' => (string) $l->getKey(), 'qty' => (string) $l->qty, 'pieces' => $l->pieces, 'note' => $l->note])->all();
            $sum = self::figures($business, ['due_on' => $dueOn, 'due_time' => LaundryWords::clock($dueAt) ?: null] + $given, $userId, $row);
            self::expressSeen($data + ['express_seen' => false], $sum, $row->express_paisa);

            $kept = [];

            foreach ($sum['lines'] as $i => $line) {
                $old = $line['old'];
                $had = $old?->pieces ?? 0;
                $written = self::writeLine($row, $old ?? new LaundryLine, $line, $i);
                $kept[] = (string) $written->getKey();
                $line['pieces'] > $had && self::addPieces($row, $written, $line['pieces'] - $had);
                $line['pieces'] < $had && self::dropPieces($row, $written, $had - $line['pieces']);
            }

            foreach ($row->lines->reject(fn (LaundryLine $l) => in_array((string) $l->getKey(), $kept, true)) as $gone) {
                self::dropPieces($row, $gone, $gone->pieces);

                // Something was written down about these clothes (M43.05).
                if (LaundryClaim::query()->withoutGlobalScope('business')->where('line_id', $gone->getKey())->exists()) {
                    throw new OrderException('piece_worked', ['name' => $gone->name], 'lines');
                }

                $gone->delete();
            }

            $row->forceFill(['due_on' => $dueOn, 'due_at' => $dueAt, 'notes' => array_key_exists('notes', $data) ? self::text($data['notes'], 500) : $row->notes] + self::money($sum, $userId, $row))->save();
            $row->operation->forceFill(['title' => self::title($row), 'party_id' => $row->party_id, 'planned_end_on' => $dueOn])->save();
            $row->load(['lines.garment', 'lines.work', 'pieces', 'party']);
            $changes = Audit::compare($before, self::facts($row));

            if ($changes !== []) {
                Audit::record('service.laundry.order.updated', $row->operation, summary: __('laundry_orders.audit.changed', ['code' => $row->code()], 'bn'), changes: $changes, business: $business);
            }

            return $row;
        });
    }

    /** Called off before a bill: the clothes go back as they are. An advance is the matter of Bills::cancelled(). @throws OrderException state, billed, reason */
    public static function cancel(LaundryOrder $order, string $reason, string $userId): LaundryOrder
    {
        return DB::transaction(function () use ($order, $reason, $userId) {
            $row = self::lock($order);
            $reason = self::text($reason, 200) ?? throw new OrderException('reason', [], 'reason');

            if ($row->isBilled()) {
                throw new OrderException('billed');
            }
            if (! StatusFlow::for('operation', Operation::LAUNDRY)->allows($row->state, LaundryOrder::CANCELLED)) {
                throw new OrderException('state', ['state' => __('laundry_orders.states.'.$row->state)]);
            }

            Operations::transition($row->operation, LaundryOrder::CANCELLED, null, $reason, true);
            $row->forceFill(['state' => LaundryOrder::CANCELLED, 'cancel_reason' => $reason, 'cancelled_at' => now()])->save();
            Bills::cancelled($row, $userId);

            return $order->setRawAttributes($row->getAttributes(), true)->setRelation('operation', $row->operation);
        });
    }

    /** What fetching and bringing costs (M43.04), while nothing is billed. @throws OrderException billed */
    public static function setCarry(LaundryOrder $order, int $paisa): LaundryOrder
    {
        return DB::transaction(function () use ($order, $paisa) {
            $row = self::lock($order);
            $was = $row->carry_paisa;

            if ($was !== max(0, $paisa)) {
                if ($row->isBilled() || $row->state === LaundryOrder::CANCELLED) {
                    throw new OrderException($row->isBilled() ? 'billed' : 'state', ['state' => __('laundry_orders.states.'.$row->state)]);
                }

                $row->forceFill(['carry_paisa' => max(0, $paisa)]);
                self::total($row);
                $row->save();
                Audit::record('service.laundry.order.updated', $row->operation, summary: __('laundry_orders.audit.changed', ['code' => $row->code()], 'bn'), changes: ['carry_paisa' => [$was, $row->carry_paisa]], business: $row->business_id);
            }

            return $order->setRawAttributes($row->getAttributes(), true);
        });
    }

    /** Stains, a missing button: what was seen on one piece. Also later, as long as the clothes are here. */
    public static function notePiece(LaundryPiece $piece, ?string $note): void
    {
        DB::transaction(function () use ($piece, $note) {
            $order = self::lock($piece->order);
            $row = LaundryPiece::query()->withoutGlobalScope('business')->findOrFail($piece->getKey());
            [$was, $note] = [$row->note, self::text($note, 200)];

            if ($was !== $note) {
                if (! $order->isOpen()) {
                    throw new OrderException('state', ['state' => __('laundry_orders.states.'.$order->state)]);
                }

                $row->forceFill(['note' => $note])->save();
                Audit::record('service.laundry.order.piece_note', $order->operation, summary: __('laundry_orders.audit.piece_note', ['tag' => $row->tag], 'bn'), changes: ['note' => [$was, $note]], business: $order->business_id);
            }
        });
    }

    /** The order as it is now, for nobody else until the transaction ends. */
    public static function lock(LaundryOrder $order): LaundryOrder
    {
        return LaundryOrder::query()->withoutGlobalScope('business')->whereKey($order->getKey())->lockForUpdate()->firstOrFail()->load('operation');
    }

    // -------------------------------------------------------------- reading

    /** With what a list shows, so it asks the database once. @return Builder<LaundryOrder> */
    public static function query(Business $business): Builder
    {
        return LaundryOrder::query()->withoutGlobalScope('business')->where('laundry_orders.business_id', $business->getKey());
    }

    /** The piece behind a tag that was typed or read by a scanner: "123-4", "১২৩-৪", "#123 - 4". */
    public static function byTag(Business $business, string $tag): ?LaundryPiece
    {
        $tag = self::tag($tag);

        return $tag === null ? null : LaundryPiece::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('tag', $tag)->with(['order.operation', 'line.work', 'garment'])->first();
    }

    /** A tag in the one way it is kept, or null when this is none. */
    public static function tag(string $given): ?string
    {
        $given = (string) preg_replace('/[\s#]+/u', '', (string) BanglaInput::digits($given));

        return preg_match('/^0*(\d{1,9})[-–\/.]0*(\d{1,4})$/u', $given, $m) === 1 ? $m[1].'-'.$m[2] : null;
    }

    /**
     * By a tag, the running number, the number of the operation, a mobile or a name.
     *
     * @return Builder<LaundryOrder>
     */
    public static function search(Business $business, string $words): Builder
    {
        $words = trim((string) BanglaInput::digits($words));
        $query = self::query($business);

        if (($tag = self::tag($words)) !== null) {
            return $query->where('serial', (int) $tag);
        }

        $digits = (string) preg_replace('/\D/', '', $words);
        $like = '%'.addcslashes(mb_strtolower($words), '\\%_').'%';

        return $query->where(fn ($q) => $q->whereRaw('lower(customer_name) like ?', [$like])
            ->orWhereHas('operation', fn ($o) => $o->whereRaw('lower(code) like ?', [$like]))
            ->when(preg_match('/^#?\d{1,9}$/', $words) === 1, fn ($w) => $w->orWhere('serial', (int) $digits))
            ->when(strlen($digits) >= 4, fn ($w) => $w->orWhere('mobile', 'like', '%'.ltrim($digits, '0').'%')));
    }

    /**
     * The day clothes are ready with the usual days of the work; days nobody works do not count.
     *
     * @param  iterable<LaundryWork>  $works
     */
    public static function proposeDue(Business $business, iterable $works, ?string $from = null): string
    {
        $closed = array_map(intval(...), (array) LaundrySettings::of($business)['closed_days']);
        $day = CarbonImmutable::parse($from ?? LaundryWords::today());
        $left = (int) collect($works)->max('days');
        $open = fn (CarbonImmutable $d) => count(array_unique($closed)) >= 7 || ! in_array($d->dayOfWeek, $closed, true);

        while ($left > 0 || ! $open($day)) {
            $day = $day->addDay();
            $open($day) && $left--;
        }

        return $day->toDateString();
    }

    /**
     * What an order comes to, worked out without writing anything: also for "show the total".
     *
     * @param  array<string, mixed>  $data  as create()
     * @return array{lines: list<array<string, mixed>>, goods: int, gross: int, express: bool, express_paisa: int, express_name: ?string, carry: int, discount_type: string, discount_value: ?string, discount: int, off: int, total: int, pieces: int}
     *
     * @throws OrderException|\App\Modules\Sales\Support\SalesException
     */
    public static function figures(Business $business, array $data, string $userId, ?LaundryOrder $order = null): array
    {
        $lines = self::lines($business, (array) ($data['lines'] ?? []), (bool) ($data['own_price'] ?? false), $order);
        [$goods, $gross] = [array_sum(array_column($lines, 'amount')), array_sum(array_column($lines, 'gross'))];
        $carry = max(0, (int) ($order?->carry_paisa ?? $data['carry_paisa'] ?? 0));
        $express = (bool) ($data['express'] ?? false);
        [$charge, $name] = $express ? self::expressCharge($business, $data, $goods, $order) : [0, null];
        [$type, $value] = [in_array($data['discount_type'] ?? null, ['amount', 'percent'], true) ? (string) $data['discount_type'] : 'amount', blank($data['discount_value'] ?? null) || (float) $data['discount_value'] <= 0 ? null : (string) $data['discount_value']];
        $discount = SaleBuilder::discount($type, $value, $goods + $charge + $carry);

        if ($discount > $goods + $charge + $carry || ($type === 'percent' && (float) $value > 100)) {
            throw new OrderException('discount_over', [], 'discount_value');
        }

        // What was taken off before by somebody else is not asked about again.
        if ($discount + $gross - $goods > ($order === null ? 0 : $order->discount_paisa + $order->lines->sum(fn (LaundryLine $l) => $l->offPaisa()))) {
            DiscountLimits::check($business, $userId, $gross + $charge + $carry, $discount + $gross - $goods, array_map(fn (array $l) => ['amount' => $l['gross'], 'discount' => $l['gross'] - $l['amount'], 'name' => $l['name']], $lines));
        }

        return ['lines' => $lines, 'goods' => $goods, 'gross' => $gross, 'express' => $express, 'express_paisa' => $charge, 'express_name' => $name, 'carry' => $carry, 'discount_type' => $type, 'discount_value' => $value,
            'discount' => $discount, 'off' => $gross - $goods, 'total' => $goods + $charge + $carry - $discount, 'pieces' => array_sum(array_column($lines, 'pieces'))];
    }

    // --------------------------------------------------------------- inside

    /**
     * @param  list<array<string, mixed>>  $given
     * @return list<array{old: ?LaundryLine, garment: ?LaundryGarment, work: LaundryWork, name: string, qty: string, pieces: int, list: ?int, price: int, amount: int, gross: int, note: ?string}>
     *
     * @throws OrderException
     */
    private static function lines(Business $business, array $given, bool $ownPrice, ?LaundryOrder $order): array
    {
        $most = (int) LaundrySettings::get('lines_max');

        if ($given === [] || count($given) > $most) {
            throw new OrderException($given === [] ? 'empty' : 'many_lines', ['n' => Display::number($most)], 'lines');
        }

        $garments = Catalog::garments($business)->keyBy(fn ($g) => (string) $g->getKey());
        $works = Catalog::works($business)->keyBy(fn ($w) => (string) $w->getKey());
        $list = Prices::table($business);
        $have = $order?->lines->keyBy(fn (LaundryLine $l) => (string) $l->getKey()) ?? collect();
        $out = [];

        foreach (array_values($given) as $i => $one) {
            $old = filled($one['line_id'] ?? null) ? ($have->pull((string) $one['line_id']) ?? throw new OrderException('line_gone', [], "lines.$i.qty")) : null;
            $work = $old?->work ?? $works->get((string) ($one['work_id'] ?? '')) ?? throw new OrderException('work', [], "lines.$i.work_id");
            $garment = $old !== null ? $old->garment : (blank($one['garment_id'] ?? null) ? null : ($garments->get((string) $one['garment_id']) ?? throw new OrderException('garment', [], "lines.$i.garment_id")));

            if ($garment === null && ! $work->byKilo()) {
                throw new OrderException('garment', [], "lines.$i.garment_id");
            }

            $name = implode(', ', array_filter([$garment?->name_bn, $work->name_bn]));
            $milli = Num::parse((string) ($one['qty'] ?? '0'), Num::QTY);

            if ($milli <= 0 || (! $work->byKilo() && $milli % 1000 !== 0) || ($work->byKilo() && $milli > 1000 * (int) LaundrySettings::get('kilo_max'))) {
                throw new OrderException($work->byKilo() ? 'kilo' : 'qty', ['name' => $name, 'most' => Display::number((int) LaundrySettings::get('kilo_max'))], "lines.$i.qty");
            }

            $pieces = $work->byKilo() ? (int) ($one['pieces'] ?? 0) : intdiv($milli, 1000) * ($old !== null ? max(1, intdiv($old->pieces, max(1, (int) $old->qty))) : $garment->pieces);

            if ($pieces < 1) {
                throw new OrderException('pieces', ['name' => $name], "lines.$i.pieces");
            }

            $listed = $old !== null ? $old->list_paisa : ($list[(string) $work->getKey()][$work->byKilo() ? '' : (string) $garment->getKey()] ?? null);
            $usual = $old !== null ? $old->price_paisa : $listed;
            $price = isset($one['price_paisa']) ? (int) $one['price_paisa'] : $usual;

            if ($price === null) {
                throw new OrderException($ownPrice ? 'no_price_own' : 'no_price', ['name' => $name], "lines.$i.price");
            }
            if ($price !== $usual && ! $ownPrice) {
                throw new OrderException('price_right', ['name' => $name], "lines.$i.price");
            }

            $amount = Num::mulDiv($milli, $price, 1000);
            $out[] = ['old' => $old, 'garment' => $garment, 'work' => $work, 'name' => $old?->name ?? $name, 'qty' => Num::format($milli, 3), 'pieces' => $pieces, 'list' => $listed, 'price' => $price, 'amount' => $amount,
                'gross' => max($amount, Num::mulDiv($milli, max((int) $listed, $price), 1000)), 'note' => self::text($one['note'] ?? null, 200)];
        }

        if (array_sum(array_column($out, 'pieces')) > ($most = (int) LaundrySettings::get('pieces_max'))) {
            throw new OrderException('many_pieces', ['n' => Display::number($most)], 'lines');
        }

        return $out;
    }

    /** No day given: the longest of the kinds of work; for an order that is in a hurry somebody has to say when. @throws OrderException express_due */
    public static function withDue(Business $business, array $data): array
    {
        if (filled($data['due_on'] ?? null)) {
            return $data;
        }
        if (! empty($data['express'])) {
            throw new OrderException('express_due', [], 'due_on');
        }

        $ids = array_column((array) ($data['lines'] ?? []), 'work_id');

        return ['due_on' => self::proposeDue($business, Catalog::works($business)->filter(fn (LaundryWork $w) => in_array((string) $w->getKey(), $ids, true)))] + $data;
    }

    /** @return array{0: int, 1: ?string} The charge stays while neither the clothes nor the day change. */
    private static function expressCharge(Business $business, array $data, int $goods, ?LaundryOrder $order): array
    {
        [$day, $time] = [(string) ($data['due_on'] ?? ''), (string) ($data['due_time'] ?? '')];

        if ($order !== null && $order->express && $order->goods_paisa === $goods && $order->due_on->toDateString() === $day && LaundryWords::clock($order->due_at) === $time) {
            return [$order->express_paisa, $order->express_name];
        }

        $at = self::moment($business, $day, $time);
        $hours = (int) ceil(max(0, ($at?->getTimestamp() ?? 0) - ($order?->taken_at ?? CarbonImmutable::now())->getTimestamp()) / 3600);
        $rule = $at === null ? null : Prices::express($business, $goods, $hours);

        return $rule === null ? [0, null] : [$rule['paisa'], $rule['name']];
    }

    /** The hour of a day: the one agreed, or the one at which the laundry usually has things ready. */
    private static function moment(Business $business, string $day, ?string $time): ?CarbonImmutable
    {
        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $day) === 1 ? LaundryWords::moment($day, $time ?: (string) LaundrySettings::of($business)['ready_hour']) : null;
    }

    /** A charge nobody has seen is not taken. @throws OrderException express_seen */
    private static function expressSeen(array $data, array $sum, int $known = 0): void
    {
        $seen = $data['express_seen'] ?? null;

        if ($seen !== false && $sum['express_paisa'] > 0 && $sum['express_paisa'] !== $known && $seen !== $sum['express_paisa']) {
            throw new OrderException('express_seen', ['sum' => Money::show($sum['express_paisa']), 'rule' => $sum['express_name']], 'express');
        }
    }

    /** @return array{0: string, 1: ?CarbonImmutable} @throws OrderException due_past, due_far */
    private static function due(array $data, string $takenOn, CarbonImmutable $takenAt, ?LaundryOrder $order = null): array
    {
        $day = (string) ($data['due_on'] ?? '');
        $at = filled($data['due_time'] ?? null) ? LaundryWords::moment($day, (string) $data['due_time']) : null;
        // What was agreed before may be over by now; only a new day is asked about.
        $same = $order !== null && $order->due_on->toDateString() === $day && LaundryWords::clock($order->due_at) === LaundryWords::clock($at);

        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $day) !== 1 || (! $same && ($day < max($takenOn, LaundryWords::today()) || ($at !== null && $at->lessThanOrEqualTo($takenAt))))) {
            throw new OrderException('due_past', [], 'due_on');
        }
        if (! $same && $day > CarbonImmutable::parse(LaundryWords::today())->addDays($most = (int) LaundrySettings::get('due_days_max'))->toDateString()) {
            throw new OrderException('due_far', ['n' => Display::number($most)], 'due_on');
        }

        return [$day, $at];
    }

    /** @return array<string, mixed> columns of the order */
    private static function money(array $sum, string $userId, ?LaundryOrder $order = null): array
    {
        $off = $sum['discount'] + $sum['off'];

        return ['express' => $sum['express'], 'express_paisa' => $sum['express_paisa'], 'express_name' => $sum['express_name'], 'goods_paisa' => $sum['goods'], 'carry_paisa' => $sum['carry'],
            'discount_type' => $sum['discount_type'], 'discount_value' => $sum['discount_value'], 'discount_paisa' => $sum['discount'], 'total_paisa' => $sum['total'],
            'discount_by' => $off === 0 ? null : ($order !== null && $order->discount_by !== null && $off <= $order->discount_paisa + $order->lines->sum(fn (LaundryLine $l) => $l->offPaisa()) ? $order->discount_by : $userId)];
    }

    private static function total(LaundryOrder $row): void
    {
        $base = $row->goods_paisa + $row->express_paisa + $row->carry_paisa;
        $discount = min($base, SaleBuilder::discount($row->discount_type, $row->discount_value, $base));
        $row->forceFill(['discount_paisa' => $discount, 'total_paisa' => $base - $discount]);
    }

    private static function writeLine(LaundryOrder $order, LaundryLine $row, array $line, int $position): LaundryLine
    {
        $row->forceFill([
            'order_id' => $order->getKey(), 'business_id' => $order->business_id, 'position' => $position, 'garment_id' => $line['garment']?->getKey(), 'work_id' => $line['work']->getKey(), 'name' => $line['name'], 'unit' => $line['work']->unit,
            'qty' => $line['qty'], 'pieces' => $line['pieces'], 'list_paisa' => $line['list'], 'price_paisa' => $line['price'], 'amount_paisa' => $line['amount'], 'note' => $line['note'],
        ])->save();

        return $row;
    }

    private static function addPieces(LaundryOrder $order, LaundryLine $line, int $count): void
    {
        $rows = [];

        for ($i = 0; $i < $count; $i++) {
            $order->last_no++;
            $rows[] = ['id' => (string) Str::uuid7(), 'order_id' => $order->getKey(), 'line_id' => $line->getKey(), 'business_id' => $order->business_id, 'garment_id' => $line->garment_id, 'no' => $order->last_no, 'tag' => $order->serial.'-'.$order->last_no, 'state' => LaundryPiece::IN, 'created_at' => now(), 'updated_at' => now()];
        }

        LaundryPiece::query()->withoutGlobalScope('business')->insert($rows);
    }

    /** The ones with the highest numbers that nobody has worked on and nobody has claimed anything for. @throws OrderException piece_worked */
    private static function dropPieces(LaundryOrder $order, LaundryLine $line, int $count): void
    {
        $free = LaundryPiece::query()->withoutGlobalScope('business')->where('line_id', $line->getKey())->where('state', LaundryPiece::IN)->whereNull('step')
            ->whereNotIn('id', LaundryClaim::query()->withoutGlobalScope('business')->where('order_id', $order->getKey())->whereNotNull('piece_id')->select('piece_id'))
            // M43.05: a claim about clothes by weight holds the whole line.
            ->whereNotIn('line_id', LaundryClaim::query()->withoutGlobalScope('business')->where('order_id', $order->getKey())->whereNull('piece_id')->select('line_id'))->orderByDesc('no')->limit($count)->pluck('id');

        if ($free->count() < $count) {
            throw new OrderException('piece_worked', ['name' => $line->name], 'lines');
        }

        LaundryPiece::query()->withoutGlobalScope('business')->whereIn('id', $free)->delete();
    }

    private static function mayChange(LaundryOrder $row): void
    {
        if ($row->isBilled()) {
            throw new OrderException('billed');
        }
        if (! $row->isOpen()) {
            throw new OrderException('state', ['state' => __('laundry_orders.states.'.$row->state)]);
        }
    }

    /**
     * The customer: one picked, one with this mobile, a new one with the role customer, or only a name (null).
     *
     * @throws OrderException customer, name, same_person
     */
    private static function customer(Business $business, array $data): ?Party
    {
        $parties = fn () => Party::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('status', Party::ACTIVE);

        if (filled($data['party_id'] ?? null)) {
            $party = (Str::isUuid($data['party_id']) ? $parties()->find($data['party_id']) : null) ?? throw new OrderException('customer', [], 'party_id');
        } else {
            $name = self::name($data);

            if (blank($data['mobile'] ?? null)) {
                return $name === null ? throw new OrderException('name', [], 'name') : null;
            }

            DB::select('select pg_advisory_xact_lock(hashtext(?))', ['laundry.customer:'.$business->getKey()]);
            $party = $parties()->where('mobile', $data['mobile'])->first();

            if ($party !== null && $name !== null && ! ($data['same_person'] ?? false) && self::flat((string) $party->name) !== self::flat($name)) {
                throw new OrderException('same_person', ['name' => $party->name], 'same_person');
            }

            if ($party === null) {
                $party = new Party(['name' => $name ?? throw new OrderException('name', [], 'name'), 'mobile' => $data['mobile']]);
                $party->forceFill(['business_id' => $business->getKey()])->save();
                Audit::record('core.party.party.created', $party, summary: __('laundry_orders.audit.party', ['name' => $party->name], 'bn'), meta: ['roles' => ['customer']], business: $business);
            }
        }

        PartyRoles::open($party, 'customer');

        return $party;
    }

    /** What the change log compares; no name, no mobile. @return array<string, mixed> */
    private static function facts(LaundryOrder $row): array
    {
        return ['lines' => $row->lines->map(fn (LaundryLine $l) => $l->name.' x '.rtrim(rtrim((string) $l->qty, '0'), '.').' @ '.Money::toTaka($l->price_paisa).(filled($l->note) ? ' ('.$l->note.')' : ''))->implode('; '),
            'due_on' => $row->due_on->toDateString(), 'due_at' => LaundryWords::clock($row->due_at) ?: null, 'express_paisa' => $row->express_paisa, 'discount_paisa' => $row->discount_paisa, 'total_paisa' => $row->total_paisa, 'notes' => $row->notes, 'party_id' => $row->party_id];
    }

    private static function title(LaundryOrder $row): string
    {
        return mb_substr($row->serial.' '.$row->customer_name, 0, 120);
    }

    private static function name(array $data): ?string
    {
        return self::text($data['name'] ?? null, 100);
    }

    private static function text(mixed $value, int $max): ?string
    {
        $value = trim((string) $value);

        return $value === '' ? null : mb_substr($value, 0, $max);
    }

    private static function flat(string $name): string
    {
        return mb_strtolower((string) preg_replace('/[\s.\-]+/u', '', $name));
    }

    /** @throws OrderException form */
    private static function key(mixed $key): string
    {
        return is_string($key) && Str::isUuid($key) ? strtolower($key) : throw new OrderException('form');
    }
}
