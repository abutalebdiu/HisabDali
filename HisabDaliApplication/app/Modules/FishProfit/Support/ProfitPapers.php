<?php

namespace App\Modules\FishProfit\Support;

use App\Models\Business;
use App\Models\User;
use App\Modules\CoreReports\Support\Fmt;
use App\Modules\Hatchery\Support\HatchWords;
use App\Modules\Ledger\Support\Money;
use App\Modules\Reports\Support\ReportExport;
use App\Modules\Reports\Support\ReportPeriod;
use App\Modules\Reports\Support\ReportRegistry;
use App\Modules\Reports\Support\ReportSettings;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Symfony\Component\HttpFoundation\Response;

/** M85.06 The numbers of cycles in words, the same on the page, on paper and in Excel. Added by hand (batch 48). */
final class ProfitPapers
{
    public const KEY = 'agri.livestock.fish_profit';

    /** Columns of cycles side by side; what is money of them. */
    public const COLUMNS = ['days', 'stocked', 'caught', 'water', 'fcr', 'cost', 'income', 'profit', 'per_kg', 'price', 'left_kg', 'left_decimal'];

    public const MONEY = ['cost', 'income', 'profit', 'per_kg', 'price', 'left_kg', 'left_decimal'];

    /** @param array<string, mixed> $c one of FarmProfit::$cycles @return array<string, ?string> */
    public static function cells(array $c): array
    {
        $kg = fn (?float $v) => $v === null || $v <= 0 ? null : self::kg($v);
        $taka = fn (?int $paisa) => $paisa === null ? null : Money::signed($paisa);
        $about = fn (?string $v) => $v === null || ! $c['running'] ? $v : (string) __('fish_profit.about', ['v' => $v]);

        return [
            'days' => (string) __('fish_profit.said.'.($c['running'] ? 'running' : 'ended'), ['n' => Display::number($c['days'])]),
            'stocked' => trim((string) __('fish_profit.said.pieces', ['n' => Display::quantity($c['heads']->in)]).($c['kg']['stocked'] > 0 ? ', '.self::kg($c['kg']['stocked']) : '')),
            'caught' => $kg($c['kg']['caught']), 'water' => $c['running'] ? $about($kg($c['kg']['water'])) : null,
            'fcr' => $c['fcr'] === null ? null : ($c['guessed'] ? (string) __('fish_profit.about', ['v' => Display::quantity($c['fcr'])]) : Display::quantity($c['fcr'])),
            'cost' => $taka($c['cost']), 'income' => $taka($c['income']), 'profit' => $taka($c['profit']), 'per_kg' => $about($taka($c['per_kg'])), 'price' => $taka($c['price']), 'left_kg' => $taka($c['left_kg']), 'left_decimal' => $taka($c['left_decimal']),
        ];
    }

    public static function kg(float $kg): string
    {
        return (string) __('fish_profit.said.kg', ['n' => Display::quantity(round($kg, 2))]);
    }

    public static function day(string $day): string
    {
        return Display::date(CarbonImmutable::parse($day));
    }

    /** Cycles as rows. @param array<string, array<string, mixed>> $cycles */
    public static function all(Business $business, User $user, array $cycles, string $format): Response
    {
        $rows = array_map(fn (array $c) => ['name' => $c['name'].' ('.self::day($c['from']).')'] + self::cells($c), array_values($cycles));
        $keys = array_values(array_filter(self::COLUMNS, fn (string $k) => collect($rows)->contains(fn (array $r) => $r[$k] !== null)));

        return self::respond($business, $user, (string) (collect($cycles)->min('from') ?? FishProfitSettings::today()), [self::column('name', 'cycle', false, 'left'), ...array_map(fn (string $k) => self::column($k, 'cells.'.$k, in_array($k, self::MONEY, true)), $keys)],
            array_map(fn (array $r) => array_map(fn (?string $v) => $v ?? '', $r), $rows), $format);
    }

    /** One cycle, line under line. @param array<string, mixed> $c */
    public static function one(Business $business, User $user, array $c, string $format): Response
    {
        $rows = [];
        $add = function (string $what, ?string $value) use (&$rows) {
            $value === null || $rows[] = ['what' => $what, 'value' => $value];
        };
        $cells = self::cells($c);

        foreach (['days', 'stocked'] as $k) {
            $add((string) __('fish_profit.cells.'.$k), $cells[$k]);
        }
        foreach (self::costs($c) as $line) {
            $add($line['name'], Fmt::money($line['paisa']));
        }
        foreach (['cost', 'income', 'profit', 'caught', 'water', 'fcr', 'per_kg', 'price', 'left_kg', 'left_decimal'] as $k) {
            $add((string) __('fish_profit.cells.'.$k), $cells[$k]);
        }
        foreach ($c['kinds'] as $k) {
            $add($k['name'], self::kg($k['kg']).($k['share'] === null ? '' : ' ('.Display::quantity($k['share']).'%)').($k['paisa'] > 0 ? ', '.Money::show($k['paisa']) : ''));
        }

        return self::respond($business, $user, $c['from'], [self::column('what', 'what', false, 'left'), self::column('value', 'value', true)], $rows, $format, [(string) __('fish_profit.cycle') => $c['name']]);
    }

    /** Every line that counts in the cost of a cycle; together they are its cost. @param array<string, mixed> $c @return list<array{name: string, paisa: int}> */
    public static function costs(array $c): array
    {
        $lines = [];

        foreach ($c['parts'] as $part => $paisa) {
            $paisa === 0 || $lines[] = ['name' => (string) __('fish_profit.parts.'.$part), 'paisa' => $paisa];
        }
        foreach ($c['extras'] as $line => $extra) {
            ! ($extra['on'] ?? false) || $extra['paisa'] === 0 || $lines[] = ['name' => (string) __('fish_profit.extras.'.$line), 'paisa' => $extra['paisa']];
        }
        foreach ($c['moves']['in'] as $m) {
            $lines[] = ['name' => (string) __('fish_profit.move.in', ['from' => $m['name']]), 'paisa' => $m['paisa']];
        }
        foreach ($c['moves']['out'] as $m) {
            $lines[] = ['name' => (string) __('fish_profit.move.out', ['to' => $m['name']]), 'paisa' => -$m['paisa']];
        }

        return $lines;
    }

    /** Rounds of the hatchery. @param list<array<string, mixed>> $rounds HatchProfit::of() */
    public static function rounds(Business $business, User $user, array $rounds, string $format): Response
    {
        $rows = array_map(fn (array $r) => ['name' => self::round($r), 'cost' => Fmt::money($r['cost']), 'income' => Fmt::money($r['income']), 'left' => Fmt::money($r['left']), 'spawn_left' => $r['spawn_left'] > 0 ? HatchWords::qty($r['spawn_left'], 'gram') : '', 'fry_left' => $r['fry_left'] > 0 ? HatchWords::qty($r['fry_left'], 'piece') : '', 'worth' => $r['worth'] > 0 ? Fmt::money($r['worth']) : ''], $rounds);

        return self::respond($business, $user, (string) (collect($rounds)->min(fn (array $r) => $r['run']->day->toDateString()) ?? FishProfitSettings::today()), [self::column('name', 'round', false, 'left'), ...array_map(fn (string $k) => self::column($k, 'rounds.'.$k, ! str_ends_with($k, '_left')), ['cost', 'income', 'left', 'spawn_left', 'fry_left', 'worth'])],
            $rows, $format, [], ['name' => (string) __('fish_profit.total')] + array_map(fn (string $k) => Fmt::money(array_sum(array_column($rounds, $k))), ['cost' => 'cost', 'income' => 'income', 'left' => 'left']));
    }

    /** "HR-1 · রুই, 12 Nov 2026". @param array<string, mixed> $r */
    public static function round(array $r): string
    {
        return Display::digits((string) $r['run']->operation?->code).' · '.$r['run']->species.', '.Display::date($r['run']->day);
    }

    // ------------------------------------------------------------------ steps

    /** @return array{key: string, label: string, money: bool, align: string} */
    private static function column(string $key, string $label, bool $money, string $align = 'right'): array
    {
        return ['key' => $key, 'label' => (string) __('fish_profit.'.$label), 'money' => $money, 'align' => $align];
    }

    /** @param list<array<string, mixed>> $columns @param list<array<string, string>> $rows @param array<string, string> $filters @param array<string, string>|null $sum */
    private static function respond(Business $business, User $user, string $from, array $columns, array $rows, string $format, array $filters = [], ?array $sum = null): Response
    {
        $to = FishProfitSettings::today();
        $least = CarbonImmutable::parse($to)->subYears((int) ReportSettings::get('report.max_years'))->toDateString();

        return ReportExport::respond($business, $user, ReportRegistry::find(self::KEY), ReportPeriod::make('custom', min($to, max($least, $from)), $to), $columns, $rows, $sum, $format, true, $filters);
    }
}
