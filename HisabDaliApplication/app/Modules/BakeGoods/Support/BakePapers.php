<?php

namespace App\Modules\BakeGoods\Support;

use App\Models\Business;
use App\Models\User;
use App\Modules\PrintTemplates\Support\PrintLayout;
use App\Modules\Reports\Support\ReportExport;
use App\Modules\Reports\Support\ReportPeriod;
use App\Support\Audit\Audit;
use Symfony\Component\HttpFoundation\Response;

/** M67 The lists of a bakery on A4 and in Excel. Added by hand (batch 40). */
final class BakePapers
{
    /**
     * A table on A4 or as Excel.
     *
     * @param  list<array<string, string>>  $columns  as columns() makes them
     * @param  list<array<string, string>>  $rows
     * @param  array<string, string>|null  $totals
     */
    public static function table(Business $b, User $user, string $title, string $back, array $columns, array $rows, ?array $totals, ReportPeriod $period, bool $excel, string $file, bool $money, ?string $note = null): Response
    {
        Audit::record('commerce.bakery.batch.exported', $b, summary: (string) __('bake_batches.audit.exported', ['title' => $title, 'format' => $excel ? 'XLSX' : 'PDF'], 'bn'), meta: ['rows' => count($rows)], business: $b);

        if (! $excel) {
            return response()->view('bake_goods::print.table', ['layout' => self::layout($b), 'title' => $title, 'docNumber' => '', 'docDate' => $period->label(), 'back' => $back, 'columns' => $columns, 'rows' => $rows, 'totals' => $totals, 'note' => $note, 'wide' => count($columns) > 8]);
        }

        return ReportExport::excel(['business' => $b, 'user' => $user, 'title' => $title, 'period' => $period, 'filters' => [], 'money' => $money, 'columns' => $columns, 'rows' => $rows, 'totals' => $totals], $file.'_'.BakeSettings::today().'.xlsx');
    }

    /** @return array<string, mixed> */
    public static function layout(Business $b): array
    {
        return ['show_signature' => false, 'language' => app()->getLocale()] + PrintLayout::for($b, 'invoice', paper: 'a4');
    }

    /** @param list<string> $words @param list<string> $numbers @return list<array<string, string>> */
    public static function columns(string $lang, array $words, array $numbers): array
    {
        return [...array_map(fn (string $k) => ['key' => $k, 'label' => (string) __($lang.'.'.$k)], $words), ...array_map(fn (string $k) => ['key' => $k, 'label' => (string) __($lang.'.'.$k), 'align' => 'right'], $numbers)];
    }
}
