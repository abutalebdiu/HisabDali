<?php

namespace App\Modules\PriceBoard\Support;

use App\Models\Business;
use App\Models\User;
use App\Modules\MarketPrices\Models\PriceSubject;
use App\Modules\MarketPrices\Support\PriceUnits;
use App\Modules\Reports\Support\ReportExport;
use App\Modules\Reports\Support\ReportPeriod;
use App\Modules\Reports\Support\ReportRegistry;
use App\Support\Display;
use Symfony\Component\HttpFoundation\Response;

/** M29.02 The board and the trend of one thing on paper, in Excel and as CSV, through the one way of every report (ReportExport). Added by hand (batch 25). */
final class BoardReport
{
    public const BOARD = 'agri.market.prices';

    public const TREND = 'agri.market.trend';

    /** @param list<BoardRow> $rows */
    public static function board(Business $business, User $user, array $rows, Place $place, string $format): Response
    {
        $out = [];

        foreach ($rows as $r) {
            if ($r->now === null) {
                continue;
            }

            $move = fn (int $back) => Words::change($r->changes[$back] ?? null, $r->unit);
            $out[] = [
                'name' => $r->subject->label(), 'unit' => PriceUnits::label($r->unit), 'kind' => __('market_prices.kinds.'.$r->now->kind), 'area' => $place->areaName($r->now->area),
                'low' => Words::plain($r->now->low, $r->unit), 'high' => Words::plain($r->now->high, $r->unit), 'middle' => Words::plain($r->now->middle, $r->unit),
                'day' => Words::day($r->now->day, true), 'who' => self::who($r->now->checked), 'day_before' => $move(1)['text'] ?? '—', 'week' => $move(7)['text'] ?? '—', 'month' => $move(30)['text'] ?? '—',
            ];
        }

        $left = ['name', 'unit', 'kind', 'area', 'who', 'day_before', 'week', 'month'];

        return ReportExport::respond($business, $user, ReportRegistry::find(self::BOARD), ReportPeriod::make('today'), self::columns(['name', 'unit', 'kind', 'area', 'low', 'high', 'middle', 'day', 'who', 'day_before', 'week', 'month'], $left),
            $out, null, $format, true, [__('price_board.place') => $place->label(), __('price_board.note') => __('price_board.told_only')]);
    }

    public static function trend(Business $business, User $user, PriceSubject $subject, Trend $trend, string $unit, string $where, string $kind, string $format): Response
    {
        $rows = array_map(fn (array $d) => [
            'day' => Words::day($d['day'], true), 'low' => Words::plain($d['low'], $unit), 'high' => Words::plain($d['high'], $unit), 'middle' => Words::plain($d['middle'], $unit),
            'markets' => Display::number($d['markets']), 'who' => self::who($d['checked']),
        ], array_reverse($trend->days));

        return ReportExport::respond($business, $user, ReportRegistry::find(self::TREND), ReportPeriod::make('custom', $trend->from, $trend->to), self::columns(['day', 'low', 'high', 'middle', 'markets', 'who'], ['day', 'who']),
            $rows, null, $format, true, [__('price_board.cols.name') => $subject->label(), __('price_board.cols.unit') => PriceUnits::label($unit), __('price_board.place') => $where, __('price_board.cols.kind') => __('market_prices.kinds.'.$kind),
                __('price_board.note') => __('price_board.told_only')]);
    }

    public static function who(bool $checked): string
    {
        return (string) __($checked ? 'price_board.checked' : 'price_board.by_people');
    }

    private static function columns(array $keys, array $left): array
    {
        return array_map(fn (string $key) => ['key' => $key, 'label' => (string) __('price_board.cols.'.$key), 'align' => in_array($key, $left, true) ? 'left' : 'right'], $keys);
    }
}
