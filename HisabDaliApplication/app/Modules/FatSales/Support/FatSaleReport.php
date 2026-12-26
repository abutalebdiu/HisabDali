<?php

namespace App\Modules\FatSales\Support;

use App\Models\Business;
use App\Models\User;
use App\Modules\CoreReports\Support\Fmt;
use App\Modules\FatSales\Models\FatSale;
use App\Modules\Reports\Support\ReportExport;
use App\Modules\Reports\Support\ReportPeriod;
use App\Modules\Reports\Support\ReportRegistry;
use App\Support\Display;
use Illuminate\Support\Collection;
use Symfony\Component\HttpFoundation\Response;

/** M59.04 The list of sales on paper, in Excel and as CSV. Added by hand (batch 36). */
final class FatSaleReport
{
    public const KEY = 'agri.livestock.fat_sales';

    /** @param Collection<int, FatSale> $sales @param array<string, int> $used */
    public static function make(Business $b, User $user, Collection $sales, array $used, ReportPeriod $period, string $format): Response
    {
        $money = ['price', 'advance', 'paid', 'due', 'costs'];
        $columns = array_map(fn (string $k) => ['key' => $k, 'label' => __('fat_sales.columns.'.$k), 'money' => in_array($k, $money, true), 'align' => in_array($k, [...$money, 'kg'], true) ? 'right' : 'left'], ['day', 'animal', 'place', 'buyer', 'kg', ...$money]);
        $rows = $sales->map(function (FatSale $s) use ($used) {
            $t = $s->trade;
            $advance = $used[(string) $t->getKey()] ?? 0;

            return ['day' => Fmt::date($t->done_on->toDateString()), 'animal' => $t->unitRow->asset->name, 'place' => FatSaleWords::place($s), 'buyer' => (string) $t->party?->name, 'kg' => $t->lines->first()?->qty ? Display::quantity($t->lines->first()->qty) : '', 'price' => Fmt::money($t->total_paisa), 'advance' => Fmt::money($advance),
                'paid' => Fmt::money((int) $t->voucher?->paid_paisa), 'due' => Fmt::money($t->total_paisa - (int) $t->voucher?->paid_paisa - $advance), 'costs' => Fmt::money($t->toll_paisa + $t->broker_paisa + $t->transport_paisa)];
        })->all();
        $sums = FatSaleWords::sums($sales);

        return ReportExport::respond($b, $user, ReportRegistry::find(self::KEY), $period, $columns, $rows, ['day' => __('fat_sales.columns.sum')] + array_map(Fmt::money(...), array_intersect_key($sums, array_flip($money))), $format, true);
    }
}
