<?php

namespace App\Modules\DriverLedger\Support;

use App\Models\Business;
use App\Models\User;
use App\Modules\CoreReports\Support\Fmt;
use App\Modules\DailyDeposits\Support\DailySettings;
use App\Modules\Drivers\Models\Driver;
use App\Modules\Reports\Support\ReportExport;
use App\Modules\Reports\Support\ReportPeriod;
use App\Modules\Reports\Support\ReportRegistry;
use App\Support\BanglaInput;
use Carbon\CarbonImmutable;
use Symfony\Component\HttpFoundation\Response;

/** M38.06 The two tables on paper, in Excel and as CSV, through the one way of every report (ReportExport: rights, limits, change log), and the span of a statement. Added by hand (batch 24). */
final class LedgerReports
{
    public const DUES = 'transport.collection.dues';

    public const BOOK = 'transport.collection.driver_book';

    /** @param list<array<string, mixed>> $rows of DriverDues */
    public static function dues(Business $business, User $user, array $rows, string $show, string $words, string $format): Response
    {
        $c = fn (string $key, bool $money = false, bool $left = false) => ['key' => $key, 'label' => __('driver_ledger.cols.'.$key), 'money' => $money, 'align' => $left ? 'left' : 'right'];
        $ages = DriverLedgerWords::ages();
        $columns = [$c('name', left: true), $c('vehicle', left: true), $c('due', true), ...array_map(fn (int $i) => ['key' => 'age'.$i, 'label' => $ages[$i], 'money' => true, 'align' => 'right'], array_keys($ages)), $c('last_day', left: true), $c('last', true), $c('full')];
        $sums = DriverDues::sums($rows);

        return ReportExport::respond($business, $user, ReportRegistry::find(self::DUES), ReportPeriod::make('today'), $columns, array_map(fn (array $r) => [
            'name' => $r['name'].($r['left'] ? ' ('.__('driver_ledger.left_job').')' : ''), 'vehicle' => $r['vehicle'], 'due' => self::money($r['due']), 'last_day' => Fmt::date($r['last_day']), 'last' => $r['last_day'] === null ? '' : self::money($r['last']), 'full' => DriverLedgerWords::share($r),
        ] + self::ages($r['ages']), $rows), $rows === [] ? null : ['name' => __('driver_ledger.total'), 'due' => self::money($sums['due'])] + self::ages($sums['ages']), $format, true,
            array_filter([__('driver_ledger.show') => __('driver_ledger.filters.'.$show), __('driver_ledger.search') => $words]));
    }

    /** @param array<string, mixed> $book of DriverBook::statement */
    public static function book(Business $business, User $user, Driver $driver, array $book, string $format): Response
    {
        $c = fn (string $key, bool $money = false) => ['key' => $key, 'label' => __('driver_ledger.cols.'.$key), 'money' => $money, 'align' => $money ? 'right' : 'left'];
        $rows = [['day' => Fmt::date($book['from']), 'what' => __('driver_ledger.opening'), 'running' => self::money($book['opening'])]];

        foreach ($book['rows'] as $r) {
            $rows[] = ['day' => Fmt::date($r['day']), 'what' => DriverBook::word($r).($r['income'] > 0 ? ' '.Fmt::money($r['income']) : ''), 'more' => DriverBook::more($r, Fmt::date(...)), 'number' => (string) $r['number'], 'up' => $r['up'] ? self::money($r['up']) : '', 'down' => $r['down'] ? self::money($r['down']) : '', 'running' => self::money($r['running'])];
        }

        return ReportExport::respond($business, $user, ReportRegistry::find(self::BOOK), ReportPeriod::make('custom', $book['from'], $book['to']), [$c('day'), $c('what'), $c('more'), $c('number'), $c('up', true), $c('down', true), $c('running', true)], $rows,
            ['what' => __('driver_ledger.closing'), 'up' => self::money(array_sum(array_column($book['rows'], 'up'))), 'down' => self::money(array_sum(array_column($book['rows'], 'down'))), 'running' => self::money($book['closing'])], $format, true, [__('driver_ledger.cols.name') => $driver->displayName()]);
    }

    /** From and to of the address: real days in order, not after today, not longer than some years; else this month and the two before. @return array{0: string, 1: string} */
    public static function span(mixed $from, mixed $to): array
    {
        $today = DailySettings::today();
        $day = function (mixed $given): ?string {
            $d = is_string($given) ? trim((string) BanglaInput::digits($given)) : '';

            return preg_match('/^(19|20)\d{2}-\d{2}-\d{2}$/', $d) === 1 && checkdate((int) substr($d, 5, 2), (int) substr($d, 8, 2), (int) substr($d, 0, 4)) ? $d : null;
        };
        $to = min($day($to) ?? $today, $today);
        $from = $day($from) ?? CarbonImmutable::parse($to)->startOfMonth()->subMonthsNoOverflow(2)->toDateString();
        [$from, $to] = $from <= $to ? [$from, $to] : [$to, min($from, $today)];

        return [max($from, CarbonImmutable::parse($to)->subYears((int) LedgerSettings::get('max_years'))->toDateString()), $to];
    }

    /** @param list<int> $ages @return array<string, string> */
    private static function ages(array $ages): array
    {
        return collect($ages)->mapWithKeys(fn (int $paisa, int $i) => ['age'.$i => $paisa === 0 ? '' : self::money($paisa)])->all();
    }

    /** With a plain minus sign, so that Excel reads a number. */
    private static function money(int $paisa): string
    {
        return str_replace('−', '-', Fmt::money($paisa));
    }
}
