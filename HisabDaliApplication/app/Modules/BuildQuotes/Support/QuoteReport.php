<?php

namespace App\Modules\BuildQuotes\Support;

use App\Models\Business;
use App\Models\User;
use App\Modules\BuildQuotes\Models\BuildQuote;
use App\Modules\CoreReports\Support\Fmt;
use App\Modules\Reports\Support\ReportExport;
use App\Modules\Reports\Support\ReportPeriod;
use App\Modules\Reports\Support\ReportRegistry;
use Symfony\Component\HttpFoundation\Response;

/** M64.05 Quotations for big orders of some days, on paper and in Excel. Added by hand (batch 39). */
final class QuoteReport
{
    public const KEY = 'commerce.hardware.build_quotes';

    /** @param array<string, mixed> $f of QuoteBook::period() */
    public static function respond(Business $b, User $user, ReportPeriod $p, array $f, string $format): Response
    {
        $rows = $f['rows']->map(fn (BuildQuote $r) => ['day' => Fmt::date($r->quotation->quote_date->toDateString()), 'number' => $r->quotation->displayNumber(), 'customer' => $r->quotation->customerName(), 'site' => (string) $r->site?->name, 'work' => (string) $r->work, 'state' => self::state($r), 'reason' => QuoteBook::group($r->quotation) === 'lost' ? (string) $r->quotation->status_reason : '', 'sum' => Fmt::money($r->quotation->grandPaisa())])->all();

        return ReportExport::respond($b, $user, ReportRegistry::find(self::KEY), $p, array_map(fn (string $k) => ['key' => $k, 'label' => __('build_quotes.columns.'.$k), 'money' => $k === 'sum', 'align' => $k === 'sum' ? 'right' : 'left'], ['day', 'number', 'customer', 'site', 'work', 'state', 'reason', 'sum']), $rows,
            ['day' => __('build_quotes.total'), 'sum' => Fmt::money($f['given_sum'])], $format, true, [(string) __('build_quotes.report.won') => __('build_quotes.report.count', ['n' => \App\Support\Display::number($f['won']), 'sum' => \App\Modules\Ledger\Support\Money::show($f['won_sum'])])]);
    }

    public static function state(BuildQuote $r): string
    {
        return (string) __('quotations.options.status.'.$r->quotation->status);
    }
}
