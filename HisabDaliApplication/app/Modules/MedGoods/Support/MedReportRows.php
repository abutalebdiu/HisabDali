<?php

namespace App\Modules\MedGoods\Support;

use App\Models\Business;
use App\Models\User;
use App\Modules\FeedGoods\Support\Goods;
use App\Modules\Ledger\Support\Money;
use App\Modules\MedGoods\Models\MedDetail;
use App\Modules\CoreReports\Support\Fmt;
use App\Modules\Reports\Support\ReportExport;
use App\Modules\Reports\Support\ReportPeriod;
use App\Modules\Reports\Support\ReportRegistry;
use Illuminate\Support\Collection;
use Symfony\Component\HttpFoundation\Response;

/** M83.01 The list of medicines on paper and in Excel (commerce.pharmacy.goods); no cost on it. Added by hand (batch 46). */
final class MedReportRows
{
    public const KEY = 'commerce.pharmacy.goods';

    private const COLUMNS = ['name', 'generic', 'form', 'company', 'pack', 'shelf', 'stock', 'expiry', 'piece', 'strip', 'box'];

    /** @param Collection<int, MedDetail> $meds @param array<string, array{next: ?string, over: float}> $days @param array<string, string> $filters */
    public static function respond(Business $b, User $user, Collection $meds, array $days, array $filters, string $format): Response
    {
        $today = Goods::today();
        $price = fn (MedDetail $m, string $unit) => ($p = UnitPrices::of($m, $unit)) === null ? '' : Money::show($p);

        return ReportExport::respond($b, $user, ReportRegistry::find(self::KEY), ReportPeriod::make('custom', $today, $today), array_map(fn (string $k) => ['key' => $k, 'label' => __('med_goods.columns.'.$k), 'money' => false, 'align' => 'left'], self::COLUMNS), $meds->map(fn (MedDetail $m) => [
            'name' => $m->item->name, 'generic' => (string) $m->generic, 'form' => $m->formLabel(), 'company' => $m->companyLabel(), 'pack' => Medicines::packWords($m), 'shelf' => (string) $m->shelf, 'stock' => Medicines::say($m, $m->item->stockQty()),
            'expiry' => Fmt::date($days[(string) $m->item_id]['next'] ?? null), 'piece' => $price($m, 'piece'), 'strip' => $price($m, 'strip'), 'box' => $price($m, 'box'),
        ])->all(), null, $format, false, $filters);
    }
}
