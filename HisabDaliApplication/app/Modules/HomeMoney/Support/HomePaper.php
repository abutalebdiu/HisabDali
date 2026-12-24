<?php

namespace App\Modules\HomeMoney\Support;

use App\Models\Business;
use App\Models\User;
use App\Modules\Reports\Support\ReportExport;
use App\Modules\Reports\Support\ReportPeriod;
use App\Support\Audit\Audit;
use App\Support\Display;
use Symfony\Component\HttpFoundation\Response;

/** M52 A list of a home on paper (A4, printed by the browser) or as an Excel file. The change log says that it left, never what is in it. Added by hand (batch 32). */
final class HomePaper
{
    public const FORMATS = ['pdf', 'xlsx'];

    /** @param array{columns: list<array<string, mixed>>, rows: list<array<string, string>>} $table @param ?array<string, string> $totals @param array<string, string> $filters */
    public static function respond(Business $business, User $user, string $title, string $from, string $to, array $table, ?array $totals, array $filters, string $format, string $file): Response
    {
        abort_unless(in_array($format, self::FORMATS, true), 404);

        if (count($table['rows']) > (int) HomeMoneySettings::get('export_max')) {
            return back()->with('error', __('home_money.errors.too_many', ['max' => Display::number((int) HomeMoneySettings::get('export_max'))]));
        }

        $today = now('Asia/Dhaka')->toDateString();
        $doc = ['business' => $business, 'user' => $user, 'title' => $title, 'period' => ReportPeriod::make('custom', $from, min($to, max($today, $from))), 'totals' => $totals, 'filters' => $filters, 'money' => true] + $table;
        Audit::record('home.personal.money.exported', $business, summary: __('home_money.audit.exported', ['title' => $title, 'format' => strtoupper($format)], 'bn'), meta: ['rows' => count($table['rows']), 'format' => $format, 'from' => $from, 'to' => $to], business: $business);

        return $format === 'xlsx' ? ReportExport::excel($doc, $file.'.xlsx') : response()->view('reports::print', $doc);
    }
}
