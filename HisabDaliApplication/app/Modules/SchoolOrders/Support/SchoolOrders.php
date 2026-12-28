<?php

namespace App\Modules\SchoolOrders\Support;

use App\Models\Business;
use App\Models\Voucher;
use App\Modules\Challans\Models\Challan;
use App\Modules\Challans\Support\Challans;
use App\Modules\Quotations\Models\Quotation;
use App\Modules\Quotations\Models\QuotationLine;
use App\Modules\Quotations\Support\QuotationInvoicer;
use App\Modules\Quotations\Support\Quotations;
use App\Modules\Sales\Support\DiscountLimits;
use App\Modules\SchoolOrders\Models\BookList;
use App\Modules\SchoolOrders\Models\School;
use App\Modules\SchoolOrders\Models\SchoolOrder;
use App\Modules\SchoolOrders\Models\SchoolOrderLine;
use App\Modules\SchoolOrders\Models\SchoolOrderMove;
use App\Modules\Stock\Support\Num;
use App\Support\Audit\Audit;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M66.03 The only writer of orders of schools. The order is an ordinary sales
 * order (Quotations::save and ::order), goods go out on ordinary challans
 * (Challans), the bill is the ordinary invoice of the order, a common sale on
 * credit (QuotationInvoicer). Here the school, the classes and the day are
 * hung on it, and the row of the order is locked first in every step.
 *
 *  - A challan moves no stock, as everywhere: the bill does.
 *  - A discount up to the usual one of the school counts against who agreed to
 *    it there, a higher one against who takes the order.
 *  - An order with goods delivered or billed is not called off: first the
 *    challan or the bill is taken back; both give their quantities back.
 *
 * Added by hand (batch 39).
 */
final class SchoolOrders
{
    /** @return Builder<SchoolOrder> */
    public static function query(Business $b): Builder
    {
        return SchoolOrder::query()->withoutGlobalScope('business')->where('school_orders.business_id', $b->getKey());
    }

    /** One, or 404. */
    public static function find(Business $b, string $id): SchoolOrder
    {
        Str::isUuid($id) || abort(404);

        return self::query($b)->with(['school.party', 'quotation'])->find($id) ?? abort(404);
    }

    /**
     * $data: form_key, needed_by, year, note, replaces (an order written anew), lines: item_id, qty, rate (taka), percent, list_id, class_key, pupils.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws SchoolException closed, goods, no_lines, list and those of cancel(); QuotationException, SalesException
     */
    public static function make(Business $b, School $school, array $data, string $userId): SchoolOrder
    {
        return DB::transaction(function () use ($b, $school, $data, $userId) {
            $school = Schools::lock($b, (string) $school->getKey());

            if (($again = self::query($b)->where('form_key', $data['form_key'])->first()) !== null) {
                return $again->load(['school.party', 'quotation']);
            }

            $school->isOpen() || throw new SchoolException('closed', ['name' => $school->label()]);
            filled($data['replaces'] ?? null) && self::cancel($b, self::ofSchool($b, $school, (string) $data['replaces']), (string) __('school_orders.replaced', [], 'bn'), $userId);
            $rows = array_values((array) ($data['lines'] ?? []));
            $rows === [] && throw new SchoolException('no_lines', [], 'lines');
            $items = Goods::items($b, array_column($rows, 'item_id'));
            $lists = BookLists::query($b)->where('school_id', $school->getKey())->whereIn('id', array_filter(array_column($rows, 'list_id')))->get()->keyBy(fn (BookList $l) => (string) $l->getKey());
            $goods = $of = [];
            $most = 0.0;

            foreach ($rows as $r) {
                $item = $items->get($r['item_id']) ?? throw new SchoolException('goods', [], 'lines');
                $list = filled($r['list_id'] ?? null) ? ($lists->get($r['list_id']) ?? throw new SchoolException('list', [], 'lines')) : null;
                [$class, $section] = $list === null ? [($r['class_key'] ?? null) ?: null, null] : [$list->class_key, $list->section];
                $percent = filled($r['percent'] ?? null) && (float) $r['percent'] > 0 ? (string) $r['percent'] : null;
                $most = max($most, (float) $percent);
                $goods[] = ['item_id' => (string) $item->getKey(), 'unit_id' => (string) $item->base_unit_id, 'qty' => (string) $r['qty'], 'rate' => (string) $r['rate'], 'discount_type' => 'percent', 'discount_value' => $percent,
                    // The paper and the challan say for which class it is.
                    'description' => mb_substr($item->name.($class === null ? '' : ' · '.BookList::className($class, $section, 'bn')), 0, 200)];
                $of[] = ['book_list_id' => $list?->getKey(), 'class_key' => $class, 'section' => $section, 'pupils' => filled($r['pupils'] ?? null) ? (int) $r['pupils'] : null];
            }

            $today = SchoolSettings::today();
            $quotation = Quotations::save($b, null, ['doc_kind' => 'quotation', 'party_id' => (string) $school->party_id, 'quote_date' => $today, 'valid_until' => max($today, (string) ($data['needed_by'] ?? '')), 'notes' => ($data['note'] ?? null) ?: null, 'terms' => null, 'items' => $goods], $userId);
            // Whoever set the usual discount answers for it while they still may give it; else who takes the order.
            $by = $most > 0 && $most <= (float) $school->discount_percent && self::covers($b, (string) $school->discount_by, (int) $quotation->subtotal_paisa, (int) $quotation->discount_paisa) ? (string) $school->discount_by : $userId;
            DiscountLimits::check($b, $by, (int) $quotation->subtotal_paisa, (int) $quotation->discount_paisa, $quotation->lines()->get()->map(fn (QuotationLine $l) => ['amount' => (int) $l->amount_paisa, 'discount' => (int) $l->discount_paisa, 'name' => (string) $l->description])->all());
            Quotations::order($b, $quotation, $userId, $today);

            $order = new SchoolOrder;
            $order->forceFill(['business_id' => $b->getKey(), 'school_id' => $school->getKey(), 'quotation_id' => $quotation->getKey(), 'needed_by' => ($data['needed_by'] ?? null) ?: null, 'year' => (int) $data['year'], 'discount_by' => $most > 0 ? $by : null, 'form_key' => $data['form_key'], 'created_by' => $userId])->save();
            $ids = QuotationLine::query()->withoutGlobalScope('business')->where('quotation_id', $quotation->getKey())->orderBy('line_no')->pluck('id');

            foreach ($of as $i => $line) {
                (new SchoolOrderLine)->forceFill($line + ['business_id' => $b->getKey(), 'school_order_id' => $order->getKey(), 'quotation_line_id' => $ids[$i]])->save();
            }

            $order->setRelation('school', $school)->setRelation('quotation', $quotation->refresh());
            Audit::record('commerce.book_shop.school_order.created', $order, summary: (string) __('school_orders.audit.order_created', ['number' => $order->number(), 'name' => $school->label()], 'bn'), meta: ['lines' => count($goods), 'total_paisa' => (int) $quotation->total_paisa], business: $b);

            return $order;
        });
    }

    /** The day it is needed and the year. @param array<string, mixed> $data */
    public static function change(Business $b, SchoolOrder $order, array $data): void
    {
        DB::transaction(function () use ($b, $order, $data) {
            $row = self::lock($b, $order);
            $row->isCancelled() && throw new SchoolException('cancelled', ['number' => $row->number()]);
            $was = $row->needed_by?->toDateString();
            $row->forceFill(['needed_by' => ($data['needed_by'] ?? null) ?: null, 'year' => (int) $data['year']]);

            if ($row->isDirty()) {
                $row->save();
                Audit::record('commerce.book_shop.school_order.updated', $row, summary: (string) __('school_orders.audit.order_updated', ['number' => $row->number()], 'bn'), changes: ['needed_by' => [$was, $row->needed_by?->toDateString()]], business: $b);
            }
        });
    }

    /** Called off as a whole. @throws SchoolException cancelled, billed, delivered; QuotationException */
    public static function cancel(Business $b, SchoolOrder $order, string $word, string $userId): void
    {
        DB::transaction(function () use ($b, $order, $word, $userId) {
            $row = self::lock($b, $order);
            $row->isCancelled() && throw new SchoolException('cancelled', ['number' => $row->number()]);
            Quotations::invoicedByLine($row->quotation) !== [] && throw new SchoolException('billed', ['number' => $row->number()]);
            self::challans($row)->isNotEmpty() && throw new SchoolException('delivered', ['number' => $row->number()]);
            Quotations::cancel($row->quotation, $word, $userId);
            Audit::record('commerce.book_shop.school_order.cancelled', $row, summary: (string) __('school_orders.audit.order_cancelled', ['number' => $row->number()], 'bn'), business: $b);
        });
    }

    /** The rest is not wanted: what was not delivered leaves the lists of work. @throws SchoolException cancelled, ended, nothing_left, not_delivered */
    public static function end(Business $b, SchoolOrder $order, string $word): void
    {
        DB::transaction(function () use ($b, $order, $word) {
            $row = self::lock($b, $order);
            $row->isCancelled() && throw new SchoolException('cancelled', ['number' => $row->number()]);
            $row->ended_on !== null && throw new SchoolException('ended', ['number' => $row->number()]);
            $lines = OrderBook::lines($b, collect([$row]))[(string) $row->getKey()];
            array_filter($lines, fn (array $l) => $l['delivered'] < $l['ordered']) === [] && throw new SchoolException('nothing_left', ['number' => $row->number()]);
            // Billed but never handed over: that has to come back or go out first.
            array_filter($lines, fn (array $l) => $l['billed'] > $l['delivered']) !== [] && throw new SchoolException('not_delivered', ['number' => $row->number()]);
            $row->forceFill(['ended_on' => SchoolSettings::today(), 'ended_word' => $word])->save();
            Audit::record('commerce.book_shop.school_order.ended', $row, summary: (string) __('school_orders.audit.order_ended', ['number' => $row->number()], 'bn'), business: $b);
        });
    }

    public static function resume(Business $b, SchoolOrder $order): void
    {
        DB::transaction(function () use ($b, $order) {
            $row = self::lock($b, $order);

            if ($row->ended_on !== null) {
                $row->forceFill(['ended_on' => null, 'ended_word' => null])->save();
                Audit::record('commerce.book_shop.school_order.resumed', $row, summary: (string) __('school_orders.audit.order_resumed', ['number' => $row->number()], 'bn'), business: $b);
            }
        });
    }

    /**
     * Goods go out on a challan, with their bill when asked.
     *
     * $data: form_key, day, lines (order line => quantity), to_name, vehicle, note, override_reason; $over: handed over now.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws SchoolException cancelled, ended; ChallanException and those of bill()
     */
    public static function deliver(Business $b, SchoolOrder $order, array $data, bool $bill, bool $over, string $userId): SchoolOrderMove
    {
        return self::once($b, $order, $data, $userId, function (SchoolOrder $row) use ($b, $data, $bill, $over, $userId) {
            $row->ended_on !== null && throw new SchoolException('ended', ['number' => $row->number()]);
            $challan = Challans::create($b, Challan::FROM_ORDER, (string) $row->quotation_id, ['challan_date' => $data['day'], 'delivered_to_name' => $data['to_name'], 'delivered_to_mobile' => null, 'delivered_to_address' => null, 'vehicle_note' => ($data['vehicle'] ?? null) ?: null, 'notes' => ($data['note'] ?? null) ?: null, 'lines' => $data['lines']], $userId);
            // Who may not say that goods arrived leaves the challan prepared; the goods are out all the same.
            $over && Challans::deliver($b, $challan, null, null, $userId);
            $sale = null;

            if ($bill) {
                // What was billed before it went out is not billed again: with this challan no more is billed than went out.
                $left = OrderBook::lines($b, collect([$row]))[(string) $row->getKey()];
                $lines = [];

                foreach ($data['lines'] as $id => $qty) {
                    $n = isset($left[$id]) ? min(Num::parse((string) ($qty ?: '0'), Num::QTY), min($left[$id]['ordered'], $left[$id]['delivered']) - $left[$id]['billed']) : 0;
                    $n > 0 && $lines[$id] = Num::format($n, 3);
                }

                $lines === [] && throw new SchoolException('all_billed', ['number' => $row->number()], 'lines');
                $sale = self::invoice($b, $row, $data, $lines, $userId);
            }

            return ['challan_id' => $challan->getKey(), 'voucher_id' => $sale?->getKey()];
        });
    }

    /**
     * The bill of some goods of the order: a common sale on credit.
     *
     * @param  array<string, mixed>  $data  form_key, day, lines (order line => quantity), note, override_reason
     *
     * @throws SchoolException cancelled, only_delivered; QuotationException
     */
    public static function bill(Business $b, SchoolOrder $order, array $data, string $userId): SchoolOrderMove
    {
        return self::once($b, $order, $data, $userId, function (SchoolOrder $row) use ($b, $data, $userId) {
            if ($row->ended_on !== null) {
                foreach (OrderBook::lines($b, collect([$row]))[(string) $row->getKey()] as $id => $l) {
                    Num::parse((string) (($data['lines'][$id] ?? null) ?: '0'), Num::QTY) > max(0, $l['delivered'] - $l['billed']) && throw new SchoolException('only_delivered', ['number' => $row->number()], 'lines.'.$id);
                }
            }

            return ['voucher_id' => self::invoice($b, $row, $data, $data['lines'], $userId)->getKey()];
        });
    }

    /** Challans of the order that stand, the newest first. @return Collection<int, Challan> */
    public static function challans(SchoolOrder $order, bool $all = false): Collection
    {
        return Challan::query()->withoutGlobalScope('business')->where('quotation_id', $order->quotation_id)->when(! $all, fn ($q) => $q->where('status', '!=', Challan::CANCELLED))->orderByDesc('challan_date')->orderByDesc('created_at')->get();
    }

    /** Asked by Quotations::cancel(): goods of a school are out on a challan, so its order is not called off from another page either. */
    public static function holds(Quotation $quotation): bool
    {
        $order = SchoolOrder::query()->withoutGlobalScope('business')->where('quotation_id', $quotation->getKey())->first();

        return $order !== null && self::challans($order)->isNotEmpty();
    }

    // ------------------------------------------------------------------ steps

    /** @param array<string, mixed> $data @param array<string, mixed> $lines order line => quantity */
    private static function invoice(Business $b, SchoolOrder $order, array $data, array $lines, string $userId): Voucher
    {
        $store = Goods::store($b);

        return QuotationInvoicer::invoice($b, $order->quotation, [
            'voucher_date' => $data['day'], 'payments' => [], 'notes' => ($data['note'] ?? null) ?: null, 'override_reason' => ($data['override_reason'] ?? null) ?: null, 'discount_by' => self::agreedBy($b, $order, $lines, $userId),
            'lines' => array_map(fn (mixed $qty) => ['qty' => $qty, 'stock_location_id' => $store], $lines),
        ], $userId);
    }

    /** Whoever agreed to the discount of the order, while their limit still covers it on these goods; else who writes the bill. @param array<string, mixed> $lines order line => quantity */
    private static function agreedBy(Business $b, SchoolOrder $order, array $lines, string $userId): string
    {
        $sum = $off = 0;

        // A bill of only the goods with the higher discount gives more percent than the whole order.
        foreach ($order->quotation->lines()->whereIn('id', array_keys($lines))->get() as $l) {
            $qty = Num::parse((string) ($lines[(string) $l->id] ?: '0'), Num::QTY);
            $sum += Num::mulDiv($qty, (int) $l->rate_paisa, 1000);
            $off += Num::mulDiv($l->allDiscountPaisa(), $qty, max(1, $l->qtyMilli()));
        }

        return self::covers($b, (string) $order->discount_by, $sum, $off) ? (string) $order->discount_by : $userId;
    }

    /** May this person give so much off? */
    private static function covers(Business $b, string $by, int $sum, int $off): bool
    {
        $limit = $by === '' ? 0.0 : DiscountLimits::limitFor($b, $by);

        return $by !== '' && ($limit === null || DiscountLimits::within($off, $sum, $limit));
    }

    /** One press, once. @param array<string, mixed> $data @param callable(SchoolOrder): array<string, mixed> $do */
    private static function once(Business $b, SchoolOrder $order, array $data, string $userId, callable $do): SchoolOrderMove
    {
        return DB::transaction(function () use ($b, $order, $data, $userId, $do) {
            $row = self::lock($b, $order);
            $again = SchoolOrderMove::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->where('form_key', $data['form_key'])->first();

            if ($again !== null) {
                return $again;
            }

            $row->isCancelled() && throw new SchoolException('cancelled', ['number' => $row->number()]);
            $move = new SchoolOrderMove;
            $move->forceFill(['business_id' => $b->getKey(), 'school_order_id' => $row->getKey(), 'form_key' => $data['form_key'], 'created_by' => $userId] + $do($row))->save();

            return $move;
        });
    }

    private static function lock(Business $b, SchoolOrder $order): SchoolOrder
    {
        $row = self::query($b)->lockForUpdate()->findOrFail($order->getKey());

        return $row->load(['school.party', 'quotation']);
    }

    /** @throws SchoolException order */
    private static function ofSchool(Business $b, School $school, string $id): SchoolOrder
    {
        return (Str::isUuid($id) ? self::query($b)->where('school_id', $school->getKey())->find($id) : null) ?? throw new SchoolException('order');
    }
}
