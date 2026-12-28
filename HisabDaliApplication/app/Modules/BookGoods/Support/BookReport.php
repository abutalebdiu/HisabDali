<?php

namespace App\Modules\BookGoods\Support;

use App\Models\Business;
use App\Models\User;
use App\Modules\BookGoods\Models\BookGood;
use App\Modules\CoreReports\Support\Fmt;
use App\Modules\Reports\Support\ReportExport;
use App\Modules\Reports\Support\ReportPeriod;
use App\Modules\Reports\Support\ReportRegistry;
use App\Modules\Stock\Support\StockQty;
use App\Support\Display;
use Illuminate\Support\Collection;
use Symfony\Component\HttpFoundation\Response;

/** M66.01, M66.02 The lists of a shop of books on paper, in Excel and as CSV. Added by hand (batch 39). */
final class BookReport
{
    public const GOODS = 'commerce.book_shop.goods';

    public const SOLD = 'commerce.book_shop.sold';

    public const SMALL = 'commerce.book_shop.small_sold';

    /** @param Collection<int, BookGood> $goods @param array<string, string> $filters */
    public static function goods(Business $b, User $user, Collection $goods, bool $costs, array $filters, string $format): Response
    {
        $rows = $goods->map(fn (BookGood $g) => [
            'name' => $g->item->name.($g->isOld() ? ' ('.__('book_goods.old').')' : ''), 'kind' => (string) __('book_goods.options.kind.'.$g->kind), 'author' => (string) $g->author, 'publisher' => (string) $g->publisher, 'class' => (string) $g->className(), 'subject' => (string) $g->subject,
            'year' => $g->year ? Display::digits((string) $g->year) : '', 'isbn' => Display::digits((string) $g->isbn), 'printed' => $g->printed_paisa ? Fmt::money($g->printed_paisa) : '', 'price' => $g->item->sell_price === null ? '' : Display::money($g->item->sell_price), 'left' => StockQty::text($g->item, $g->item->stockQty()), 'worth' => Fmt::money(self::worth($g)),
        ])->all();
        $keys = ['name', 'kind', 'author', 'publisher', 'class', 'subject', 'year', 'isbn', 'printed', 'price', 'left', ...($costs ? ['worth'] : [])];
        $said = array_filter([__('book_goods.fields.kind') => $filters['kind'] === '' ? null : __('book_goods.options.kind.'.$filters['kind']), __('book_goods.fields.class_key') => $filters['class'] === '' ? null : __('book_goods.class_words.'.$filters['class']), __('book_goods.fields.subject') => $filters['subject'], __('book_goods.fields.publisher') => $filters['publisher'],
            __('book_goods.editions') => $filters['state'] === '' ? null : __('book_goods.states.'.$filters['state']), __('ui.search') => $filters['q']]);
        $today = now('Asia/Dhaka')->toDateString();

        return self::respond($b, $user, self::GOODS, ReportPeriod::make('custom', $today, $today), $keys, $rows, $costs ? ['name' => __('book_goods.total'), 'worth' => Fmt::money((int) $goods->sum(self::worth(...)))] : null, $said, $format);
    }

    /** @param Collection<int, array<string, mixed>> $rows as BookSold::rows gives them */
    public static function sold(Business $b, User $user, ReportPeriod $p, Collection $rows, string $by, bool $costs, string $format): Response
    {
        $lines = BookSold::by($rows, $by);
        $keys = ['word', 'titles', 'sold', 'sum', 'left', ...($costs ? ['worth'] : [])];
        $sum = fn (string $key) => array_sum(array_column($lines, $key));

        return self::respond($b, $user, self::SOLD, $p, $keys, array_map(fn (array $l) => ['word' => $l['word'], 'titles' => Display::number($l['titles']), 'sold' => Display::quantity($l['qty']), 'sum' => Fmt::money($l['paisa']), 'left' => Display::quantity($l['left']), 'worth' => Fmt::money($l['worth'])], $lines),
            ['word' => __('book_goods.total'), 'titles' => Display::number($sum('titles')), 'sold' => Display::quantity($sum('qty')), 'sum' => Fmt::money((int) $sum('paisa')), 'left' => Display::quantity($sum('left')), 'worth' => Fmt::money((int) $sum('worth'))], [__('book_goods.sold.how') => __('book_goods.sold.by.'.$by)], $format);
    }

    /** @param Collection<int, array<string, mixed>> $rows */
    public static function small(Business $b, User $user, ReportPeriod $p, Collection $rows, string $format): Response
    {
        return self::respond($b, $user, self::SMALL, $p, ['name', 'kind', 'sold', 'sum', 'left'], $rows->filter(fn (array $r) => $r['qty'] != 0.0 || $r['paisa'] !== 0)->sortByDesc('qty')->map(fn (array $r) => ['name' => $r['good']->item->name, 'kind' => (string) __('book_goods.options.kind.'.$r['good']->kind), 'sold' => StockQty::text($r['good']->item, $r['qty']), 'sum' => Fmt::money($r['paisa']), 'left' => StockQty::text($r['good']->item, $r['left'])])->values()->all(),
            ['name' => __('book_goods.total'), 'sum' => Fmt::money((int) $rows->sum('paisa'))], [], $format);
    }

    /** What the stock of one cost, in paisa. */
    public static function worth(BookGood $g): int
    {
        return (int) ($g->item->stockCost?->value_paisa ?? 0);
    }

    /** @param list<string> $keys @param list<array<string, string>> $rows @param array<string, string>|null $totals @param array<string, string> $filters */
    private static function respond(Business $b, User $user, string $key, ReportPeriod $p, array $keys, array $rows, ?array $totals, array $filters, string $format): Response
    {
        $money = ['sum', 'worth', 'printed', 'price'];

        return ReportExport::respond($b, $user, ReportRegistry::find($key), $p, array_map(fn (string $k) => ['key' => $k, 'label' => __('book_goods.columns.'.$k), 'money' => in_array($k, $money, true), 'align' => in_array($k, $money, true) ? 'right' : 'left'], $keys), array_map(fn (array $r) => array_intersect_key($r, array_flip($keys)), $rows), $totals === null ? null : array_intersect_key($totals, array_flip($keys)), $format, true, $filters);
    }
}
