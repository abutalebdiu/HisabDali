<?php

namespace App\Modules\FreeInvoices\Support;

use App\Models\Business;
use App\Modules\CoreReports\Support\Fmt;
use App\Modules\FreeInvoices\Models\FreeInvoice;
use App\Modules\FreeProjects\Support\FreeSettings;
use App\Modules\FreeProjects\Support\Fx;
use App\Modules\Reports\Support\ReportAccess;
use App\Modules\Reports\Support\ReportExport;
use App\Modules\Reports\Support\ReportPeriod;
use App\Modules\Reports\Support\ReportRegistry;
use App\Modules\Sales\Support\SalesBook;
use App\Support\Access\CurrentBusiness;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Symfony\Component\HttpFoundation\Response;

/** M47.02 Two reports with their files: what clients owe by age, and the invoices of a time. Sums in the client's currency stand beside the taka of the books and are never added up over currencies. Added by hand (batch 29). */
final class InvoiceReports
{
    public const DUES = 'service.freelance.client_dues';

    public const LIST = 'service.freelance.invoices';

    public const BUCKETS = ['not_due', '1_30', '31_60', '61_90', '91_plus'];

    /** The file asked for with ?export=, or null for the page. @param Closure(): array{columns: list<array<string, mixed>>, rows: list<array<string, string>>, totals: ?array<string, string>} $sheet */
    public static function export(Request $request, string $key, Closure $sheet, ?ReportPeriod $period = null): ?Response
    {
        $format = $request->query('export');

        if (! is_string($format) || $format === '' || $period?->error !== null) {
            return null;
        }

        $made = $sheet();

        return ReportExport::respond(CurrentBusiness::get(), $request->user(), ReportRegistry::find($key), $period ?? ReportPeriod::make('today'), $made['columns'], $made['rows'], $made['totals'], $format, true);
    }

    /** @return list<string> */
    public static function formats(Request $request, string $key): array
    {
        return ReportAccess::exportFormats(CurrentBusiness::get(), $request->user(), ReportRegistry::find($key));
    }

    public static function late(FreeInvoice $invoice): int
    {
        return max(0, (int) CarbonImmutable::parse($invoice->due_on->toDateString())->diffInDays(FreeSettings::today()));
    }

    public static function bucket(int $late): string
    {
        return match (true) {
            $late <= 0 => 'not_due', $late <= 30 => '1_30', $late <= 60 => '31_60', $late <= 90 => '61_90', default => '91_plus'
        };
    }

    /**
     * Open invoices by client, the one with the oldest first.
     *
     * @return array{clients: list<array{party: string, name: string, rows: Collection<int, FreeInvoice>, sums: array<string, int>, paisa: int}>, buckets: array<string, int>, total: int, less: array<string, int>}
     */
    public static function dues(Business $business, bool $lateOnly = false): array
    {
        $all = InvoiceList::due($business);
        $rows = $lateOnly ? $all->filter(fn (FreeInvoice $i) => self::late($i) > 0) : $all;
        $buckets = array_fill_keys(self::BUCKETS, 0);
        $rows->each(function (FreeInvoice $i) use (&$buckets) {
            $buckets[self::bucket(self::late($i))] += $i->due_paisa;
        });
        $clients = $rows->sortBy(fn (FreeInvoice $i) => [$i->due_on->toDateString(), $i->issued_on->toDateString(), (string) $i->getKey()])->groupBy(fn (FreeInvoice $i) => (string) $i->party_id)
            ->map(fn (Collection $of, string $party) => ['party' => $party, 'name' => (string) $of->first()->party?->name, 'rows' => $of->values(), 'sums' => $of->groupBy('currency')->map(fn ($c) => (int) $c->sum('due_minor'))->all(), 'paisa' => (int) $of->sum('due_paisa')])->values()->all();
        // Money taken on another page is on the client's account, not on an invoice: said where the books hold less.
        $byParty = Invoices::open($business)->groupBy(fn (FreeInvoice $i) => (string) $i->party_id)->map(fn (Collection $of) => (int) $of->sum('due_paisa'));
        $owed = SalesBook::receivables((string) $business->getKey(), $byParty->keys()->all());

        return ['clients' => $clients, 'buckets' => $buckets, 'total' => array_sum($buckets), 'less' => $byParty->filter(fn (int $due, string $party) => ($owed[$party] ?? 0) < $due)->map(fn (int $due, string $party) => max(0, $owed[$party] ?? 0))->all()];
    }

    /** @param list<array{name: string, rows: Collection<int, FreeInvoice>}> $clients of dues() @return array<string, mixed> */
    public static function dueSheet(array $clients): array
    {
        $rows = collect($clients)->flatMap(fn (array $c) => $c['rows'])->values();

        return self::sheet(['client', 'project', 'number', 'day', 'due_on', 'late', 'due'], ['due_taka'], $rows->map(fn (FreeInvoice $i) => ['client' => (string) $i->party?->name, 'project' => (string) $i->project?->name, 'number' => (string) $i->number(), 'day' => Fmt::date($i->issued_on->toDateString()), 'due_on' => Fmt::date($i->due_on->toDateString()), 'late' => Fmt::count(self::late($i)),
            'due' => Fx::showFull($i->due_minor, $i->currency), 'due_taka' => Fmt::money($i->due_paisa)])->all(), ['due_taka' => (int) $rows->sum('due_paisa')]);
    }

    /** Issued invoices by their day; what was cancelled is not in it. @return array<string, mixed> */
    public static function invoices(Business $business, string $from, string $to): array
    {
        $rows = Invoices::seen($business)->where('state', FreeInvoice::ISSUED)->whereBetween('issued_on', [$from, $to])->with(['party', 'project', 'voucher'])->orderBy('issued_on')->orderBy('created_at')->get();
        $stand = Invoices::standing($rows);

        return self::sheet(['day', 'number', 'client', 'project', 'status', 'total', 'rate'], ['taka', 'due_taka'], $rows->map(function (FreeInvoice $i) use ($stand) {
            $s = $stand[(string) $i->getKey()];

            return ['day' => Fmt::date($i->issued_on->toDateString()), 'number' => (string) $i->number(), 'client' => (string) $i->party?->name, 'project' => (string) $i->project?->name, 'status' => (string) __('free_invoices.status.'.Invoices::status($i, $s)), 'total' => Fx::showFull($i->total_minor, $i->currency),
                'rate' => $i->isForeign() ? Display::digits(Fx::clean((string) $i->rate)) : '', 'taka' => Fmt::money($i->total_paisa), 'due_taka' => Fmt::money($s['due_paisa'])];
        })->all(), ['taka' => (int) $rows->sum('total_paisa'), 'due_taka' => (int) array_sum(array_column($stand, 'due_paisa'))]) + ['links' => $rows->map(fn (FreeInvoice $i) => route('panel.free_invoices.show', $i))->all()];
    }

    /** @param list<string> $words @param list<string> $money @param list<array<string, string>> $rows @param array<string, int> $totals @return array{columns: list<array<string, mixed>>, rows: list<array<string, string>>, totals: ?array<string, string>} */
    private static function sheet(array $words, array $money, array $rows, array $totals): array
    {
        $column = fn (string $k) => ['key' => $k, 'label' => (string) __('free_invoices.columns.'.$k)];

        return ['columns' => [...array_map($column, $words), ...array_map(fn (string $k) => $column($k) + ['money' => true, 'align' => 'right'], $money)], 'rows' => array_values($rows), 'totals' => $rows === [] ? null : [$words[0] => (string) __('reports.total')] + array_map(Fmt::money(...), $totals)];
    }
}
