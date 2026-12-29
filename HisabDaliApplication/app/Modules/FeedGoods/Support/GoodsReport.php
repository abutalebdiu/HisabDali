<?php

namespace App\Modules\FeedGoods\Support;

use App\Models\Business;
use App\Models\User;
use App\Modules\CoreReports\Support\Fmt;
use App\Modules\FeedGoods\Models\FeedGood;
use App\Modules\Lots\Support\LotView;
use App\Modules\Reports\Support\ReportExport;
use App\Modules\Reports\Support\ReportPeriod;
use App\Modules\Reports\Support\ReportRegistry;
use App\Modules\Stock\Support\StockQty;
use Illuminate\Support\Collection;
use Symfony\Component\HttpFoundation\Response;

/** M60.01 Goods and their lots on paper, in Excel and as CSV. Added by hand (batch 36). */
final class GoodsReport
{
    public const GOODS = 'commerce.feed_shop.goods';

    public const LOTS = 'commerce.feed_shop.lots';

    /** @param Collection<int, FeedGood> $goods @param array<string, array{next: ?string, over: float}> $days @param array<string, string> $filters */
    public static function goods(Business $b, User $user, Collection $goods, array $days, array $filters, string $format): Response
    {
        return self::respond($b, $user, self::GOODS, ['name', 'kind', 'company', 'stock', 'expiry', 'price', 'after_days'], $goods->map(fn (FeedGood $g) => [
            'name' => $g->item->name, 'kind' => __('feed_goods.options.kind.'.$g->kind).($g->keep_cool ? ' · '.__('feed_goods.cool') : ''), 'company' => $g->companyLabel(), 'stock' => StockQty::text($g->item, $g->item->stockQty(), $b),
            'expiry' => Fmt::date($days[(string) $g->item_id]['next'] ?? null).(($days[(string) $g->item_id]['over'] ?? 0) > 0 ? ' · '.__('feed_goods.has_over') : ''),
            'price' => $g->item->sell_price === null ? '' : \App\Support\Display::money($g->item->sell_price).' / '.$g->item->unitSymbol(), 'after_days' => (string) $g->after_days,
        ])->all(), $filters, $format);
    }

    /** @param array{over: list<array<string, mixed>>, good: list<array<string, mixed>>} $lots @param array<string, string> $filters */
    public static function lots(Business $b, User $user, array $lots, array $filters, string $format): Response
    {
        $rows = [];

        foreach ($lots as $group => $list) {
            foreach ($list as ['lot' => $lot, 'good' => $good]) {
                $rows[] = ['state' => (string) __('feed_goods.lots.'.($group === 'over' ? 'over_short' : ($lot->expires_on === null ? 'no_day' : 'good'))), 'expiry' => Fmt::date($lot->expires_on?->toDateString()), 'name' => $good->item->name, 'lot' => $lot->lot_no, 'left' => StockQty::text($good->item, $lot->qty_balance, $b), 'company' => $lot->party?->name ?? $good->companyLabel(), 'source' => LotView::source($lot)];
            }
        }

        return self::respond($b, $user, self::LOTS, ['state', 'expiry', 'name', 'lot', 'left', 'company', 'source'], $rows, $filters, $format);
    }

    /** @param list<string> $keys @param list<array<string, string>> $rows @param array<string, string> $filters */
    private static function respond(Business $b, User $user, string $key, array $keys, array $rows, array $filters, string $format): Response
    {
        $today = Goods::today();

        return ReportExport::respond($b, $user, ReportRegistry::find($key), ReportPeriod::make('custom', $today, $today), array_map(fn (string $k) => ['key' => $k, 'label' => ClinicWords::say('feed_goods.columns.'.$k, [], $b), 'money' => false, 'align' => 'left'], $keys), $rows, null, $format, false, $filters);
    }
}
