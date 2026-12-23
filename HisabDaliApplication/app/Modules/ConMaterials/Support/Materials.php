<?php

namespace App\Modules\ConMaterials\Support;

use App\Models\Business;
use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\ConMaterials\Models\ConMaterialLine;
use App\Modules\ConMaterials\Models\ConMaterialPaper;
use App\Modules\ConMaterials\Support\Types\ConMaterialType;
use App\Modules\ConProjects\Models\ConProject;
use App\Modules\ConProjects\Support\Projects;
use App\Modules\ConProjects\Support\ProjectSettings;
use App\Modules\InputUse\Support\OutCosts;
use App\Modules\Items\Models\Item;
use App\Modules\Ledger\Support\Posting;
use App\Modules\Ledger\Support\PostingException;
use App\Modules\Ledger\Support\SystemAccounts;
use App\Modules\Stock\Models\StockLocation;
use App\Modules\Stock\Models\StockMovement;
use App\Modules\Stock\Support\ItemUnits;
use App\Modules\Stock\Support\Num;
use App\Modules\Stock\Support\StockException;
use App\Modules\Stock\Support\StockQty;
use App\Modules\Stock\Support\StockService;
use App\Modules\Vouchers\Support\VoucherException;
use App\Modules\Vouchers\Support\Vouchers;
use App\Support\Audit\Audit;
use App\Support\Display;
use Closure;
use Illuminate\Support\Facades\DB;

/**
 * M45.04 The only writer of con_material_papers and con_material_lines.
 *
 *  - send(), back(), move(): goods go from a store to the site, home again,
 *    or to another site: a transfer in the stock, nothing in the books.
 *  - use(): out of the site's store, voucher con_material (WM): Dr 5992 with
 *    the project / Cr stock, at the moving average.
 *  - count(): what is there now; what is missing was used (Dr 5992) or is
 *    gone (Dr 5230, with a reason). More than the books say is refused: then
 *    an entry before it is wrong.
 *  - reverse(): the paper stands, crossed out, and the goods go back. Not
 *    when they have gone on since.
 *
 * What is on a site is read from the stock, so goods bought straight to the
 * site (M11) or moved on the pages of the stock count too. Each writer locks
 * the project first, then the stock rows in the order StockService does.
 *
 * Added by hand (batch 28).
 */
final class Materials
{
    /**
     * From a store of the business to the site.
     *
     * @param  array<string, mixed>  $data  store_id, day, rows [[item_id, qty, unit_id]], carried_by, vehicle, note, used (bool: used at once; empty: as the setting says), form_key
     *
     * @throws MaterialException|StockException|PostingException|VoucherException
     */
    public static function send(ConProject $project, array $data, string $userId): ConMaterialPaper
    {
        return self::once($project, null, $data, function (Business $business, ConProject $to) use ($data, $userId) {
            self::assertOpen($to);
            $paper = self::carry($business, ConMaterialPaper::SEND, $to, null, self::home($business, $data['store_id'] ?? null), Projects::store($to), $data, $userId);

            if ($data['used'] ?? ProjectSettings::of($business)['materials_used_at_once']) {
                $rows = $paper->lines->map(fn (ConMaterialLine $l) => ['item' => $l->item, 'unit_id' => (string) $l->unit_id, 'qty' => (string) $l->qty, 'base' => Num::parse((string) $l->qty_base, Num::QTY), 'part' => ConMaterialLine::USE])->all();
                self::consume($business, ConMaterialPaper::USE, $to, $rows, ['day' => $data['day'], 'parent_id' => $paper->getKey()], $userId);
            }

            return $paper;
        });
    }

    /** From the site to a store of the business; also from a project that is over. @param array<string, mixed> $data as send(), without used */
    public static function back(ConProject $project, array $data, string $userId): ConMaterialPaper
    {
        return self::once($project, null, $data, fn (Business $business, ConProject $from) => self::carry($business, ConMaterialPaper::BACK, $from, null, Projects::store($from), self::home($business, $data['store_id'] ?? null), $data, $userId));
    }

    /** From one site to another. @param array<string, mixed> $data as back(), without store_id */
    public static function move(ConProject $project, ConProject $to, array $data, string $userId): ConMaterialPaper
    {
        if ($project->is($to)) {
            throw new MaterialException('same_site', [], 'to_project_id');
        }

        return self::once($project, $to, $data, function (Business $business, ConProject $from, ConProject $to) use ($data, $userId) {
            self::assertOpen($to);

            return self::carry($business, ConMaterialPaper::MOVE, $from, $to, Projects::store($from), Projects::store($to), $data, $userId);
        });
    }

    /** Used on the site. @param array<string, mixed> $data day, rows [[item_id, qty, unit_id]], note, form_key */
    public static function use(ConProject $project, array $data, string $userId): ConMaterialPaper
    {
        return self::once($project, null, $data, function (Business $business, ConProject $row) use ($data, $userId) {
            self::assertOpen($row);
            $rows = self::rows($business, $data['rows'] ?? []);
            self::assertAfterCount($row, $rows, (string) $data['day']);

            return self::consume($business, ConMaterialPaper::USE, $row, array_map(fn (array $r) => $r + ['part' => ConMaterialLine::USE], $rows), $data, $userId);
        });
    }

    /**
     * Counted on the site.
     *
     * @param  array<string, mixed>  $data  day, rows [[item_id, qty (what is there, 0 may be), unit_id, part (use or loss)]], loss_reason (needed when something is lost), note, form_key
     */
    public static function count(ConProject $project, array $data, string $userId): ConMaterialPaper
    {
        return self::once($project, null, $data, function (Business $business, ConProject $row) use ($data, $userId) {
            self::assertOpen($row);
            $store = Projects::store($row);
            $rows = self::rows($business, $data['rows'] ?? [], true);
            $books = StockService::lockBalances($business, array_map(fn (array $r) => [(string) $r['item']->getKey(), (string) $store->getKey()], $rows));
            $lost = false;
            // Batch 29: what is in the books is of now; a count of an earlier day holds only when nothing came or went since.
            $since = StockMovement::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('stock_location_id', $store->getKey())->where('occurred_on', '>', (string) $data['day'])
                ->whereIn('item_id', array_map(fn (array $r) => (string) $r['item']->getKey(), $rows))->groupBy('item_id')->havingRaw('sum(qty_base) <> 0')->pluck('item_id')->map(strval(...))->flip();

            foreach ($rows as $i => $r) {
                if (isset($since[(string) $r['item']->getKey()])) {
                    throw new MaterialException('moved_since', ['item' => $r['item']->name, 'day' => Display::date(\Illuminate\Support\Carbon::parse((string) $data['day']))], 'day');
                }

                if (isset($seen[(string) $r['item']->getKey()])) {
                    throw new MaterialException('same_item', ['item' => $r['item']->name], 'rows.'.$i.'.qty');
                }

                $seen[(string) $r['item']->getKey()] = true;
                $book = $books[$r['item']->getKey().'|'.$store->getKey()] ?? 0;
                $missing = $book - $r['base'];

                if ($missing < 0) {
                    throw new MaterialException('more_than_books', ['item' => $r['item']->name, 'book' => self::text($business, $r['item'], max(0, $book))], 'rows.'.$i.'.qty');
                }

                $part = $missing === 0 ? ConMaterialLine::SAME : (($data['rows'][$i]['part'] ?? '') === ConMaterialLine::LOSS ? ConMaterialLine::LOSS : ConMaterialLine::USE);
                $lost = $lost || $part === ConMaterialLine::LOSS;
                $rows[$i] = ['item' => $r['item'], 'unit_id' => (string) $r['item']->base_unit_id, 'qty' => Num::format($missing, Num::QTY), 'base' => $missing, 'part' => $part, 'book' => $book, 'counted' => $r['base']];
            }

            $reason = trim((string) ($data['loss_reason'] ?? ''));

            if ($lost && mb_strlen($reason) < 3) {
                throw new MaterialException('loss_reason', [], 'loss_reason');
            }

            return self::consume($business, ConMaterialPaper::COUNT, $row, array_values($rows), ['loss_reason' => $lost ? $reason : null] + $data, $userId);
        });
    }

    /**
     * Written wrongly: the goods go back to where they were, the paper stays.
     *
     * @throws MaterialException undone, gone_on, counted_since, over
     */
    public static function reverse(ConMaterialPaper $paper, string $reason, string $userId): ConMaterialPaper
    {
        return DB::transaction(function () use ($paper, $reason, $userId) {
            $row = self::lockPaper($paper);

            if (! $row->isDone()) {
                throw new MaterialException('undone', ['paper' => $row->number()], 'reason');
            }

            $business = Business::query()->findOrFail($row->business_id);
            self::assertMayGo($row);

            // What counted as used at once goes first, or the goods are not there.
            foreach (ConMaterialPaper::query()->withoutGlobalScope('business')->where('parent_id', $row->getKey())->where('state', ConMaterialPaper::DONE)->with('lines')->lockForUpdate()->get() as $use) {
                self::takeBack($business, $use, $reason, $userId);
            }

            self::takeBack($business, $row, $reason, $userId);
            $paper->setRawAttributes($row->getAttributes(), true);
            $paper->unsetRelations();

            return $paper;
        });
    }

    /** Asked by MaterialKeeper too: may this paper still be crossed out? @throws MaterialException */
    public static function assertMayGo(ConMaterialPaper $paper): void
    {
        foreach (array_filter([$paper->project, $paper->toProject]) as $project) {
            // Goods that left a site that is over may come back to it only when it is open again.
            if ($project->isOver()) {
                throw new MaterialException('over', ['project' => $project->name, 'state' => $project->stateLabel()], 'reason');
            }
        }

        // A count holds only with what stood before it.
        $later = ConMaterialPaper::query()->withoutGlobalScope('business')->where('kind', ConMaterialPaper::COUNT)->where('state', ConMaterialPaper::DONE)->whereKeyNot($paper->getKey())
            ->whereIn('project_id', array_filter([$paper->project_id, $paper->to_project_id]))->where('no', '>', $paper->no)
            ->whereHas('lines', fn ($q) => $q->whereIn('item_id', $paper->lines()->select('item_id')->reorder()))->orderByDesc('no')->first();

        if ($later !== null) {
            throw new MaterialException('counted_since', ['paper' => $later->number()], 'reason');
        }
    }

    /** The voucher was reversed on the general page: its paper follows. */
    public static function voucherGone(Voucher $voucher): void
    {
        $paper = ConMaterialPaper::query()->withoutGlobalScope('business')->where('voucher_id', $voucher->getKey())->where('state', ConMaterialPaper::DONE)->first();
        $paper && self::cross($paper, (string) $voucher->reversal_reason, $voucher->reversed_by === null ? null : (string) $voucher->reversed_by);
    }

    /**
     * In paisa: sent = what came to the site less what left it again, used = cost in the books, lost = missing at a count, on_site = what is there now.
     *
     * @return array{sent: int, used: int, on_site: int, lost: int}
     */
    public static function figures(ConProject $project): array
    {
        return SiteStock::figures((string) $project->business_id, [$project])[(string) $project->getKey()];
    }

    // ------------------------------------------------------------------ steps

    /**
     * Locks the site (both, in one order), and does the same form once.
     *
     * @param  array<string, mixed>  $data
     * @param  Closure(Business, ConProject, ?ConProject): ConMaterialPaper  $do
     */
    private static function once(ConProject $project, ?ConProject $other, array $data, Closure $do): ConMaterialPaper
    {
        return DB::transaction(function () use ($project, $other, $data, $do) {
            $rows = collect([$project, $other])->filter()->sortBy(fn (ConProject $p) => (string) $p->getKey())->mapWithKeys(fn (ConProject $p) => [(string) $p->getKey() => Projects::lock($p)]);
            $business = Business::query()->findOrFail($project->business_id);
            // Papers are numbered one after the other in a business.
            DB::select('select pg_advisory_xact_lock(hashtext(?))', ['con_material_papers:'.$business->getKey()]);

            if (filled($data['form_key'] ?? null) && ($old = ConMaterialPaper::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('form_key', $data['form_key'])->first()) !== null) {
                return $old;
            }

            if ((string) $data['day'] > ProjectSettings::today()) {
                throw new MaterialException('day_ahead', [], 'day');
            }

            $paper = $do($business, $rows[(string) $project->getKey()], $other === null ? null : $rows[(string) $other->getKey()]);

            // The first goods make the store of the site: whoever asked knows it too.
            foreach (array_filter([$project, $other]) as $given) {
                $given->forceFill(['store_id' => $rows[(string) $given->getKey()]->store_id])->syncOriginalAttribute('store_id');
            }

            return $paper;
        });
    }

    /** @param array<string, mixed> $data */
    private static function carry(Business $business, string $kind, ConProject $project, ?ConProject $to, StockLocation $from, StockLocation $into, array $data, string $userId): ConMaterialPaper
    {
        Posting::assertOpen($business, (string) $data['day']);
        $rows = self::rows($business, $data['rows'] ?? []);
        $paper = self::paper($business, $kind, $project, ['to_project_id' => $to?->getKey(), 'from_store_id' => $from->getKey(), 'to_store_id' => $into->getKey()] + $data, $userId);
        StockService::lockBalances($business, array_merge(...array_map(fn (array $r) => [[(string) $r['item']->getKey(), (string) $from->getKey()], [(string) $r['item']->getKey(), (string) $into->getKey()]], $rows)));

        foreach ($rows as $i => $r) {
            $moves = StockService::transfer($business, $r['item'], $from, $into, $r['base'], $paper, (string) $data['day'], $r['qty'], $r['unit_id'], $r['factor'], $paper->number('bn'));
            self::line($paper, $i, ['item' => $r['item'], 'unit_id' => $r['unit_id'], 'qty' => $r['qty'], 'base' => $r['base'], 'part' => ConMaterialLine::MOVED], abs((int) $moves[0]->total_cost_paisa));
        }

        self::audit($business, $paper, count($rows));

        return $paper->load('lines.item');
    }

    /** Out of the stock of the site: one voucher for all lines. @param list<array<string, mixed>> $rows item, unit_id, qty, base, part, book?, counted? @param array<string, mixed> $data */
    private static function consume(Business $business, string $kind, ConProject $project, array $rows, array $data, string $userId): ConMaterialPaper
    {
        $store = Projects::store($project);
        $paper = self::paper($business, $kind, $project, ['from_store_id' => $store->getKey()] + $data, $userId);
        $out = array_values(array_filter($rows, fn (array $r) => $r['base'] > 0));
        $costs = [];

        if ($out !== []) {
            SystemAccounts::ensure($business, ConMaterialType::COST);
            StockService::lockBalances($business, array_map(fn (array $r) => [(string) $r['item']->getKey(), (string) $store->getKey()], $out));
            $guess = OutCosts::preview($business, array_map(fn (array $r) => ['item_id' => (string) $r['item']->getKey(), 'qty_base' => $r['base']], $out));
            $voucher = Vouchers::create($business, 'con_material', [
                'voucher_date' => (string) $data['day'], 'operation_id' => $project->operation_id, 'notes' => trim($paper->number('bn').(filled($data['note'] ?? null) ? ': '.$data['note'] : '')), 'meta' => ['con_material_paper_id' => (string) $paper->getKey()],
            ], array_map(fn (array $r, int $i) => [
                'line_kind' => VoucherLine::ITEM, 'item_id' => (string) $r['item']->getKey(), 'stock_location_id' => (string) $store->getKey(), 'qty' => $r['qty'], 'unit_id' => $r['unit_id'],
                'factor' => Num::format(self::factor($business, $r), Num::FACTOR), 'qty_base' => Num::format($r['base'], Num::QTY), 'amount_paisa' => $guess[$i], 'rate_paisa' => OutCosts::rate($guess[$i], Num::parse((string) $r['qty'], Num::QTY)),
                'description' => $r['part'] === ConMaterialLine::LOSS ? mb_substr((string) ($data['loss_reason'] ?? ''), 0, 200) : null,
                'meta' => ['expense_code' => $r['part'] === ConMaterialLine::LOSS ? ConMaterialType::LOSS : ConMaterialType::COST],
            ], $out, array_keys($out)), $userId);
            $moves = collect($voucher->getRelation('movements') ?? [])->values();
            $costs = array_map(fn (int $i) => isset($moves[$i]) ? abs((int) $moves[$i]->total_cost_paisa) : $guess[$i], array_keys($out));
            $paper->forceFill(['voucher_id' => $voucher->getKey()])->save();
        }

        $n = 0;

        foreach ($rows as $i => $r) {
            self::line($paper, $i, $r, $r['base'] > 0 ? $costs[$n++] : 0);
        }

        self::audit($business, $paper, count($rows));

        return $paper->load('lines.item');
    }

    /** @param array<string, mixed> $data */
    private static function paper(Business $business, string $kind, ConProject $project, array $data, string $userId): ConMaterialPaper
    {
        $text = fn (string $key, int $most) => filled($data[$key] ?? null) ? mb_substr(trim((string) $data[$key]), 0, $most) : null;
        $paper = (new ConMaterialPaper)->forceFill([
            'business_id' => $business->getKey(), 'no' => 1 + (int) ConMaterialPaper::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->max('no'), 'kind' => $kind, 'project_id' => $project->getKey(),
            'to_project_id' => $data['to_project_id'] ?? null, 'from_store_id' => $data['from_store_id'], 'to_store_id' => $data['to_store_id'] ?? null, 'day' => $data['day'], 'carried_by' => $text('carried_by', 80), 'vehicle' => $text('vehicle', 80),
            'note' => $text('note', 200), 'loss_reason' => $text('loss_reason', 200), 'parent_id' => $data['parent_id'] ?? null, 'state' => ConMaterialPaper::DONE, 'form_key' => $data['form_key'] ?? null, 'created_by' => $userId,
        ]);
        $paper->save();

        return $paper->setRelation('project', $project);
    }

    /** @param array<string, mixed> $r */
    private static function line(ConMaterialPaper $paper, int $i, array $r, int $cost): void
    {
        (new ConMaterialLine)->forceFill([
            'business_id' => $paper->business_id, 'paper_id' => $paper->getKey(), 'item_id' => $r['item']->getKey(), 'unit_id' => $r['unit_id'], 'part' => $r['part'], 'qty' => $r['qty'], 'qty_base' => Num::format($r['base'], Num::QTY),
            'book_base' => isset($r['book']) ? Num::format($r['book'], Num::QTY) : null, 'counted_base' => isset($r['counted']) ? Num::format($r['counted'], Num::QTY) : null, 'cost_paisa' => $cost, 'line_no' => $i + 1,
        ])->save();
    }

    private static function audit(Business $business, ConMaterialPaper $paper, int $lines): void
    {
        Audit::record('service.contractor.material.'.$paper->kind, $paper, summary: __('con_materials.audit.'.$paper->kind, ['paper' => $paper->number('bn'), 'project' => $paper->project->name, 'n' => Display::number($lines)], 'bn'), business: $business);
    }

    /**
     * The rows somebody typed, with item, unit and quantity in the base unit. A row without a quantity is left out.
     *
     * @param  array<int, array<string, mixed>>  $given
     * @return array<int, array{item: Item, unit_id: string, factor: int, qty: string, base: int}>
     *
     * @throws MaterialException no_rows, item, unit, too_little
     */
    private static function rows(Business $business, array $given, bool $zero = false): array
    {
        $given = array_filter($given, fn (array $r) => filled($r['qty'] ?? null) && filled($r['item_id'] ?? null));
        $items = Item::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->whereKey(array_unique(array_column($given, 'item_id')))->with(['baseUnit', 'packUnit'])->get()->keyBy(fn (Item $i) => (string) $i->getKey());
        $out = [];

        foreach ($given as $i => $r) {
            $item = $items[(string) $r['item_id']] ?? null;

            if ($item === null || $item->item_type === 'service' || ! $item->track_stock) {
                throw new MaterialException('item', [], 'rows.'.$i.'.item_id');
            }

            $unit = (string) (($r['unit_id'] ?? null) ?: $item->base_unit_id);
            $factor = ItemUnits::factor($item, $business, $unit) ?? throw new MaterialException('unit', ['item' => $item->name, 'units' => implode(', ', ItemUnits::labels($item, $business))], 'rows.'.$i.'.unit_id');
            $base = Num::toBase(Num::parse((string) $r['qty'], Num::QTY), $factor);

            if ($base < 0 || ($base === 0 && ! $zero)) {
                throw new MaterialException('too_little', ['item' => $item->name], 'rows.'.$i.'.qty');
            }

            $out[$i] = ['item' => $item, 'unit_id' => $unit, 'factor' => $factor, 'qty' => (string) $r['qty'], 'base' => $base];
        }

        return $out !== [] ? ($zero ? $out : array_values($out)) : throw new MaterialException('no_rows', [], 'rows');
    }

    /** @param array<string, mixed> $r */
    private static function factor(Business $business, array $r): int
    {
        return $r['factor'] ?? ItemUnits::factor($r['item'], $business, $r['unit_id']) ?? 1000000;
    }

    /** A store of the business itself: no site, no goods on the way, open. */
    private static function home(Business $business, mixed $id): StockLocation
    {
        return StockLocation::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->active()->noSites()->find($id) ?? throw new MaterialException('store', [], 'store_id');
    }

    private static function assertOpen(ConProject $project): void
    {
        if (! $project->isOpen()) {
            throw new MaterialException('over', ['project' => $project->name, 'state' => $project->stateLabel()], 'project_id');
        }
    }

    /** What was used before the last count is in that count already. @param array<int, array<string, mixed>> $rows */
    private static function assertAfterCount(ConProject $project, array $rows, string $day): void
    {
        $count = ConMaterialPaper::query()->withoutGlobalScope('business')->where('project_id', $project->getKey())->where('kind', ConMaterialPaper::COUNT)->where('state', ConMaterialPaper::DONE)->where('day', '>', $day)
            ->whereHas('lines', fn ($q) => $q->whereIn('item_id', array_map(fn (array $r) => (string) $r['item']->getKey(), $rows)))->orderByDesc('day')->first();

        if ($count !== null) {
            throw new MaterialException('before_count', ['day' => Display::date($count->day), 'paper' => $count->number()], 'day');
        }
    }

    /** The site first (both, in one order), then the paper. */
    public static function lockPaper(ConMaterialPaper $paper): ConMaterialPaper
    {
        ConProject::query()->withoutGlobalScope('business')->whereIn('id', array_filter([$paper->project_id, $paper->to_project_id]))->orderBy('id')->lockForUpdate()->get();

        return ConMaterialPaper::query()->withoutGlobalScope('business')->with(['project.operation', 'toProject', 'fromStore', 'toStore', 'voucher', 'lines.item.baseUnit', 'lines.item.packUnit'])->whereKey($paper->getKey())->lockForUpdate()->firstOrFail();
    }

    private static function takeBack(Business $business, ConMaterialPaper $paper, string $reason, string $userId): void
    {
        if ($paper->isCarried()) {
            $today = ProjectSettings::today();
            Posting::assertOpen($business, $today);
            $held = StockService::lockBalances($business, $paper->lines->flatMap(fn (ConMaterialLine $l) => [[(string) $l->item_id, (string) $paper->from_store_id], [(string) $l->item_id, (string) $paper->to_store_id]])->all());

            foreach ($paper->lines->groupBy('item_id') as $itemId => $lines) {
                $need = $lines->sum(fn (ConMaterialLine $l) => Num::parse((string) $l->qty_base, Num::QTY));
                $have = $held[$itemId.'|'.$paper->to_store_id] ?? 0;

                // Also where the business lets its stock go below nothing: these goods have gone on.
                if ($have < $need) {
                    throw new MaterialException('gone_on', ['item' => $lines[0]->item->name, 'store' => $paper->toStore->name, 'have' => self::text($business, $lines[0]->item, max(0, $have)), 'need' => self::text($business, $lines[0]->item, $need)], 'reason');
                }
            }

            StockService::reverse($business, $paper, $today, $reason, userId: $userId);
            self::cross($paper, $reason, $userId);

            return;
        }

        // First the mark: then MaterialKeeper has nothing left to do.
        self::cross($paper, $reason, $userId);

        if ($paper->voucher !== null && $paper->voucher->isPosted()) {
            Vouchers::reverse($paper->voucher, $reason, $userId);
        }
    }

    private static function cross(ConMaterialPaper $paper, string $reason, ?string $userId): void
    {
        $paper->forceFill(['state' => ConMaterialPaper::UNDONE, 'undo_reason' => mb_substr($reason, 0, 250), 'undone_at' => now(), 'undone_by' => $userId])->save();
        Audit::record('service.contractor.material.undone', $paper, summary: __('con_materials.audit.undone', ['paper' => $paper->number('bn'), 'reason' => $reason], 'bn'), business: (string) $paper->business_id);
    }

    public static function text(Business $business, Item $item, int $base): string
    {
        return StockQty::text($item, Num::format($base, Num::QTY), $business);
    }
}
