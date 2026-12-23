<?php

namespace App\Modules\PressStock\Support;

use App\Models\Business;
use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\InputUse\Support\OutCosts;
use App\Modules\Items\Models\Item;
use App\Modules\Ledger\Support\PostingException;
use App\Modules\Ledger\Support\SystemAccounts;
use App\Modules\PressJobs\Models\PressJob;
use App\Modules\PressJobs\Support\Jobs;
use App\Modules\PressRates\Support\PressSettings;
use App\Modules\PressStock\Models\PressUse;
use App\Modules\PressStock\Models\PressUseLine;
use App\Modules\PressStock\Support\Types\PressUseType;
use App\Modules\Stock\Models\StockLocation;
use App\Modules\Stock\Support\Num;
use App\Modules\Stock\Support\StockAccounts;
use App\Modules\Stock\Support\StockException;
use App\Modules\Stock\Support\StockService;
use App\Modules\Stock\Support\Stores;
use App\Modules\Vouchers\Support\VoucherException;
use App\Modules\Vouchers\Support\Vouchers;
use App\Support\Audit\Audit;
use App\Support\Display;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M46.04 The only writer of press_uses and press_use_lines: what a job took
 * out of the stock (voucher press_use, WU: Dr 5966 with the job / Cr stock,
 * at the moving average), and how much of it was spoilt. Paper the customer
 * brought is written in words only. Goods that come back from a job are no
 * entry of their own: the wrong one is taken back and written anew.
 *
 * Locks: the job first, then the numbers of the business, then the stock in
 * the order StockService does. Added by hand (batch 29).
 */
final class PaperUse
{
    /**
     * @param  array<string, mixed>  $data  day, store_id (empty: the main store), rows [[item_id, packs, qty, spoilt, spoilt_words]], own_words, note, form_key
     *
     * @throws PressStockException|StockException|PostingException|VoucherException
     */
    public static function write(PressJob $job, array $data, string $userId): PressUse
    {
        return DB::transaction(function () use ($job, $data, $userId) {
            $row = Jobs::lock($job);
            $business = Business::query()->findOrFail($row->business_id);
            DB::select('select pg_advisory_xact_lock(hashtext(?))', ['press_uses:'.$business->getKey()]);

            if (filled($data['form_key'] ?? null) && ($old = self::query($business)->where('form_key', $data['form_key'])->first()) !== null) {
                return $old;
            }
            if ((string) $data['day'] > PressSettings::today()) {
                throw new PressStockException('day_ahead', [], 'day');
            }

            $rows = self::rows($business, $data['rows'] ?? []);
            $own = self::text($data['own_words'] ?? null, 200);

            if ($rows === [] && $own === null) {
                throw new PressStockException('no_rows', [], 'rows');
            }

            $store = $rows === [] ? null : self::store($business, $data['store_id'] ?? null);
            $use = (new PressUse)->forceFill([
                'business_id' => $business->getKey(), 'no' => 1 + (int) self::query($business)->max('no'), 'job_id' => $row->getKey(), 'store_id' => $store?->getKey(), 'day' => $data['day'], 'own_words' => $own,
                'note' => self::text($data['note'] ?? null, 200), 'state' => PressUse::DONE, 'form_key' => $data['form_key'] ?? null, 'created_by' => $userId,
            ]);
            $use->save();
            $costs = $rows === [] ? [] : self::consume($business, $use, $row, $store, $rows, $userId);

            foreach ($rows as $i => $r) {
                (new PressUseLine)->forceFill([
                    'business_id' => $business->getKey(), 'use_id' => $use->getKey(), 'item_id' => $r['item']->getKey(), 'qty_base' => Num::format($r['base'], Num::QTY), 'spoilt_base' => Num::format($r['spoilt'], Num::QTY),
                    'spoilt_words' => $r['spoilt'] > 0 ? $r['words'] : null, 'cost_paisa' => $costs[$i], 'line_no' => $i + 1,
                ])->save();
            }

            Audit::record('service.press.stock.used', $use, summary: __('press_stock.audit.used', ['use' => $use->number('bn'), 'job' => $row->code(), 'n' => Display::number(count($rows))], 'bn'), business: $business);

            return $use->setRelation('job', $row)->load('lines.item');
        });
    }

    /** Written wrongly: the goods go back into the stock, the entry stays, crossed out. @throws PressStockException undone */
    public static function undo(PressUse $given, string $reason, string $userId): PressUse
    {
        return DB::transaction(function () use ($given, $reason, $userId) {
            $use = self::lock($given);
            $use->isDone() || throw new PressStockException('undone', ['use' => $use->number()], 'reason');
            // First the mark: then UseKeeper has nothing left to do.
            self::cross($use, $reason, $userId);
            $use->voucher !== null && $use->voucher->isPosted() && Vouchers::reverse($use->voucher, $reason, $userId);
            $given->setRawAttributes($use->getAttributes(), true);
            $given->unsetRelations();

            return $given;
        });
    }

    /** The voucher was reversed on the general page: its entry follows. */
    public static function voucherGone(Voucher $voucher): void
    {
        $use = PressUse::query()->withoutGlobalScope('business')->where('voucher_id', $voucher->getKey())->where('state', PressUse::DONE)->first();
        $use && self::cross($use, (string) $voucher->reversal_reason, $voucher->reversed_by === null ? null : (string) $voucher->reversed_by);
    }

    /** What stands in the books for paper and ink of the job, in paisa. @return array{cost: int} */
    public static function figures(PressJob $job): array
    {
        return ['cost' => JobCost::account($job, PressUseType::COST)];
    }

    /** The job, then the entry. */
    public static function lock(PressUse $use): PressUse
    {
        PressJob::query()->withoutGlobalScope('business')->whereKey($use->job_id)->lockForUpdate()->first();

        return PressUse::query()->withoutGlobalScope('business')->with(['job.operation', 'voucher', 'lines.item'])->whereKey($use->getKey())->lockForUpdate()->firstOrFail();
    }

    /** @return Builder<PressUse> */
    public static function query(Business $business): Builder
    {
        return PressUse::query()->withoutGlobalScope('business')->where('press_uses.business_id', $business->getKey());
    }

    /** The owner deletes the account: words of the closed presses go, the figures stay in the books. */
    public static function forget(string $userId): void
    {
        $uses = DB::table('press_uses')->whereIn('business_id', DB::table('businesses')->where('owner_id', $userId)->select('id'));
        DB::table('press_use_lines')->whereIn('use_id', (clone $uses)->select('id'))->update(['spoilt_words' => null, 'updated_at' => now()]);
        $uses->update(['own_words' => null, 'note' => null, 'undo_reason' => null, 'updated_at' => now()]);
    }

    // ------------------------------------------------------------------ steps

    /** One voucher for all rows. @param list<array<string, mixed>> $rows @return list<int> what each row cost */
    private static function consume(Business $business, PressUse $use, PressJob $job, StockLocation $store, array $rows, string $userId): array
    {
        StockAccounts::ensureBooks($business);
        SystemAccounts::ensure($business, PressUseType::COST);
        StockService::lockBalances($business, array_map(fn (array $r) => [(string) $r['item']->getKey(), (string) $store->getKey()], $rows));
        $guess = OutCosts::preview($business, array_map(fn (array $r) => ['item_id' => (string) $r['item']->getKey(), 'qty_base' => $r['base']], $rows));
        $voucher = Vouchers::create($business, 'press_use', [
            'voucher_date' => $use->day->toDateString(), 'operation_id' => $job->operation_id, 'notes' => mb_substr($job->name.($use->note !== null ? ': '.$use->note : ''), 0, 200), 'meta' => ['press_use_id' => (string) $use->getKey()],
        ], array_map(fn (array $r, int $i) => [
            'line_kind' => VoucherLine::ITEM, 'item_id' => (string) $r['item']->getKey(), 'stock_location_id' => (string) $store->getKey(), 'qty' => Num::format($r['base'], Num::QTY), 'unit_id' => (string) $r['item']->base_unit_id,
            'factor' => '1', 'qty_base' => Num::format($r['base'], Num::QTY), 'amount_paisa' => $guess[$i], 'rate_paisa' => OutCosts::rate($guess[$i], $r['base']), 'description' => $r['spoilt'] > 0 ? $r['words'] : null,
            'meta' => ['expense_code' => PressUseType::COST],
        ], $rows, array_keys($rows)), $userId);
        $use->forceFill(['voucher_id' => $voucher->getKey()])->save();
        $moves = collect($voucher->getRelation('movements') ?? [])->values();

        return array_map(fn (int $i) => isset($moves[$i]) ? abs((int) $moves[$i]->total_cost_paisa) : $guess[$i], array_keys($rows));
    }

    /**
     * What somebody typed, in the base unit. A row without a quantity is left out.
     *
     * @param  array<int, array<string, mixed>>  $given
     * @return list<array{item: Item, base: int, spoilt: int, words: ?string}>
     *
     * @throws PressStockException item, same_item, whole, spoilt_more, spoilt_alone, too_much
     */
    private static function rows(Business $business, array $given): array
    {
        $given = array_filter($given, fn ($r) => is_array($r) && filled($r['item_id'] ?? null) && (filled($r['packs'] ?? null) || filled($r['qty'] ?? null) || filled($r['spoilt'] ?? null)));
        $items = Item::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->whereKey(array_filter(array_unique(array_map(fn ($r) => (string) $r['item_id'], $given)), Str::isUuid(...)))->with(['baseUnit', 'packUnit'])->get()->keyBy(fn (Item $i) => (string) $i->getKey());
        $out = [];

        foreach ($given as $i => $r) {
            $item = $items[(string) $r['item_id']] ?? null;

            if ($item === null || $item->item_type === 'service' || ! $item->track_stock) {
                throw new PressStockException('item', [], 'rows.'.$i.'.qty');
            }

            $name = ['item' => $item->name];
            isset($out[(string) $item->getKey()]) && throw new PressStockException('same_item', $name, 'rows.'.$i.'.qty');
            // Packs as thousandths times what a pack holds.
            $base = Num::mulDiv(Num::parse((string) ($r['packs'] ?? ''), Num::QTY), PackQty::pack($item), 1000) + Num::parse((string) ($r['qty'] ?? ''), Num::QTY);
            $spoilt = Num::parse((string) ($r['spoilt'] ?? ''), Num::QTY);

            if ($base <= 0 && $spoilt <= 0) {
                continue;
            }

            $base <= 0 && throw new PressStockException('spoilt_alone', $name, 'rows.'.$i.'.spoilt');
            $base > 99999999999 && throw new PressStockException('too_much', $name, 'rows.'.$i.'.qty');
            $spoilt < 0 || $spoilt > $base ? throw new PressStockException('spoilt_more', $name, 'rows.'.$i.'.spoilt') : null;
            PackQty::whole($item) && ($base % 1000 !== 0 || $spoilt % 1000 !== 0) && throw new PressStockException('whole', $name + ['unit' => $item->unitSymbol()], 'rows.'.$i.'.qty');
            $out[(string) $item->getKey()] = ['item' => $item, 'base' => $base, 'spoilt' => $spoilt, 'words' => self::text($r['spoilt_words'] ?? null, 120)];
        }

        return array_values($out);
    }

    private static function store(Business $business, mixed $id): StockLocation
    {
        if (blank($id)) {
            return Stores::ensureDefault($business);
        }

        return (Str::isUuid($id) ? StockLocation::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->active()->find($id) : null) ?? throw new PressStockException('store', [], 'store_id');
    }

    private static function cross(PressUse $use, string $reason, ?string $userId): void
    {
        $use->forceFill(['state' => PressUse::UNDONE, 'undo_reason' => mb_substr($reason, 0, 250), 'undone_at' => now(), 'undone_by' => $userId])->save();
        Audit::record('service.press.stock.undone', $use, summary: __('press_stock.audit.undone', ['use' => $use->number('bn'), 'reason' => $reason], 'bn'), business: (string) $use->business_id);
    }

    private static function text(mixed $value, int $max): ?string
    {
        $value = trim((string) $value);

        return $value === '' ? null : mb_substr($value, 0, $max);
    }
}
