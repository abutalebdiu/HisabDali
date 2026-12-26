<?php

namespace App\Modules\ColdRents\Support;

use App\Models\Business;
use App\Models\User;
use App\Modules\ColdRooms\Models\ColdSeason;
use App\Modules\CoreReports\Support\Fmt;
use App\Modules\Reports\Support\ReportExport;
use App\Modules\Reports\Support\ReportPeriod;
use App\Modules\Reports\Support\ReportRegistry;
use Symfony\Component\HttpFoundation\Response;

/** M61.03 A season on paper, in Excel and as CSV: by farmer or by room. Added by hand (batch 37). */
final class StorageReport
{
    public const KEY = 'agri.rice_mill.storage';

    /** Columns that are money. */
    private const MONEY = ['open_paisa', 'billed', 'paid', 'owed', 'free'];

    public const FARMER = ['name', 'in', 'out', 'off', 'left', 'open_sacks', 'open_paisa', 'billed', 'paid', 'owed', 'free'];

    public const ROOM = ['room', 'in', 'out', 'off', 'left', 'billed', 'paid', 'owed'];

    /** @param list<array<string, mixed>> $rows of RentBook::farmers() or rooms() */
    public static function one(Business $b, User $user, ColdSeason $season, string $by, array $rows, string $format): Response
    {
        $keys = $by === 'room' ? self::ROOM : self::FARMER;
        $say = fn (string $k, mixed $v) => match (true) {
            is_string($v) => $v,
            in_array($k, self::MONEY, true) => Fmt::money((int) $v),
            default => Fmt::count((int) $v),
        };

        return ReportExport::respond($b, $user, ReportRegistry::find(self::KEY), ReportPeriod::make('custom', $season->starts_on->toDateString(), max($season->starts_on->toDateString(), min($season->ends_on->toDateString(), now('Asia/Dhaka')->toDateString()))),
            array_map(fn (string $k) => ['key' => $k, 'label' => __('cold_rents.columns.'.$k), 'money' => in_array($k, self::MONEY, true), 'align' => $k === $keys[0] ? 'left' : 'right'], $keys),
            array_map(fn (array $r) => collect($keys)->mapWithKeys(fn (string $k) => [$k => $say($k, $r[$k])])->all(), $rows),
            collect($keys)->mapWithKeys(fn (string $k, int $i) => [$k => $i === 0 ? __('cold_rents.total') : $say($k, (int) array_sum(array_column($rows, $k)))])->all(), $format, true, [__('cold_seasons.singular') => $season->name]);
    }

    /** @param list<array<string, mixed>> $rows @param list<string> $keys @return array<string, int> */
    public static function sums(array $rows, array $keys): array
    {
        return collect($keys)->slice(1)->mapWithKeys(fn (string $k) => [$k => (int) array_sum(array_column($rows, $k))])->all();
    }
}
