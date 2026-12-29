<?php

namespace App\Modules\BrickGoods\Support;

use App\Models\Business;
use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\BrickGoods\Models\BrickGood;
use App\Modules\BrickGoods\Models\BrickSorting;
use App\Modules\BrickGoods\Models\BrickSortingLine;
use App\Modules\BrickSeasons\Models\BrickOut;
use App\Modules\BrickSeasons\Models\BrickSeason;
use App\Modules\BrickSeasons\Support\BrickException;
use App\Modules\BrickSeasons\Support\Kiln;
use App\Modules\BrickSeasons\Support\Seasons;
use App\Modules\Ledger\Support\SystemAccounts;
use App\Modules\Stock\Support\Num;
use App\Modules\Stock\Support\StockAccounts;
use App\Modules\Stock\Support\Stores;
use App\Modules\Vouchers\Support\Vouchers;
use App\Support\Audit\Audit;
use App\Support\Display;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M72.04 The only writer of brick_sortings: ready bricks of a season, put
 * into classes and a store with one voucher brick_stock. Never more than came
 * out of the kiln and is not sorted yet: the business and then the season are
 * locked, as everywhere at the kiln. A season that is over can still be
 * sorted. Taken back here or on the general page of vouchers, SortingKeeper
 * marks the row. Added by hand (batch 43).
 */
final class Sortings
{
    /** Ready and not sorted yet. @return array{good: int, broken: int} */
    public static function waiting(BrickSeason $season): array
    {
        $now = Kiln::now($season);
        $sorted = self::sorted([(string) $season->getKey()])[(string) $season->getKey()];

        return ['good' => $now['good'] - $sorted['good'], 'broken' => $now['broken'] - $sorted['broken']];
    }

    /** @param list<string> $ids seasons @return array<string, array{good: int, broken: int}> */
    public static function sorted(array $ids): array
    {
        $out = array_fill_keys($ids, ['good' => 0, 'broken' => 0]);

        foreach (DB::table('brick_sortings')->whereIn('season_id', $ids)->whereNull('undone_at')->groupBy('season_id')->selectRaw('season_id, sum(good) as good, sum(broken) as broken')->get() as $r) {
            $out[$r->season_id] = ['good' => (int) $r->good, 'broken' => (int) $r->broken];
        }

        return $out;
    }

    /**
     * $data: form_key, day, classes (id of a class => bricks), store (null =
     * the main one), words. The same form once more gives what is there.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws BrickException cancelled, nothing, class, day_before, day_ahead, too_many, too_many_broken|\App\Modules\Vouchers\Support\VoucherException
     */
    public static function write(Business $b, BrickSeason $given, array $data, string $userId, ?BrickOut $out = null): BrickSorting
    {
        return DB::transaction(function () use ($b, $given, $data, $userId, $out) {
            $season = Seasons::lock($given);
            $key = strtolower((string) $data['form_key']);
            $again = BrickSorting::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->where('form_key', $key)->first();

            if ($again !== null) {
                return $again;
            }

            $season->state === BrickSeason::CANCELLED && throw Classes::no('cancelled');
            self::day($season, (string) $data['day']);
            [$classes, $good, $broken] = self::pick($b, (array) ($data['classes'] ?? []));
            $waits = $out === null ? self::waiting($season) : ['good' => $out->good, 'broken' => $out->broken];
            [$goods, $brokens] = [array_sum($good), array_sum($broken)];
            $goods <= $waits['good'] || throw Classes::no($out === null ? 'too_many' : 'too_many_out', ['n' => Display::quantity($waits['good'])], 'classes');
            $brokens <= $waits['broken'] || throw Classes::no($out === null ? 'too_many_broken' : 'too_many_out_broken', ['n' => Display::quantity($waits['broken'])], 'classes');

            $store = self::store($b, $data['store'] ?? null);
            SystemAccounts::ensure($b, BrickStockType::MOVED);
            StockAccounts::ensureBooks($b);
            $of = Worth::of($b, $season, $goods);
            $worth = Worth::share($of['paisa'], $good) + array_map(fn () => 0, $broken);
            $lines = [];

            foreach ($good + $broken as $id => $n) {
                $item = $classes[$id]->item;
                $lines[] = ['line_kind' => VoucherLine::ITEM, 'item_id' => (string) $item->getKey(), 'stock_location_id' => $store, 'description' => mb_substr($item->name, 0, 200), 'qty' => Num::format($n * 1000, Num::QTY), 'unit_id' => (string) $item->base_unit_id, 'factor' => '1.000000', 'qty_base' => Num::format($n * 1000, Num::QTY),
                    'rate_paisa' => $n > 0 ? intdiv($worth[$id], $n) : 0, 'amount_paisa' => $worth[$id]];
            }

            $voucher = Vouchers::create($b, 'brick_stock', ['voucher_date' => $data['day'], 'operation_id' => (string) $season->operation_id, 'client_uuid' => $key], $lines, $userId);
            $words = Str::squish((string) ($data['words'] ?? ''));
            $row = new BrickSorting;
            $row->forceFill(['business_id' => $b->getKey(), 'season_id' => $season->getKey(), 'out_id' => $out?->getKey(), 'voucher_id' => $voucher->getKey(), 'day' => $data['day'], 'good' => $goods, 'broken' => $brokens, 'basis' => $of['basis'], 'words' => $words === '' ? null : mb_substr($words, 0, 200), 'form_key' => $key, 'created_by' => $userId])->save();

            foreach ($good + $broken as $id => $n) {
                (new BrickSortingLine)->forceFill(['business_id' => $b->getKey(), 'sorting_id' => $row->getKey(), 'brick_good_id' => $id, 'qty' => $n])->save();
            }

            self::audit('sorted', $row);

            return $row->setRelation('season', $season)->setRelation('voucher', $voucher);
        });
    }

    /** Written by mistake: the bricks wait for sorting again. Refused by the stock when they were sold already. @throws BrickException gone, why|\App\Modules\Stock\Support\StockException */
    public static function undo(BrickSorting $given, ?string $reason, string $userId): BrickSorting
    {
        return DB::transaction(function () use ($given, $reason, $userId) {
            Seasons::lock($given->season);
            $row = BrickSorting::query()->withoutGlobalScope('business')->whereKey($given->getKey())->lockForUpdate()->firstOrFail();
            $row->stands() || throw Classes::no('gone');
            Vouchers::reverse(Voucher::query()->withoutGlobalScope('business')->findOrFail($row->voucher_id), (string) __('brick_goods.taken_back', ['why' => mb_substr(Seasons::word($reason) ?? throw Classes::no('why', [], 'reason'), 0, 200)], 'bn'), $userId);

            return $row->refresh();
        });
    }

    /** Asked by SortingKeeper before the voucher is taken back, with the season locked: what was put right on these bricks goes first (batch 44). */
    public static function goes(Voucher $voucher): void
    {
        $row = BrickSorting::query()->withoutGlobalScope('business')->where('voucher_id', $voucher->getKey())->standing()->lockForUpdate()->first();
        $row === null || PutRight::sortingGone($row, null);
    }

    /** Told by SortingKeeper, in the transaction in which the voucher is taken back. */
    public static function takenBack(Voucher $voucher): void
    {
        $row = BrickSorting::query()->withoutGlobalScope('business')->where('voucher_id', $voucher->getKey())->standing()->first();

        if ($row !== null) {
            $row->forceFill(['undone_at' => now()])->save();
            self::audit('undone', $row);
        }
    }

    /** Asked by KilnWork, with the season locked: may this entry of bricks taken out go? @throws BrickException sorted_with, sorted_already */
    public static function mayLose(BrickOut $out): void
    {
        BrickSorting::query()->withoutGlobalScope('business')->where('out_id', $out->getKey())->standing()->exists() && throw Classes::no('sorted_with');
        $waits = self::waiting($out->season);
        $waits['good'] >= $out->good && $waits['broken'] >= $out->broken || throw Classes::no('sorted_already');
    }

    /** One of this kiln, or 404. */
    public static function find(Business $b, string $id): BrickSorting
    {
        abort_unless(Str::isUuid($id), 404);

        return BrickSorting::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->with('season')->findOrFail($id);
    }

    /** The owner deletes the account: words of the closed kilns go, the figures stay in the books. */
    public static function forget(string $userId): void
    {
        DB::table('brick_sortings')->whereIn('business_id', DB::table('businesses')->where('owner_id', $userId)->where('status', 'closed')->select('id'))->update(['words' => null, 'updated_at' => now()]);
    }

    // ------------------------------------------------------------------ steps

    /** @param array<string, mixed> $typed @return array{0: \Illuminate\Support\Collection<string, BrickGood>, 1: array<string, int>, 2: array<string, int>} classes, good and broken ones by class @throws BrickException nothing, class */
    private static function pick(Business $b, array $typed): array
    {
        $classes = Classes::all($b);
        $good = $broken = [];

        foreach ($typed as $id => $n) {
            if ((int) $n <= 0) {
                continue;
            }

            $class = $classes->get((string) $id) ?? throw Classes::no('class', [], 'classes');
            $class->isBroken() ? $broken[(string) $id] = (int) $n : $good[(string) $id] = (int) $n;
        }

        $good === [] && $broken === [] && throw Classes::no('nothing', [], 'classes');

        return [$classes, $good, $broken];
    }

    /** Not ahead, and not before the first bricks came out. @throws BrickException day_before, day_ahead */
    private static function day(BrickSeason $season, string $day): void
    {
        $day <= Seasons::today() || throw Seasons::no('day_ahead', [], 'day');
        $first = DB::table('brick_outs')->where('season_id', $season->getKey())->whereNull('undone_at')->min('day');
        $first === null || $day >= substr((string) $first, 0, 10) || throw Classes::no('day_before', ['date' => Display::date(\Carbon\CarbonImmutable::parse((string) $first))], 'day');
    }

    /** @throws BrickException store */
    private static function store(Business $b, mixed $id): string
    {
        $main = (string) Stores::ensureDefault($b)->getKey();

        return blank($id) ? $main : (isset(Stores::options($b, withField: false)[(string) $id]) ? (string) $id : throw Classes::no('store', [], 'store'));
    }

    private static function audit(string $event, BrickSorting $row): void
    {
        Audit::record('commerce.brick.stock.'.$event, $row, summary: (string) __('brick_goods.audit.'.$event, ['good' => Display::quantity($row->good), 'broken' => Display::quantity($row->broken)], 'bn'), meta: ['season_id' => (string) $row->season_id], business: (string) $row->business_id);
    }
}
