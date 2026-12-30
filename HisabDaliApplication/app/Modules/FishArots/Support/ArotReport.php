<?php

namespace App\Modules\FishArots\Support;

use App\Models\Business;
use App\Models\User;
use App\Modules\CoreReports\Support\Fmt;
use App\Modules\FeedDealers\Support\Dealers;
use App\Modules\FishArots\Models\FishArot;
use App\Modules\Reports\Support\ReportExport;
use App\Modules\Reports\Support\ReportPeriod;
use App\Modules\Reports\Support\ReportRegistry;
use App\Modules\Reports\Support\ReportSettings;
use Carbon\CarbonImmutable;
use Symfony\Component\HttpFoundation\Response;

/** M85.04 The account with an arotdar on paper, in Excel and as CSV, to lay beside his khata. Added by hand (batch 47). */
final class ArotReport
{
    public const KEY = 'agri.fishery.arot';

    /** @param list<array<string, mixed>> $rows of Arots::statement(), in the days asked @param int $before what stood open before the first of them */
    public static function one(Business $business, User $user, FishArot $arot, array $rows, int $before, ?string $from, ?string $to, string $format): Response
    {
        $c = fn (string $key, bool $money = false) => ['key' => $key, 'label' => __('fish_arots.columns.'.$key), 'money' => $money, 'align' => $money ? 'right' : 'left'];
        $keys = [...['sum', 'off', 'paid', 'owes_us'], ...(Dealers::seesLoans() ? ['dadon'] : []), 'left'];
        $today = Dealers::today();
        $least = CarbonImmutable::parse($today)->subYears((int) ReportSettings::get('report.max_years'))->toDateString();
        $first = max($from ?? ($rows[0]['day'] ?? $today), $least);
        $money = fn (array $r) => array_map(fn (string $k) => $r[$k] === 0 && $k !== 'left' ? '' : Fmt::money($r[$k]), array_combine($keys, $keys));
        $lines = array_map(fn (array $r) => ['day' => Fmt::date($r['day']), 'what' => $r['what'], 'said' => $r['said'], 'number' => (string) $r['number']] + $money($r), $rows);

        if ($before !== 0) {
            array_unshift($lines, ['day' => Fmt::date($first), 'what' => __('fish_arots.before'), 'said' => '', 'number' => '', 'left' => Fmt::money($before)] + array_fill_keys($keys, ''));
        }

        return ReportExport::respond($business, $user, ReportRegistry::find(self::KEY), ReportPeriod::make('custom', min($first, $to ?? $today), $to ?? $today), [$c('day'), $c('what'), $c('said'), $c('number'), ...array_map(fn (string $k) => $c($k, true), $keys)],
            $lines, ['day' => __('fish_arots.left_then'), 'left' => Fmt::money($rows === [] ? $before : end($rows)['left'])], $format, true, array_filter([__('fish_arots.singular') => $arot->party->name, __('fish_arots.fields.arot_name') => $arot->place()]));
    }
}
