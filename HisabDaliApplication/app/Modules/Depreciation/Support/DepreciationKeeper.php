<?php

namespace App\Modules\Depreciation\Support;

use App\Models\Business;
use App\Models\Voucher;
use App\Modules\Assets\Support\AssetRegister;
use App\Modules\Assets\Support\AssetRuleException;
use App\Modules\Depreciation\Models\AssetBook;
use App\Modules\Depreciation\Models\AssetDisposal;
use App\Modules\Depreciation\Models\DepreciationLine;
use App\Modules\Depreciation\Models\DepreciationRun;
use App\Modules\Depreciation\Models\DepreciationTerm;
use App\Modules\Vouchers\Support\VoucherException;
use App\Modules\Vouchers\Support\VoucherKeeper;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * M33.05 Vouchers that are reversed, from whatever page: depreciation goes
 * as a whole period, the newest first, never in closed books; a cost stays
 * while depreciation stands on it, whoever wrote that cost (a purchase, an
 * instalment plan, this module). The rows here follow the voucher. Added by
 * hand (batch 25).
 */
final class DepreciationKeeper implements VoucherKeeper
{
    public static function beforeReverse(Voucher $voucher): void
    {
        match ($voucher->voucher_type) {
            'depreciation' => self::period($voucher),
            'asset_disposal' => self::disposal($voucher),
            'asset_cost' => self::ownCost($voucher),
            default => self::otherCost($voucher),
        };
    }

    public static function afterReverse(Voucher $voucher): void
    {
        match ($voucher->voucher_type) {
            'depreciation' => self::periodGone($voucher),
            'asset_disposal' => self::disposalGone($voucher),
            'asset_cost' => self::ownCostGone($voucher),
            default => self::otherCostGone($voucher),
        };
    }

    // ------------------------------------------------------------------ may it go?

    private static function period(Voucher $voucher): void
    {
        self::openBooks($voucher);
        $run = self::run($voucher);

        if ($run === null) {
            return;
        }

        $lines = $run->lines()->whereNull('undone_at')->with('asset')->get();
        $books = $lines->pluck('asset_book_id')->all();
        $end = $run->ends_on->toDateString();
        $later = DepreciationLine::query()->withoutGlobalScope('business')->whereIn('asset_book_id', $books)->whereNull('undone_at')->where('to_on', '>', $end)->orderByDesc('to_on')->with(['asset', 'run'])->first();

        if ($later !== null) {
            throw new VoucherException('newer_first', $later->run_id === null ? __('depreciation.errors.gone_first', ['name' => $later->asset->name])
                : __('depreciation.errors.newer_first', ['period' => Runs::label($later->run->period_kind, $later->run->starts_on->toDateString(), $later->run->ends_on->toDateString())]), ['field' => 'reason']);
        }

        $gone = AssetBook::query()->withoutGlobalScope('business')->whereIn('id', $books)->where('state', AssetBook::GONE)->with('asset')->first();

        if ($gone !== null) {
            throw new VoucherException('gone_first', __('depreciation.errors.gone_first', ['name' => $gone->asset->name]), ['field' => 'reason']);
        }

        $changed = DepreciationTerm::query()->withoutGlobalScope('business')->whereIn('asset_book_id', $books)->whereNull('dropped_at')->where('effective_on', '>', $end)->first();

        if ($changed !== null) {
            throw new VoucherException('rule_first', __('depreciation.errors.rule_newer', ['name' => $lines->firstWhere('asset_book_id', $changed->asset_book_id)?->asset?->name]), ['field' => 'reason']);
        }
    }

    private static function disposal(Voucher $voucher): void
    {
        self::openBooks($voucher);
    }

    private static function ownCost(Voucher $voucher): void
    {
        self::lock($voucher);
        [$book, $term] = self::ofCost($voucher);

        if ($book === null) {
            return;
        }

        $stands = $book->lines()->when($term !== null, fn ($q) => $q->where('term_id', $term->getKey()))->exists();

        if ($stands || $book->state === AssetBook::GONE) {
            throw new VoucherException('depreciated_first', __('depreciation.errors.'.($book->state === AssetBook::GONE ? 'gone_first' : 'depreciated_first'), ['name' => $book->asset->name]), ['field' => 'reason']);
        }

        $newer = $book->terms->whereNull('dropped_at')->contains(fn (DepreciationTerm $t) => $term === null ? $t->voucher_id !== null : $t->version > $term->version);

        if ($newer) {
            throw new VoucherException('rule_first', __('depreciation.errors.rule_newer', ['name' => $book->asset->name]), ['field' => 'reason']);
        }
    }

    /** A purchase or anything else that put the cost of assets in the books. */
    private static function otherCost(Voucher $voucher): void
    {
        $books = self::booksOf($voucher);

        if ($books->isEmpty()) {
            return;
        }

        self::lock($voucher);

        foreach (self::booksOf($voucher) as $book) {
            if ($book->state === AssetBook::GONE || $book->lines()->exists()) {
                throw new VoucherException('depreciated_first', __('depreciation.errors.'.($book->state === AssetBook::GONE ? 'gone_first' : 'depreciated_first'), ['name' => $book->asset->name]), ['field' => 'reason']);
            }
        }
    }

    // ------------------------------------------------------------------ it went

    private static function periodGone(Voucher $voucher): void
    {
        if (($run = self::run($voucher)) !== null) {
            $run->forceFill(['undone_at' => now()])->save();
            DepreciationLine::query()->withoutGlobalScope('business')->where('run_id', $run->getKey())->whereNull('undone_at')->update(['undone_at' => now(), 'updated_at' => now()]);
        }
    }

    private static function disposalGone(Voucher $voucher): void
    {
        $gone = AssetDisposal::query()->withoutGlobalScope('business')->where('voucher_id', $voucher->getKey())->with(['asset', 'book'])->first();

        if ($gone === null) {
            return;
        }

        $gone->forceFill(['undone_at' => now()])->save();
        DepreciationLine::query()->withoutGlobalScope('business')->where('disposal_id', $gone->getKey())->whereNull('undone_at')->update(['undone_at' => now(), 'updated_at' => now()]);
        $gone->book->forceFill(['state' => AssetBook::ACTIVE])->save();

        try {
            AssetRegister::restore($gone->asset);
        } catch (AssetRuleException $e) {
            throw new VoucherException('asset_back', $e->getMessage(), ['field' => 'reason']);
        }
    }

    private static function ownCostGone(Voucher $voucher): void
    {
        [$book, $term] = self::ofCost($voucher);

        if ($term !== null) {
            $term->forceFill(['dropped_at' => now()])->save();
        } elseif ($book !== null) {
            Books::close($book);
        }
    }

    private static function otherCostGone(Voucher $voucher): void
    {
        foreach (self::booksOf($voucher) as $book) {
            // Nothing is left of its cost: it has no place here any more. With a part left, its rule has to be looked at again (Runs::waiting says so).
            if ($book->state === AssetBook::ACTIVE && $book->voucher_id === null && Books::ledger($book)['cost'] === 0) {
                Books::close($book);
            }
        }
    }

    // ------------------------------------------------------------------ small helpers

    /** Books that are closed stay as they are; everything here goes one after the other. */
    private static function openBooks(Voucher $voucher): void
    {
        $lock = DepreciationSettings::lockDate(self::lock($voucher));

        if ($lock !== null && $voucher->voucher_date->toDateString() <= $lock) {
            throw new VoucherException('locked', __('depreciation.errors.locked', ['date' => Display::date(CarbonImmutable::parse($lock))]), ['field' => 'reason']);
        }
    }

    private static function lock(Voucher $voucher): Business
    {
        return Books::lock(Business::query()->findOrFail($voucher->business_id));
    }

    private static function run(Voucher $voucher): ?DepreciationRun
    {
        return DepreciationRun::query()->withoutGlobalScope('business')->where('voucher_id', $voucher->getKey())->first();
    }

    /** @return array{0: ?AssetBook, 1: ?DepreciationTerm} the term only when the voucher came with a change of the rule */
    private static function ofCost(Voucher $voucher): array
    {
        $term = DepreciationTerm::query()->withoutGlobalScope('business')->where('voucher_id', $voucher->getKey())->first();
        $book = AssetBook::query()->withoutGlobalScope('business')->where('state', '!=', AssetBook::CANCELLED)
            ->where(fn ($q) => $term === null ? $q->where('voucher_id', $voucher->getKey()) : $q->whereKey($term->asset_book_id))->with(['terms', 'asset'])->first();

        return [$book, $term];
    }

    /** @return Collection<int, AssetBook> the assets of this register whose cost the voucher wrote */
    private static function booksOf(Voucher $voucher): Collection
    {
        if ($voucher->journal_entry_id === null) {
            return collect();
        }

        $assets = DB::table('ledger_lines as ll')->join('accounts as a', 'a.id', '=', 'll.account_id')->where('ll.entry_id', $voucher->journal_entry_id)->where('a.subtype', 'fixed_asset')->whereNotNull('ll.asset_id')->select('ll.asset_id');

        return AssetBook::query()->withoutGlobalScope('business')->where('business_id', $voucher->business_id)->where('state', '!=', AssetBook::CANCELLED)->whereIn('asset_id', $assets)->with('asset')->get();
    }
}
