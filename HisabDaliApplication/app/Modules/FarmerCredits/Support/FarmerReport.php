<?php

namespace App\Modules\FarmerCredits\Support;

use App\Models\Business;
use App\Models\User;
use App\Modules\CoreReports\Support\Fmt;
use App\Modules\FarmerCredits\Models\FarmerFarm;
use App\Modules\Reports\Support\ReportExport;
use App\Modules\Reports\Support\ReportPeriod;
use App\Modules\Reports\Support\ReportRegistry;
use App\Modules\Reports\Support\ReportSettings;
use Carbon\CarbonImmutable;
use Symfony\Component\HttpFoundation\Response;

/** M60.02 The list of collection days and the account with one farmer, on paper and in Excel. Added by hand (batch 36). */
final class FarmerReport
{
    public const DAYS = 'commerce.feed_shop.credit';

    public const ONE = 'commerce.feed_shop.farmer';

    /** @param array<string, mixed> $days of FarmerBook::days() */
    public static function days(Business $b, User $user, array $days, string $format): Response
    {
        $rows = [];

        foreach ($days['rows'] as $when => $group) {
            foreach ($group as $r) {
                $rows[] = ['when' => __('farmer_credits.whens.'.$when), 'farmer' => $r['farm']->party->name, 'batch' => $r['batch']?->name ?? __('farmer_credits.other'), 'day' => $r['day'] === null ? '' : Fmt::date($r['day']), 'moved' => Fmt::count($r['moved']), 'left' => Fmt::money($r['left'])];
            }
        }

        return ReportExport::respond($b, $user, ReportRegistry::find(self::DAYS), ReportPeriod::make('custom', Farmers::today(), Farmers::today()), array_map(fn (string $k) => self::column($k, $k === 'left'), ['when', 'farmer', 'batch', 'day', 'moved', 'left']), $rows, ['when' => __('farmer_credits.all_open'), 'left' => Fmt::money($days['total'])], $format, true);
    }

    /** @param list<array<string, mixed>> $rows of FarmerBook::statement() @param array<string, mixed> $of */
    public static function one(Business $b, User $user, FarmerFarm $farm, array $rows, array $of, ?string $batch, string $format): Response
    {
        $to = Farmers::today();
        $least = CarbonImmutable::parse($to)->subYears((int) ReportSettings::get('report.max_years'))->toDateString();
        $keys = ['date', 'what', 'said', 'batch', 'number', 'sum', 'change', ...($batch === null ? ['after'] : [])];

        return ReportExport::respond($b, $user, ReportRegistry::find(self::ONE), ReportPeriod::make('custom', max($rows[0]['day'] ?? $to, $least), $to), array_map(fn (string $k) => self::column($k, in_array($k, ['sum', 'change', 'after'], true)), $keys),
            array_map(fn (array $r) => ['date' => Fmt::date($r['day']), 'what' => $r['what'], 'said' => $r['said'], 'batch' => (string) $r['batch'], 'number' => (string) $r['number'], 'sum' => Fmt::money($r['sum']), 'change' => Fmt::money($r['change']), 'after' => Fmt::money($r['left'])], $rows),
            $batch === null ? ['date' => __('farmer_credits.owed'), 'after' => Fmt::money($of['owed'])] : null, $format, true, array_filter([__('farmer_credits.singular') => $farm->party->name, __('farmer_credits.columns.batch') => $batch]));
    }

    /** @return array<string, mixed> */
    private static function column(string $key, bool $money): array
    {
        return ['key' => $key, 'label' => __('farmer_credits.columns.'.$key), 'money' => $money, 'align' => $money ? 'right' : 'left'];
    }
}
