<?php

namespace App\Modules\FeedDealers\Support;

use App\Models\Business;
use App\Models\User;
use App\Modules\CoreReports\Support\Fmt;
use App\Modules\FeedDealers\Models\FeedDealer;
use App\Modules\Reports\Support\ReportExport;
use App\Modules\Reports\Support\ReportPeriod;
use App\Modules\Reports\Support\ReportRegistry;
use App\Modules\Reports\Support\ReportSettings;
use Carbon\CarbonImmutable;
use Symfony\Component\HttpFoundation\Response;

/** M57.06 The account with a dealer on paper, in Excel and as CSV. Added by hand (batch 35). */
final class DealerReport
{
    public const KEY = 'agri.livestock.dealer';

    /** @param list<array<string, mixed>> $rows of Dealers::statement() @param array{goods: int, dadon: ?int, owes_us: int, left: int} $sums */
    public static function one(Business $business, User $user, FeedDealer $dealer, array $rows, array $sums, ?string $flock, string $format): Response
    {
        $c = fn (string $key, bool $money = false) => ['key' => $key, 'label' => __('feed_dealers.columns.'.$key), 'money' => $money, 'align' => $money ? 'right' : 'left'];
        $keys = $sums['dadon'] === null ? ['goods', 'owes_us', 'left'] : ['goods', 'dadon', 'owes_us', 'left'];
        // Of one flock only: what is left belongs to the whole account.
        $keys = $flock === null ? $keys : array_values(array_diff($keys, ['left']));
        $money = fn (array $r) => array_map(fn (string $k) => $r[$k] === 0 && $k !== 'left' ? '' : Fmt::money($r[$k]), array_combine($keys, $keys));
        $to = Dealers::today();
        $least = CarbonImmutable::parse($to)->subYears((int) ReportSettings::get('report.max_years'))->toDateString();

        return ReportExport::respond($business, $user, ReportRegistry::find(self::KEY), ReportPeriod::make('custom', max($rows[0]['day'] ?? $to, $least), $to), [$c('day'), $c('what'), $c('said'), $c('flock'), $c('number'), $c('sum', true), ...array_map(fn (string $k) => $c($k, true), $keys)],
            array_map(fn (array $r) => ['day' => Fmt::date($r['day']), 'what' => $r['what'], 'said' => $r['said'], 'flock' => implode(', ', $r['flocks']), 'number' => (string) $r['number'], 'sum' => Fmt::money($r['sum'])] + $money($r), $rows),
            $flock === null ? ['day' => __('feed_dealers.now')] + array_map(Fmt::money(...), array_intersect_key($sums, array_flip($keys))) : null, $format, true, array_filter([__('feed_dealers.singular') => $dealer->party->name, __('feed_dealers.columns.flock') => $flock]));
    }
}
