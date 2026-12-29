<?php

namespace App\Modules\BookSeasons\Support;

use App\Models\Business;
use App\Modules\BookGoods\Support\BookShelf;
use App\Modules\BookSeasons\Models\BookSeason;
use App\Modules\BookSeasons\Models\BookSeasonLine;
use App\Modules\Stock\Support\Num;
use App\Support\Audit\Audit;
use Illuminate\Support\Facades\DB;

/** M66.04 The seasons of a book shop and what it plans to sell in them. The only writer of book_seasons and book_season_lines. Added by hand (batch 40). */
final class SeasonPlan
{
    public static function query(Business $b)
    {
        return BookSeason::query()->withoutGlobalScope('business')->where('business_id', $b->getKey());
    }

    /** @param array{name: string, starts_on: string, ends_on: string, note: ?string} $data */
    public static function save(Business $b, ?BookSeason $season, array $data, ?string $userId): BookSeason
    {
        return DB::transaction(function () use ($b, $season, $data, $userId) {
            // One at a time for a shop: the days and the name must stay free until it is written.
            Business::query()->whereKey($b->getKey())->lockForUpdate()->firstOrFail();
            $row = $season === null ? new BookSeason : self::query($b)->lockForUpdate()->findOrFail($season->getKey());
            $season === null || self::open($row);
            $others = fn () => self::query($b)->when($row->exists, fn ($q) => $q->whereKeyNot($row->getKey()));

            if ($others()->whereRaw('lower(name) = ?', [mb_strtolower($data['name'])])->exists()) {
                throw new SeasonException('name_taken', ['name' => $data['name']], 'name');
            }

            if (($other = $others()->where('starts_on', '<=', $data['ends_on'])->where('ends_on', '>=', $data['starts_on'])->first()) !== null) {
                throw new SeasonException('days_taken', ['name' => $other->name, 'days' => $other->days()], 'starts_on');
            }

            $row->forceFill($data);
            $new = ! $row->exists;
            $new && $row->forceFill(['business_id' => $b->getKey(), 'created_by' => $userId]);
            $changed = $new ? [] : Audit::diff($row);
            $row->save();
            ($new || $changed !== []) && self::told($b, $row, $new ? 'created' : 'updated', $changed);

            return $row;
        });
    }

    public static function setState(Business $b, BookSeason $season, bool $open): void
    {
        DB::transaction(function () use ($b, $season, $open) {
            $row = self::query($b)->lockForUpdate()->findOrFail($season->getKey());

            if ($row->isOpen() !== $open) {
                $row->forceFill(['state' => $open ? BookSeason::OPEN : BookSeason::CLOSED])->save();
                self::told($b, $row, $open ? 'opened' : 'closed');
            }

            $season->setRawAttributes($row->getAttributes(), true);
        });
    }

    /**
     * What was typed for some goods; an empty quantity takes the good off the plan.
     *
     * @param  array<string, array{qty: ?string, note?: ?string}>  $rows  by item id, quantity in the smallest unit
     */
    public static function write(Business $b, BookSeason $season, array $rows): void
    {
        DB::transaction(function () use ($b, $season, $rows) {
            $row = self::query($b)->lockForUpdate()->findOrFail($season->getKey());
            self::open($row);
            $known = BookShelf::of($b, array_map(strval(...), array_keys($rows)));
            $lines = $row->lines()->whereIn('item_id', $known->keys()->all())->get()->keyBy('item_id');

            foreach ($rows as $id => $typed) {
                if (! $known->has((string) $id)) {
                    continue;
                }

                $line = $lines->get((string) $id);
                $note = array_key_exists('note', $typed) ? ($typed['note'] ?: null) : $line?->note;

                if (blank($typed['qty'])) {
                    $line?->delete();

                    continue;
                }

                $qty = Num::format(Num::parse((string) $typed['qty'], Num::QTY), Num::QTY);

                if ($line === null || (string) $line->planned_qty !== $qty || $line->note !== $note) {
                    ($line ?? (new BookSeasonLine)->forceFill(['business_id' => $b->getKey(), 'season_id' => $row->getKey(), 'item_id' => (string) $id]))->forceFill(['planned_qty' => $qty, 'note' => $note])->save();
                }
            }
        });
    }

    /**
     * As much as a year before, or so many percent more, for every good of the filters that was sold then. Goods with a plan stay unless $over.
     *
     * @param  array<string, mixed>  $filters  as BookShelf::query() takes them
     * @return int goods that were filled in
     */
    public static function fill(Business $b, BookSeason $season, array $filters, int $percent, bool $over): int
    {
        $last = array_filter(array_map(fn (array $m) => $m['sold'], SeasonFigures::moved($b, ...$season->yearBefore())), fn (int $n) => $n > 0);
        $items = $last === [] ? collect() : BookShelf::query($b, $filters)->whereIn('book_goods.item_id', array_keys($last))->pluck('book_goods.item_id')->map(strval(...));
        $there = $over ? [] : $season->lines()->pluck('item_id')->map(strval(...))->all();
        $rows = [];

        foreach ($items->diff($there) as $id) {
            // Whole pieces, never less than what the percent says.
            $rows[$id] = ['qty' => (string) intdiv($last[$id] * (100 + $percent) + 99999, 100000)];
        }

        $rows === [] || self::write($b, $season, $rows);

        return count($rows);
    }

    private static function open(BookSeason $season): void
    {
        $season->isOpen() || throw new SeasonException('closed');
    }

    /** @param array<string, mixed> $changes */
    private static function told(Business $b, BookSeason $row, string $what, array $changes = []): void
    {
        Audit::record('commerce.book_shop.season.'.$what, $row, summary: (string) __('book_seasons.audit.'.$what, ['name' => $row->name], 'bn'), changes: $changes, business: $b);
    }
}
