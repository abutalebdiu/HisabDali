<?php

namespace App\Modules\Serials\Support;

use App\Models\Business;
use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\Ledger\Support\Posting;
use App\Modules\PhoneGoods\Models\PhoneGood;
use App\Modules\Serials\Models\SerialMove;
use App\Modules\Serials\Models\SerialUnit;
use App\Modules\Stock\Models\StockEntry;
use App\Modules\Stock\Models\StockMovement;
use App\Modules\Stock\Support\Adjustments;
use App\Modules\Stock\Support\Stores;
use App\Modules\Vouchers\Support\VoucherException;
use App\Modules\Warranties\Support\Warranties;
use App\Support\Audit\Audit;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * M63.01 What vouchers do to the pieces: out with a sale, back with a return,
 * back to the supplier, and all of it undone when a voucher is taken back;
 * and what a person says of one piece (its number came later, it is not
 * there, it has a new number). The goods are locked first (Serials::lockGood),
 * then the pieces. Called by SerialWatcher and SerialKeeper inside the
 * transaction of the voucher. Added by hand (batch 38).
 */
final class SerialBook
{
    // ------------------------------------------------------------ vouchers

    /** A sale was written: its pieces go out; a line without all its numbers waits for them. @return bool are numbers missing? */
    public static function sold(Voucher $v): bool
    {
        [$b, $goods] = self::goodsOf($v);
        $waits = false;
        $seen = [];

        foreach (self::lines($v, $goods) as $line) {
            $qty = (int) floor((float) $line->qty_base);
            $ids = self::ids($line);

            if (count($ids) > $qty) {
                throw SerialRefusal::of('too_many', ['name' => $goods[$line->item_id]->item->name, 'count' => Display::number(count($ids)), 'qty' => Display::number($qty)], 'items');
            }
            if (array_intersect($ids, $seen) !== []) {
                throw SerialRefusal::of('twice_on_bill', [], 'items');
            }

            $seen = [...$seen, ...$ids];
            self::out($b, $v, $line, $goods[$line->item_id], $ids);
            // What the line asks for from now on; serials_late: it went out without all of them (Missing looks at these lines only).
            $line->meta = ['serials_wanted' => $qty] + (count($ids) < $qty ? ['serials_late' => true] : []) + (array) $line->meta;
            $line->save();
            $waits = $waits || count($ids) < $qty;
        }

        return $waits;
    }

    /**
     * Goods came back from a customer. Which pieces: those named; all that
     * are out when the whole rest of the line comes back; else nobody can
     * know, and the page of the sale asks (cameBack).
     */
    public static function returned(Voucher $v): void
    {
        [, $goods] = self::goodsOf($v);

        foreach (self::lines($v, $goods) as $line) {
            $out = self::outOn((string) $line->ref_line_id);
            $ids = self::ids($line);
            $qty = (int) floor((float) $line->qty_base);

            if ($ids === [] && $out->count() === $qty) {
                $ids = $out->modelKeys();
            }
            if (count($ids) > $qty || array_diff($ids, $out->modelKeys()) !== []) {
                throw SerialRefusal::of('not_of_sale', [], 'lines');
            }

            foreach ($out->whereIn('id', $ids) as $unit) {
                self::to($unit, 'came_back', SerialUnit::IN_STOCK, $v, $line);
            }
        }
    }

    /** Goods went back to the supplier. */
    public static function sentBack(Voucher $v): void
    {
        [, $goods] = self::goodsOf($v);

        foreach (self::lines($v, $goods) as $line) {
            $here = self::hereOf((string) $v->ref_voucher_id, (string) $line->item_id);
            $ids = self::ids($line);
            $qty = (int) floor((float) $line->qty_base);

            if ($ids === [] && $here->count() === $qty) {
                $ids = $here->modelKeys();
            }
            if (count($ids) > $qty || array_diff($ids, $here->modelKeys()) !== []) {
                throw SerialRefusal::of('not_of_purchase', [], 'lines');
            }

            foreach ($here->whereIn('id', $ids) as $unit) {
                self::to($unit, 'sent_back', SerialUnit::WITH_SUPPLIER, $v, $line);
            }
        }
    }

    /** A purchase was put right (Vouchers::correct): the numbers of the old paper stand under the new one. */
    public static function bought(Voucher $v): void
    {
        if (is_string($old = $v->metaValue('corrects_voucher_id'))) {
            self::moveOver($v, $old);

            return;
        }
        if ($v->ref_voucher_id === null) {
            return;
        }

        [, $goods] = self::goodsOf($v);

        foreach (self::lines($v, $goods)->groupBy('item_id') as $itemId => $lines) {
            $most = (int) floor((float) $lines->sum(fn ($l) => (float) $l->qty_base));
            $old = SerialUnit::query()->withoutGlobalScope('business')->where('purchase_voucher_id', $v->ref_voucher_id)->where('item_id', $itemId)->where('state', SerialUnit::DROPPED)->orderBy('created_at')->orderBy('number')->lockForUpdate()->limit($most)->get();

            foreach ($old as $unit) {
                $unit->purchase_voucher_id = $v->getKey();
                self::to($unit, 'came', SerialUnit::IN_STOCK, $v, null);
            }
        }
    }

    /**
     * PurchaseBook::correct writes the new purchase before the old one goes:
     * the pieces, those sold since first, move over to it. What is more than
     * the new one bought stays with the old paper and goes with it.
     */
    private static function moveOver(Voucher $v, string $old): void
    {
        [, $goods] = self::goodsOf($v);

        foreach (self::lines($v, $goods)->groupBy('item_id') as $itemId => $lines) {
            $most = (int) floor((float) $lines->sum(fn ($l) => (float) $l->qty_base));
            $ids = SerialUnit::query()->withoutGlobalScope('business')->where('business_id', $v->business_id)->where('purchase_voucher_id', $old)->where('item_id', $itemId)->where('state', '!=', SerialUnit::DROPPED)
                ->orderByRaw('case when state = ? then 1 else 0 end', [SerialUnit::IN_STOCK])->orderBy('created_at')->orderBy('number')->lockForUpdate()->limit($most)->get()->modelKeys();
            SerialUnit::query()->withoutGlobalScope('business')->whereIn('id', $ids)->update(['purchase_voucher_id' => $v->getKey(), 'updated_at' => now()]);
            SerialMove::query()->withoutGlobalScope('business')->whereIn('serial_unit_id', $ids)->where('voucher_id', $old)->update(['voucher_id' => $v->getKey()]);
        }
    }

    /**
     * May this voucher be taken back? Pieces that went on since say no. Asked
     * twice: before, without a lock, so that the answer is plain; and again
     * ($lock) once the stock is turned back, because a sale locks the stock
     * first and the goods after it.
     *
     * @throws VoucherException
     */
    public static function mayUndo(Voucher $v, bool $lock = false): void
    {
        $moves = self::movesOf($v);

        if ($moves->isEmpty()) {
            return;
        }

        $lock && self::lockItems((string) $v->business_id, SerialUnit::query()->withoutGlobalScope('business')->whereIn('id', $moves->pluck('serial_unit_id'))->pluck('item_id')->unique()->all());
        // A purchase: every piece has to be here still. Another paper: it has to be the last thing that happened.
        $units = SerialUnit::query()->withoutGlobalScope('business')->whereIn('id', $moves->pluck('serial_unit_id'))->when($lock, fn ($q) => $q->lockForUpdate())->get();
        $last = SerialMove::query()->withoutGlobalScope('business')->whereIn('serial_unit_id', $units->modelKeys())->whereNull('undone_at')->where('kind', '!=', 'number')->orderBy('id')->get()->keyBy('serial_unit_id');

        foreach ($units as $unit) {
            if ($v->voucher_type === 'purchase' ? $unit->state !== SerialUnit::IN_STOCK : (string) $last[$unit->id]?->voucher_id !== (string) $v->getKey()) {
                throw SerialRefusal::of('went_on', ['number' => $unit->number, 'state' => __('serials.states.'.$unit->state)], 'reason');
            }
        }

        // Coming into the stock again, no other piece may have the number meanwhile.
        if ($v->voucher_type === 'sale' || $v->voucher_type === 'purchase_return') {
            foreach ($units as $unit) {
                Serials::free(Business::query()->findOrFail($v->business_id), array_filter([$unit->number, $unit->number2]), (string) $unit->id);
            }
        }
    }

    /** A voucher was taken back: what it did to the pieces is crossed out, their state is what the rest says. */
    public static function undone(Voucher $v): void
    {
        self::mayUndo($v, true);
        $moves = self::movesOf($v);

        if ($moves->isEmpty()) {
            return;
        }

        SerialMove::query()->withoutGlobalScope('business')->whereIn('id', $moves->modelKeys())->update(['undone_at' => now()]);

        foreach (SerialUnit::query()->withoutGlobalScope('business')->whereIn('id', $moves->pluck('serial_unit_id'))->get() as $unit) {
            $v->voucher_type === 'purchase' ? self::to($unit, 'dropped', SerialUnit::DROPPED, null, null) : self::settle($unit);
        }
    }

    // ------------------------------------------------------------ a person says

    /**
     * The numbers of a line that was sold without them (a bill made without
     * internet, an order of the online shop). A number the shop never wrote
     * is written first, as a piece that stood there.
     *
     * @param  list<array{number: string, number2?: ?string, anyway?: bool}>  $numbers
     */
    public static function tie(Business $b, Voucher $sale, VoucherLine $line, array $numbers, string $userId): int
    {
        return DB::transaction(function () use ($b, $sale, $line, $numbers, $userId) {
            $sale = Voucher::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->where('voucher_type', 'sale')->lockForUpdate()->findOrFail($sale->getKey());
            $sale->status === Voucher::POSTED || throw SerialRefusal::of('sale_gone');
            $good = Serials::lockGood($b, (string) $line->item_id)?->load('item') ?? throw SerialRefusal::of('not_numbered', ['name' => $line->description]);
            $rows = Serials::checked($good, $numbers);
            $missing = Missing::ofSale($sale)[(string) $line->getKey()]['missing'] ?? 0;
            $rows === [] && throw SerialRefusal::of('none');
            count($rows) > $missing && throw SerialRefusal::of('too_many', ['name' => $good->item->name, 'count' => Display::number(count($rows)), 'qty' => Display::number($missing)]);

            $ids = [];

            foreach ($rows as $row) {
                $unit = Serials::find($b, $row['number']);

                if ($unit === null || $unit->state !== SerialUnit::IN_STOCK) {
                    $unit = Serials::add($b, $good->item, [$row], null, $userId)->first();
                }

                $ids[] = (string) $unit->id;
            }

            count(array_unique($ids)) === count($ids) || throw SerialRefusal::of('twice', ['number' => $rows[0]['number']]);
            self::out($b, $sale, $line, $good, $ids);
            Warranties::follow($sale);
            Audit::record('commerce.phone_shop.serial.tied', $sale, summary: (string) __('serials.audit.tied', ['number' => $sale->number, 'count' => count($ids)], 'bn'), business: $b);

            return count($ids);
        });
    }

    /** Which pieces came back with returns that did not say. @param list<string> $ids */
    public static function cameBack(Business $b, Voucher $sale, VoucherLine $line, array $ids): int
    {
        return DB::transaction(function () use ($b, $sale, $line, $ids) {
            Voucher::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->lockForUpdate()->findOrFail($sale->getKey());
            Serials::lockGood($b, (string) $line->item_id);
            $open = self::backOpen($sale)[(string) $line->getKey()] ?? null;
            $ids = array_values(array_unique($ids));

            if ($ids === [] || $open === null || count($ids) > $open['count'] || array_diff($ids, $open['units']->modelKeys()) !== []) {
                throw SerialRefusal::of('not_of_sale');
            }

            foreach ($open['units']->whereIn('id', $ids)->values() as $unit) {
                // The paper it came back with: the first return of this line that has a piece without a number.
                $back = collect($open['lines'])->first(fn (VoucherLine $l) => SerialMove::query()->withoutGlobalScope('business')->where('voucher_line_id', $l->id)->whereNull('undone_at')->count() < (int) $l->qty_base);
                self::to($unit, 'came_back', SerialUnit::IN_STOCK, $back->voucher, $back);
            }

            Warranties::follow($sale);
            Audit::record('commerce.phone_shop.serial.tied', $sale, summary: (string) __('serials.audit.came_back', ['number' => $sale->number, 'count' => count($ids)], 'bn'), business: $b);

            return count($ids);
        });
    }

    /**
     * Lines of which more came back than pieces are known to have.
     *
     * @return array<string, array{line: VoucherLine, count: int, units: Collection<int, SerialUnit>, lines: Collection<int, VoucherLine>}>
     */
    public static function backOpen(Voucher $sale): array
    {
        $out = [];
        $backs = VoucherLine::withoutGlobalScope('business')->join('vouchers as v', 'v.id', '=', 'voucher_lines.voucher_id')->where('v.ref_voucher_id', $sale->getKey())->where('v.voucher_type', 'sale_return')->where('v.status', Voucher::POSTED)->whereNotNull('voucher_lines.ref_line_id')->orderBy('v.created_at')->with('voucher')->get('voucher_lines.*')->groupBy('ref_line_id');

        foreach ($backs as $lineId => $lines) {
            $units = self::outOn((string) $lineId, false);
            $line = VoucherLine::withoutGlobalScope('business')->with('item')->find($lineId);
            // More pieces with a number are out than the papers say.
            $over = $units->count() - ((int) $line->qty_base - (int) $lines->sum(fn ($l) => (float) $l->qty_base));

            if ($units->isNotEmpty() && $over > 0) {
                $out[(string) $lineId] = ['line' => $line, 'count' => $over, 'units' => $units, 'lines' => $lines];
            }
        }

        return $out;
    }

    /** A piece that is not there any more (spoilt or not found): off the stock by an ordinary paper, with a word. */
    public static function gone(Business $b, SerialUnit $unit, string $kind, string $word, ?string $userId): void
    {
        DB::transaction(function () use ($b, $unit, $kind, $word, $userId) {
            $unit->load('item');
            // The stock first, then the piece: a sale does it in this order too.
            $entry = Adjustments::create($b, $kind === 'damage' ? 'damage' : 'adjust_out', ['item_id' => (string) $unit->item_id, 'store_id' => self::store($b, $unit), 'qty' => '1', 'unit_id' => (string) $unit->item->base_unit_id, 'reason' => $word, 'date' => self::today()], userId: $userId);
            $unit = self::lock($b, $unit);
            $unit->state === SerialUnit::IN_STOCK || throw SerialRefusal::of('not_in_stock', ['number' => $unit->number]);
            self::to($unit, 'gone', SerialUnit::GONE, null, null, $word, (string) $entry->getKey());
            Audit::record('commerce.phone_shop.serial.gone', $unit, summary: (string) __('serials.audit.gone', ['number' => $unit->number], 'bn'), meta: ['entry' => $entry->number], business: $b);
        });
    }

    /** It is there after all: the paper that took it off is taken back. */
    public static function found(Business $b, SerialUnit $unit, string $word, ?string $userId): void
    {
        DB::transaction(function () use ($b, $unit, $word, $userId) {
            $unit = SerialUnit::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->findOrFail($unit->getKey());
            $entryId = $unit->state === SerialUnit::GONE ? SerialMove::query()->withoutGlobalScope('business')->where('serial_unit_id', $unit->getKey())->where('kind', 'gone')->whereNull('undone_at')->latest('id')->value('stock_entry_id') : null;
            $entry = $entryId === null ? null : StockEntry::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->lockForUpdate()->find($entryId);
            $entry === null && throw SerialRefusal::of('not_gone', ['number' => $unit->number]);
            Serials::free($b, array_filter([$unit->number, $unit->number2]), (string) $unit->id);
            $entry->status === StockEntry::POSTED && Adjustments::reverse($entry, $word, Posting::ONLINE, $userId);
            self::entryUndone((string) $entry->getKey());
        });
    }

    /** The stock paper that took a piece off was taken back (here or on the page of the stock). */
    public static function entryUndone(string $entryId): void
    {
        $moves = SerialMove::query()->withoutGlobalScope('business')->where('stock_entry_id', $entryId)->whereNull('undone_at')->get();

        foreach ($moves as $move) {
            $unit = SerialUnit::query()->withoutGlobalScope('business')->lockForUpdate()->find($move->serial_unit_id);
            Serials::free(Business::query()->findOrFail($unit->business_id), array_filter([$unit->number, $unit->number2]), (string) $unit->id);
            $move->forceFill(['undone_at' => now()])->save();
            self::settle($unit);
        }
    }

    /** A wrong number put right, or the new one of a replaced phone: the old one stays in the history. @param array{number: string, number2?: ?string, anyway?: bool} $row */
    public static function renumber(Business $b, SerialUnit $unit, array $row, string $word, ?string $userId): SerialUnit
    {
        return DB::transaction(function () use ($b, $unit, $row, $word, $userId) {
            $unit = self::lock($b, $unit);
            $good = PhoneGood::query()->withoutGlobalScope('business')->where('item_id', $unit->item_id)->first();
            [$new] = Serials::checked($good ?? (new PhoneGood)->forceFill(['number_kind' => $unit->kind]), [$row]) ?: throw SerialRefusal::of('none', field: 'number');

            if ($new['number'] === $unit->number && $new['number2'] === $unit->number2) {
                return $unit;
            }

            $live = $unit->state === SerialUnit::IN_STOCK;
            $live && Serials::free($b, array_filter([$new['number'], $new['number2']]), (string) $unit->id);
            $old = $unit->label();
            $unit->forceFill(['number' => $new['number'], 'number2' => $new['number2']])->save();
            Serials::writeNumbers($unit, $live);
            Serials::move($unit, 'number', $unit->state, null, null, $userId, $word, old: $old);
            Audit::record('commerce.phone_shop.serial.renumbered', $unit, summary: (string) __('serials.audit.renumbered', ['old' => $old, 'new' => $unit->label()], 'bn'), business: $b);

            return $unit;
        });
    }

    /** Written down by mistake: only while it stands in the stock and nothing but its coming in happened to it. */
    public static function drop(Business $b, SerialUnit $unit): void
    {
        DB::transaction(function () use ($b, $unit) {
            $unit = self::lock($b, $unit);

            if ($unit->state !== SerialUnit::IN_STOCK || SerialMove::query()->withoutGlobalScope('business')->where('serial_unit_id', $unit->getKey())->whereNotIn('kind', ['came', 'number'])->exists()) {
                throw SerialRefusal::of('no_drop', ['number' => $unit->number]);
            }

            self::to($unit, 'dropped', SerialUnit::DROPPED, null, null);
            Audit::record('commerce.phone_shop.serial.dropped', $unit, summary: (string) __('serials.audit.dropped', ['number' => $unit->number], 'bn'), business: $b);
        });
    }

    // ------------------------------------------------------------ steps

    /** Pieces with a number that went out on a line and are still out. @return Collection<int, SerialUnit> */
    public static function outOn(string $lineId, bool $lock = true): Collection
    {
        return SerialUnit::query()->withoutGlobalScope('business')->where('sale_line_id', $lineId)->where('state', SerialUnit::SOLD)->orderBy('created_at')->orderBy('number')->when($lock, fn ($q) => $q->lockForUpdate())->get();
    }

    /** Pieces of a purchase that are in the shop. @return Collection<int, SerialUnit> */
    public static function hereOf(string $purchaseId, string $itemId, bool $lock = true): Collection
    {
        return SerialUnit::query()->withoutGlobalScope('business')->where('purchase_voucher_id', $purchaseId)->where('item_id', $itemId)->where('state', SerialUnit::IN_STOCK)->orderBy('created_at')->orderBy('number')->when($lock, fn ($q) => $q->lockForUpdate())->get();
    }

    /** @param list<string> $ids */
    private static function out(Business $b, Voucher $v, VoucherLine $line, PhoneGood $good, array $ids): void
    {
        $units = $ids === [] ? collect() : SerialUnit::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get();

        foreach ($ids as $id) {
            $unit = $units->firstWhere('id', $id);

            if ($unit === null || $unit->state !== SerialUnit::IN_STOCK || (string) $unit->item_id !== (string) $line->item_id) {
                throw SerialRefusal::of('not_in_stock', ['number' => $unit?->number ?? $good->item->name], 'items');
            }

            self::to($unit, 'sold', SerialUnit::SOLD, $v, $line);
        }
    }

    private static function to(SerialUnit $unit, string $kind, string $state, ?Voucher $v, ?VoucherLine $line, ?string $note = null, ?string $entryId = null): void
    {
        $live = $state === SerialUnit::IN_STOCK;

        if ($live) {
            Serials::free(Business::query()->findOrFail($unit->business_id), array_filter([$unit->number, $unit->number2]), (string) $unit->id);
        }

        $sold = $state === SerialUnit::SOLD;
        $unit->forceFill(['state' => $state, 'sale_voucher_id' => $sold ? $v?->getKey() : null, 'sale_line_id' => $sold ? $line?->getKey() : null])->save();
        DB::table('serial_numbers')->where('serial_unit_id', $unit->getKey())->update(['live' => $live]);
        Serials::move($unit, $kind, $state, $v, $line, \Illuminate\Support\Facades\Auth::id() ?? $v?->created_by, $note, $entryId);
    }

    /** The state of a piece as its moves say that were not taken back. */
    private static function settle(SerialUnit $unit): void
    {
        $last = SerialMove::query()->withoutGlobalScope('business')->where('serial_unit_id', $unit->getKey())->whereNull('undone_at')->where('kind', '!=', 'number')->latest('id')->first();
        $state = $last?->state ?? SerialUnit::DROPPED;
        $sold = $state === SerialUnit::SOLD;
        $unit->forceFill(['state' => $state, 'sale_voucher_id' => $sold ? $last->voucher_id : null, 'sale_line_id' => $sold ? $last->voucher_line_id : null])->save();
        DB::table('serial_numbers')->where('serial_unit_id', $unit->getKey())->update(['live' => $state === SerialUnit::IN_STOCK]);
    }

    /** @return Collection<int, SerialMove> */
    private static function movesOf(Voucher $v): Collection
    {
        return SerialMove::query()->withoutGlobalScope('business')->where('voucher_id', $v->getKey())->whereNull('undone_at')->orderBy('id')->get();
    }

    private static function lock(Business $b, SerialUnit $unit): SerialUnit
    {
        Serials::lockGood($b, (string) $unit->item_id);

        return SerialUnit::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->lockForUpdate()->with('item')->findOrFail($unit->getKey());
    }

    /** The goods of a voucher that have numbers, locked. @return array{0: Business, 1: Collection<string, PhoneGood>} */
    private static function goodsOf(Voucher $v): array
    {
        $goods = self::lockItems((string) $v->business_id, $v->lines->pluck('item_id')->filter()->unique()->all())->filter(fn (PhoneGood $g) => $g->numbered());

        return [Business::query()->findOrFail($v->business_id), $goods->load('item')->keyBy('item_id')];
    }

    /** @param list<string> $itemIds @return \Illuminate\Database\Eloquent\Collection<int, PhoneGood> */
    private static function lockItems(string $businessId, array $itemIds): Collection
    {
        return PhoneGood::query()->withoutGlobalScope('business')->where('business_id', $businessId)->whereIn('item_id', $itemIds)->orderBy('item_id')->lockForUpdate()->get();
    }

    /** @param Collection<string, PhoneGood> $goods @return Collection<int, VoucherLine> */
    private static function lines(Voucher $v, Collection $goods): Collection
    {
        return $v->lines->filter(fn (VoucherLine $l) => $l->line_kind === VoucherLine::ITEM && $goods->has((string) $l->item_id))->values();
    }

    /** @return list<string> */
    private static function ids(VoucherLine $line): array
    {
        return array_values(array_unique(array_filter((array) data_get($line->meta, 'serials', []), fn ($id) => is_string($id) && \Illuminate\Support\Str::isUuid($id))));
    }

    /** The store a piece is taken from: where the good stands, the main store first. */
    private static function store(Business $b, SerialUnit $unit): string
    {
        $main = (string) Stores::ensureDefault($b)->id;

        return (string) (DB::table('stock_balances')->where('item_id', $unit->item_id)->where('qty_base', '>', 0)->orderByRaw('case when stock_location_id = ? then 0 else 1 end', [$main])->value('stock_location_id') ?? $main);
    }

    private static function today(): string
    {
        return CarbonImmutable::now('Asia/Dhaka')->toDateString();
    }
}
