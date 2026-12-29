<?php

namespace App\Modules\BookSeasons\Support;

use App\Models\Business;
use App\Models\User;
use App\Modules\BookGoods\Models\BookGood;
use App\Modules\BookGoods\Support\BookShelf;
use App\Modules\BookSeasons\Models\BookSeason;
use App\Modules\CoreReports\Support\Fmt;
use App\Modules\Reports\Support\ReportExport;
use App\Modules\Reports\Support\ReportPeriod;
use App\Modules\Reports\Support\ReportRegistry;
use Illuminate\Support\Collection;
use Symfony\Component\HttpFoundation\Response;

/** M66.04 What to order for a season, how it went, and bought, sold, sent back and left by publisher; on paper and in Excel. Added by hand (batch 40). */
final class SeasonReport
{
    public const TO_BUY = 'commerce.book_shop.season_to_buy';

    public const SEASON = 'commerce.book_shop.season';

    public const PUBLISHERS = 'commerce.book_shop.publishers';

    /** @param array<string, list<array<string, mixed>>> $groups of SeasonFigures::toBuy() */
    public static function toBuy(Business $b, User $user, BookSeason $season, array $groups, string $format): Response
    {
        $rows = [];

        foreach ($groups as $publisher => $goods) {
            foreach ($goods as $r) {
                $rows[] = ['publisher' => self::word((string) $publisher), 'good' => $r['good']->item->name, 'class' => (string) $r['good']->className(), 'planned' => Fmt::qty((int) $r['planned']), 'asked' => Fmt::qty($r['asked']), 'have' => Fmt::qty($r['have']), 'buy' => Fmt::qty($r['buy'], $r['good']->item->unitSymbol())];
            }
        }

        return self::respond($b, $user, self::TO_BUY, ReportPeriod::make('custom', SeasonSettings::today(), SeasonSettings::today()), ['publisher', 'good', 'class', 'planned', 'asked', 'have', 'buy'], $rows, null, [__('book_seasons.singular') => $season->name], $format);
    }

    /** @param Collection<int, array<string, mixed>> $rows of SeasonFigures::season() */
    public static function season(Business $b, User $user, BookSeason $season, Collection $rows, string $tab, string $format): Response
    {
        $keys = $tab === 'left' ? ['publisher', 'good', 'bought', 'returned', 'kept'] : ['good', 'publisher', 'planned', 'bought', 'sold', 'returned', 'left'];
        $lines = ($tab === 'left' ? $rows->sortBy(fn (array $r) => [(string) $r['good']->publisher === '' ? 1 : 0, (string) $r['good']->publisher]) : $rows)->map(fn (array $r) => ['good' => $r['good']->item->name, 'publisher' => self::word((string) $r['good']->publisher), 'planned' => $r['planned'] === null ? '' : Fmt::qty($r['planned']), 'bought' => Fmt::qty($r['bought']), 'sold' => Fmt::qty($r['sold']), 'returned' => Fmt::qty($r['returned']), 'left' => Fmt::qty($r['left']), 'kept' => Fmt::qty($r['kept'])])->values()->all();

        return self::respond($b, $user, self::SEASON, ReportPeriod::make('custom', ...$season->span()), $keys, $lines, null, [__('book_seasons.singular') => $season->name], $format);
    }

    /**
     * One line for each publisher as the shop wrote it on the goods, those with the most bought first.
     *
     * @return list<array{publisher: string, titles: int, bought: int, sold: int, returned: int, left: int, worth: int}>
     */
    public static function byPublisher(Business $b, ReportPeriod $p): array
    {
        $moved = SeasonFigures::moved($b, $p->from->toDateString(), $p->to->toDateString());

        return BookShelf::query($b)->get()->groupBy(fn (BookGood $g) => 'w'.trim((string) $g->publisher))->map(function (Collection $of, string $key) use ($moved) {
            $sum = fn (string $k) => (int) $of->sum(fn (BookGood $g) => $moved[(string) $g->item_id][$k] ?? 0);

            return ['publisher' => substr($key, 1), 'titles' => $of->count(), 'bought' => $sum('bought'), 'sold' => $sum('sold'), 'returned' => $sum('returned'), 'left' => (int) $of->sum(fn (BookGood $g) => SeasonFigures::have($g)), 'worth' => (int) $of->sum(fn (BookGood $g) => (int) ($g->item->stockCost?->value_paisa ?? 0))];
        })->filter(fn (array $r) => $r['bought'] !== 0 || $r['sold'] !== 0 || $r['returned'] !== 0 || $r['left'] !== 0)
            ->sortBy([fn (array $x, array $y) => ($x['publisher'] === '') <=> ($y['publisher'] === ''), fn (array $x, array $y) => $y['bought'] <=> $x['bought'], fn (array $x, array $y) => strcmp($x['publisher'], $y['publisher'])])->values()->all();
    }

    /** @param list<array<string, mixed>> $rows of byPublisher() */
    public static function publishers(Business $b, User $user, ReportPeriod $p, array $rows, bool $costs, string $format): Response
    {
        $keys = ['publisher', 'titles', 'bought', 'sold', 'returned', 'left', ...($costs ? ['worth'] : [])];
        $line = fn (array $r) => ['titles' => Fmt::count($r['titles']), 'bought' => Fmt::qty($r['bought']), 'sold' => Fmt::qty($r['sold']), 'returned' => Fmt::qty($r['returned']), 'left' => Fmt::qty($r['left']), 'worth' => Fmt::money($r['worth'])];
        $total = array_map(fn (string $k) => (int) array_sum(array_column($rows, $k)), array_combine($k = ['titles', 'bought', 'sold', 'returned', 'left', 'worth'], $k));

        return self::respond($b, $user, self::PUBLISHERS, $p, $keys, array_map(fn (array $r) => ['publisher' => self::word($r['publisher'])] + $line($r), $rows), ['publisher' => __('publisher_returns.total')] + $line($total), [], $format);
    }

    public static function word(string $publisher): string
    {
        return $publisher === '' ? (string) __('book_seasons.no_publisher') : $publisher;
    }

    /** @param list<string> $keys @param list<array<string, string>> $rows @param array<string, string>|null $totals @param array<string, string> $filters */
    private static function respond(Business $b, User $user, string $key, ReportPeriod $p, array $keys, array $rows, ?array $totals, array $filters, string $format): Response
    {
        $only = fn (array $r) => array_intersect_key($r, array_flip($keys));

        return ReportExport::respond($b, $user, ReportRegistry::find($key), $p, array_map(fn (string $k) => ['key' => $k, 'label' => __('book_seasons.columns.'.$k), 'money' => $k === 'worth', 'align' => in_array($k, ['publisher', 'good', 'class'], true) ? 'left' : 'right'], $keys), array_map($only, $rows), $totals === null ? null : $only($totals), $format, true, $filters);
    }
}
