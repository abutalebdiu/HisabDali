<?php

namespace App\Modules\BrickGoods\Support;

use App\Models\Voucher;
use App\Modules\BrickCosts\Support\KilnCosts;
use App\Modules\BrickSeasons\Models\BrickSeason;
use App\Modules\BrickSeasons\Support\Seasons;
use App\Modules\Stock\Models\StockEntry;
use App\Modules\Vouchers\Support\VoucherException;
use App\Modules\Vouchers\Support\VoucherKeeper;
use App\Modules\Vouchers\Support\VoucherWatcher;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * M72.04 Told of every voucher that is a cost of a season, whatever page wrote
 * it: when one is taken back the bricks sorted since lose their share of it
 * (PutRight), and when one is written in its place they take it again. Also of
 * bricks that come back from a buyer after that. The
 * season is locked before anything of the voucher is, but after the wages: in
 * vouchers.keepers this stands behind WorkWages\Support\WageKeeper. Added by
 * hand (batch 44).
 */
final class WorthKeeper implements VoucherKeeper, VoucherWatcher
{
    /** Written by the bricks themselves. */
    private const OWN = ['brick_stock', 'brick_worth'];

    /** @throws VoucherException worth_alone */
    public static function beforeReverse(Voucher $voucher): void
    {
        $voucher->voucher_type !== 'brick_worth' || throw new VoucherException('worth_alone', __('brick_goods.errors.worth_alone'));

        foreach (self::seasons($voucher) as [$season]) {
            Seasons::lock($season);
        }

        self::hasBricks($voucher) && Voucher::query()->withoutGlobalScope('business')->whereKey($voucher->getKey())->where('status', Voucher::POSTED)->exists() && PutRight::paper($voucher, true, Auth::id());
    }

    public static function afterReverse(Voucher $voucher): void
    {
        // First the bricks this voucher took or brought, sold, used in the kiln or given back to who sold them, then its cost: the engine
        // moved them at the cost of the day it was written.
        self::hasBricks($voucher) && PutRight::paper($voucher, false, $voucher->reversed_by);

        foreach (self::seasons($voucher) as [$season, $paisa]) {
            $paisa <= 0 || PutRight::gone($voucher, $season, $paisa, $voucher->reversed_by);
        }
    }

    public static function created(Voucher $voucher, string $origin, string $channel): void
    {
        foreach (self::seasons($voucher) as [$season, $paisa]) {
            $old = $paisa > 0 && $voucher->ref_voucher_id !== null ? Voucher::query()->withoutGlobalScope('business')->where('business_id', $voucher->business_id)->where('status', Voucher::REVERSED)->find($voucher->ref_voucher_id) : null;

            if ($old !== null) {
                PutRight::anew($voucher, $old, Seasons::lock($season), $paisa, $voucher->created_by);
            } elseif ($paisa < 0) {
                PutRight::hold($voucher, Seasons::lock($season), $voucher->created_by);
            }
        }

        $voucher->voucher_type === 'sale_return' && PutRight::cameBack($voucher, $voucher->created_by);
    }

    /** For Stock\Support\Adjustments::reverse: a paper about sorted bricks (damaged, counted) is taken back. The seasons are locked before the paper is; for everybody else this is one small look. Batch 45. */
    public static function entryAsked(string $entryId, ?string $userId): void
    {
        if (! self::ofBricks($entryId)) {
            return;
        }

        $entry = StockEntry::query()->withoutGlobalScope('business')->findOrFail($entryId);
        BrickSeason::query()->withoutGlobalScope('business')->where('business_id', $entry->business_id)->whereIn('id', DB::table('brick_sortings')->where('business_id', $entry->business_id)->select('season_id'))->orderBy('id')->get()->each(fn (BrickSeason $s) => Seasons::lock($s));
        $entry->refresh()->isReversed() || PutRight::paper($entry, true, $userId);
    }

    /** And afterwards: what its bricks lost since they went leaves the stock again. */
    public static function entryUndone(StockEntry $entry, ?string $userId): void
    {
        self::ofBricks((string) $entry->getKey()) && PutRight::paper($entry, false, $userId);
    }

    /** Are bricks of the kiln on it? Not on papers the bricks write themselves. */
    private static function hasBricks(Voucher $voucher): bool
    {
        return ! in_array($voucher->voucher_type, self::OWN, true) && DB::table('voucher_lines as l')->join('brick_goods as g', 'g.item_id', '=', 'l.item_id')->where('l.voucher_id', $voucher->getKey())->exists();
    }

    private static function ofBricks(string $entryId): bool
    {
        return DB::table('stock_entry_lines as l')->join('brick_goods as g', 'g.item_id', '=', 'l.item_id')->where('l.stock_entry_id', $entryId)->exists();
    }

    /** @return list<array{0: BrickSeason, 1: int}> seasons this voucher is a cost of, and how much */
    private static function seasons(Voucher $voucher): array
    {
        if (in_array($voucher->voucher_type, self::OWN, true) || ($voucher->operation_id === null && $voucher->lines->whereNotNull('operation_id')->isEmpty())) {
            return [];
        }

        // Nobody but a kiln has seasons: everybody else's voucher is done with one small look.
        if (! BrickSeason::query()->withoutGlobalScope('business')->where('business_id', $voucher->business_id)->exists()) {
            return [];
        }

        $costs = KilnCosts::ofVoucher($voucher);

        return $costs === [] ? [] : BrickSeason::query()->withoutGlobalScope('business')->where('business_id', $voucher->business_id)->whereIn('operation_id', array_keys($costs))->orderBy('id')->get()->map(fn (BrickSeason $s) => [$s, $costs[(string) $s->operation_id]])->all();
    }
}
