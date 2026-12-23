<?php

namespace App\Modules\PriceBoard\Support;

use App\Modules\MarketPrices\Support\PriceUnits;
use Illuminate\Support\Carbon;

/**
 * M29.02 The picture of a trend, worked out on the server (partials/chart):
 * a dot for every day a price was told, a line only between days that lie
 * close together (setting join_days), a light band from low to high. Days
 * nobody told a price stay empty. The scale does not begin at 0, and the
 * page says so. Added by hand (batch 25).
 */
final class Chart
{
    public const WIDTH = 360;

    public const HEIGHT = 200;

    private const LEFT = 56;

    private const RIGHT = 10;

    private const TOP = 12;

    private const BOTTOM = 24;

    /**
     * @param  list<array{day: string, low: int, high: int, middle: int}>  $days
     * @return array{points: list<array{x: float, y: float, title: string, dot: bool}>, lines: list<string>, bands: list<string>, grid: list<array{y: float, label: string}>, dates: list<array{x: float, label: string, anchor: string}>}|null
     */
    public static function of(array $days, string $from, string $to, string $unit, int $joinDays): ?array
    {
        if ($days === []) {
            return null;
        }

        $sum = fn (int $milli) => PriceUnits::toPaisa($milli, $unit) / 100;
        [$min, $max, $step] = self::scale(min(array_map(fn ($d) => $sum($d['low']), $days)), max(array_map(fn ($d) => $sum($d['high']), $days)));
        $span = max(1, self::between($from, $to));
        $x = fn (string $day) => round(self::LEFT + (self::WIDTH - self::LEFT - self::RIGHT) * self::between($from, $day) / $span, 1);
        $y = fn (float $taka) => round(self::TOP + (self::HEIGHT - self::TOP - self::BOTTOM) * (1 - ($taka - $min) / ($max - $min)), 1);

        $runs = [];
        $before = null;
        $points = [];

        foreach ($days as $d) {
            if ($before === null || self::between($before, $d['day']) > $joinDays) {
                $runs[] = [];
            }

            $runs[array_key_last($runs)][] = $d;
            $before = $d['day'];
            $points[] = ['x' => $x($d['day']), 'y' => $y($sum($d['middle'])), 'title' => Words::day($d['day'], true).': '.PriceUnits::range($d['low'], $d['high'], $unit), 'run' => array_key_last($runs)];
        }

        // Many days: only the line, and a dot where a day stands alone.
        $few = count($days) <= 60;
        $points = array_map(fn (array $p) => ['x' => $p['x'], 'y' => $p['y'], 'title' => $p['title'], 'dot' => $few || count($runs[$p['run']]) === 1], $points);

        $runs = array_filter($runs, fn (array $run) => count($run) > 1);
        $path = fn (array $run, string $key) => implode(' ', array_map(fn (array $d) => $x($d['day']).','.$y($sum($d[$key])), $run));
        $grid = [];

        for ($v = $min; $v <= $max + $step / 100; $v += $step) {
            $grid[] = ['y' => $y($v), 'label' => Words::taka((int) round($v * 100))];
        }

        $half = Carbon::parse($from)->addDays(intdiv($span, 2))->toDateString();

        return [
            'points' => $points,
            'lines' => array_values(array_map(fn (array $run) => $path($run, 'middle'), $runs)),
            'bands' => array_values(array_map(fn (array $run) => $path($run, 'high').' '.$path(array_reverse($run), 'low'), $runs)),
            'grid' => $grid,
            'dates' => [['x' => $x($from), 'label' => Words::day($from), 'anchor' => 'start'], ['x' => $x($half), 'label' => Words::day($half), 'anchor' => 'middle'], ['x' => $x($to), 'label' => Words::day($to), 'anchor' => 'end']],
        ];
    }

    /** Round steps around the prices, 3 to 6 lines. @return array{0: float, 1: float, 2: float} */
    private static function scale(float $low, float $high): array
    {
        if ($high <= $low) {
            $low *= 0.95;
            $high = max($high * 1.05, $low + 0.1);
        }

        $rough = ($high - $low) / 4;
        $power = 10 ** floor(log10($rough));
        $step = $power * match (true) {
            $rough / $power <= 1 => 1, $rough / $power <= 2 => 2, $rough / $power <= 5 => 5, default => 10
        };

        return [max(0, floor($low / $step) * $step), ceil($high / $step) * $step, $step];
    }

    private static function between(string $from, string $to): int
    {
        return (int) Carbon::parse($from)->diffInDays(Carbon::parse($to));
    }
}
