<?php

namespace App\Modules\Serials\Support;

use App\Models\Business;
use App\Models\User;
use App\Modules\Reports\Support\ReportExport;
use App\Modules\Reports\Support\ReportPeriod;
use App\Modules\Reports\Support\ReportRegistry;
use App\Modules\Serials\Models\SerialUnit;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Symfony\Component\HttpFoundation\Response;

/** M63.01 The pieces by number, and the numbers beside the stock, on paper, in Excel and as CSV. No name of a customer and no cost. Added by hand (batch 38). */
final class SerialReport
{
    public const NUMBERS = 'commerce.phone_shop.serials';

    public const COUNT = 'commerce.phone_shop.serial_count';

    /** @param Collection<int, SerialUnit> $units @param array<string, string> $filters */
    public static function numbers(Business $b, User $user, Collection $units, array $filters, string $format): Response
    {
        $day = fn ($v) => $v?->voucher_date === null ? '' : Display::date($v->voucher_date);

        return self::respond($b, $user, self::NUMBERS, ['name', 'number', 'number2', 'state', 'bought', 'sold'], $units->map(fn (SerialUnit $u) => [
            'name' => (string) $u->item?->name, 'number' => $u->number, 'number2' => (string) $u->number2, 'state' => __('serials.states.'.$u->state), 'bought' => trim($u->purchase?->number.' '.$day($u->purchase)), 'sold' => trim($u->sale?->number.' '.$day($u->sale)),
        ])->values()->all(), $filters, $format);
    }

    /** @param array<string, array<string, mixed>> $rows StockCount::of() */
    public static function count(Business $b, User $user, array $rows, string $format): Response
    {
        return self::respond($b, $user, self::COUNT, ['name', 'stock', 'numbers', 'waits', 'missing', 'over'], array_values(array_map(fn (array $r) => ['name' => $r['name']] + array_map(fn (string $k) => Display::number($r[$k]), array_combine($k = ['stock', 'numbers', 'waits', 'missing', 'over'], $k)), $rows)), [], $format);
    }

    /** @param list<string> $keys @param list<array<string, string>> $rows @param array<string, string> $filters */
    private static function respond(Business $b, User $user, string $key, array $keys, array $rows, array $filters, string $format): Response
    {
        $today = CarbonImmutable::now('Asia/Dhaka')->toDateString();

        return ReportExport::respond($b, $user, ReportRegistry::find($key), ReportPeriod::make('custom', $today, $today), array_map(fn (string $k) => ['key' => $k, 'label' => __('serials.columns.'.$k), 'money' => false, 'align' => in_array($k, ['stock', 'numbers', 'waits', 'missing', 'over'], true) ? 'right' : 'left'], $keys), $rows, null, $format, true, $filters);
    }
}
