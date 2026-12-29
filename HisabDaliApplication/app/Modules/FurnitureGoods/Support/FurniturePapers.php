<?php

namespace App\Modules\FurnitureGoods\Support;

use App\Models\Business;
use App\Models\User;
use App\Modules\PrintTemplates\Support\PrintLayout;
use App\Modules\Reports\Support\ReportExport;
use App\Modules\Reports\Support\ReportPeriod;
use App\Support\Audit\Audit;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Symfony\Component\HttpFoundation\Response;

/** M71 The lists of a furniture workshop on A4 and in Excel. Added by hand (batch 42) after FactoryPapers. */
final class FurniturePapers
{
    /**
     * @param  list<array<string, string>>  $columns
     * @param  list<array<string, string>>  $rows
     * @param  array<string, string>|null  $totals
     */
    public static function table(Business $b, User $user, string $title, string $back, array $columns, array $rows, ?array $totals, ?ReportPeriod $period, bool $excel, string $file, bool $money, ?string $note = null): Response
    {
        Audit::record('commerce.furniture.make.exported', $b, summary: (string) __('furniture_goods.audit.exported', ['title' => $title, 'format' => $excel ? 'XLSX' : 'PDF'], 'bn'), meta: ['rows' => count($rows)], business: $b);

        if (! $excel) {
            $day = $period?->label() ?? Display::date(CarbonImmutable::parse(FurnitureSettings::today()));

            return response()->view('factory_goods::print.table', ['layout' => self::layout($b), 'title' => $title, 'docNumber' => '', 'docDate' => $day, 'back' => $back, 'columns' => $columns, 'rows' => $rows, 'totals' => $totals, 'note' => $note, 'wide' => count($columns) > 8]);
        }

        return ReportExport::excel(['business' => $b, 'user' => $user, 'title' => $title, 'period' => $period, 'filters' => [], 'money' => $money, 'columns' => $columns, 'rows' => $rows, 'totals' => $totals], $file.'_'.FurnitureSettings::today().'.xlsx');
    }

    /** @return array<string, mixed> */
    public static function layout(Business $b): array
    {
        return ['show_signature' => false, 'language' => app()->getLocale()] + PrintLayout::for($b, 'invoice', paper: 'a4');
    }
}
