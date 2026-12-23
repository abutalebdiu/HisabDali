<?php

namespace App\Modules\ConBills\Support;

use App\Models\Business;
use App\Modules\ConBills\Models\ConBill;
use App\Modules\ConBills\Models\ConDeduction;
use App\Modules\ConBills\Models\ConMoneyEntry;
use App\Modules\ConProjects\Models\ConProject;
use App\Modules\ConProjects\Support\Projects;
use App\Modules\CoreReports\Support\Fmt;
use App\Modules\Receivables\Support\DuesBook;
use App\Modules\Reports\Support\ReportAccess;
use App\Modules\Reports\Support\ReportExport;
use App\Modules\Reports\Support\ReportPeriod;
use App\Modules\Reports\Support\ReportRegistry;
use App\Modules\Sales\Support\SalesBook;
use App\Modules\YearClose\Support\FiscalYear;
use App\Support\Access\CurrentBusiness;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Symfony\Component\HttpFoundation\Response;

/** M45.05 The four reports of a contractor's bills and their files: passed bills, dues of clients by age, what is held, VAT and tax taken off. Added by hand (batch 28). */
final class BillReports
{
    public const BILLS = 'service.contractor.bills';

    public const DUES = 'service.contractor.client_dues';

    public const HELD = 'service.contractor.held';

    public const TAKEN = 'service.contractor.deductions';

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

    /** Passed bills of a time by the day they were passed; the sums are those of the books on 4961. @return array<string, mixed> */
    public static function bills(Business $business, string $from, string $to): array
    {
        $bills = ConBill::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('state', ConBill::CERTIFIED)->whereBetween('certified_on', [$from, $to])->whereIn('project_id', Projects::seen($business)->select('con_projects.id'))->with('project.party')->orderBy('certified_on')->orderBy('no')->get();
        $dues = Bills::dues($bills);
        $sums = fn (ConBill $b) => ['gross' => (int) $b->certified_paisa, 'retention' => $b->retention_paisa, 'advance' => $b->advance_paisa, 'other' => $b->other_paisa, 'payable' => $b->payable(), 'due' => $dues[(string) $b->getKey()]];
        $keys = ['gross', 'retention', 'advance', 'other', 'payable', 'due'];

        return self::sheet(['day', 'project', 'client', 'bill'], $keys, $bills->map(fn (ConBill $b) => ['day' => Fmt::date($b->certified_on->toDateString()), 'project' => $b->project->name, 'client' => (string) $b->project->party?->name, 'bill' => $b->label()] + array_map(Fmt::money(...), $sums($b)))->all(),
            self::add($bills->map($sums)->all(), $keys)) + ['links' => $bills->map(fn (ConBill $b) => route('panel.con_bills.show', $b))->all()];
    }

    /**
     * Passed bills with money still to come, by client, the oldest first.
     *
     * @return array{rows: list<array{client: string, party: string, project: ConProject, bill: ConBill, days: int, bucket: string, due: int}>, buckets: array<string, int>, total: int, less: array<string, int>}
     */
    public static function dueRows(Business $business): array
    {
        $bills = ConBill::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('state', ConBill::CERTIFIED)->whereIn('project_id', Projects::seen($business)->select('con_projects.id'))->with(['project.party', 'project.operation'])->orderBy('certified_on')->orderBy('no')->get();
        $dues = Bills::dues($bills);
        $today = CarbonImmutable::parse(BillSettings::today());
        $rows = [];
        $buckets = array_fill_keys(DuesBook::BUCKETS, 0);

        foreach ($bills as $bill) {
            $due = $dues[(string) $bill->getKey()];

            if ($due <= 0) {
                continue;
            }

            $days = max(0, (int) CarbonImmutable::parse($bill->certified_on->toDateString())->diffInDays($today));
            $bucket = DuesBook::bucket($days);
            $buckets[$bucket] += $due;
            $rows[] = ['client' => (string) $bill->project->party?->name, 'party' => (string) $bill->project->party_id, 'project' => $bill->project, 'bill' => $bill, 'days' => $days, 'bucket' => $bucket, 'due' => $due];
        }

        usort($rows, fn (array $a, array $b) => [$a['client'], $b['days']] <=> [$b['client'], $a['days']]);
        // Money taken on another page is on the client's account, not on a bill: said where it differs.
        $byParty = collect($rows)->groupBy('party')->map(fn (Collection $of) => (int) $of->sum('due'));
        $owed = SalesBook::receivables((string) $business->getKey(), $byParty->keys()->all());
        $less = $byParty->filter(fn (int $due, string $party) => ($owed[$party] ?? 0) < $due)->map(fn (int $due, string $party) => $owed[$party] ?? 0)->all();

        return ['rows' => $rows, 'buckets' => $buckets, 'total' => array_sum($buckets), 'less' => $less];
    }

    /** @param list<array<string, mixed>> $rows of dueRows() @return array<string, mixed> */
    public static function dues(array $rows): array
    {
        return self::sheet(['client', 'project', 'bill', 'day', 'days'], ['due'], array_map(fn (array $r) => ['client' => $r['client'], 'project' => $r['project']->name, 'bill' => $r['bill']->label(), 'day' => Fmt::date($r['bill']->certified_on->toDateString()), 'days' => Fmt::count($r['days']), 'due' => Fmt::money($r['due'])], $rows), self::add($rows, ['due']));
    }

    /** @param list<array<string, mixed>> $retentions @param list<array{row: \App\Modules\ConBills\Models\ConSecurity, held: int, state: string}> $securities @return array<string, mixed> */
    public static function held(array $retentions, array $securities): array
    {
        $rows = array_map(fn (array $r) => ['project' => $r['project']->name, 'client' => (string) $r['project']->party?->name, 'what' => (string) __('con_bills.columns.retention'), 'ends_on' => Fmt::date($r['due_on']), 'state' => (string) __('con_bills.security.states.'.($r['late'] ? 'late' : 'open')), 'held' => $r['held'], 'guarantee' => 0], $retentions);

        foreach ($securities as ['row' => $s, 'held' => $held, 'state' => $state]) {
            $rows[] = ['project' => $s->project->name, 'client' => (string) $s->project->party?->name, 'what' => $s->kindLabel().' · '.__('con_bills.security.forms.'.$s->form), 'ends_on' => Fmt::date($s->ends_on?->toDateString()), 'state' => (string) __('con_bills.security.states.'.$state), 'held' => $held, 'guarantee' => $s->isMoney() || $s->closed_on !== null ? 0 : $s->amount_paisa];
        }

        return self::sheet(['project', 'client', 'what', 'ends_on', 'state'], ['held', 'guarantee'], array_map(fn (array $r) => array_map(Fmt::money(...), ['held' => $r['held'], 'guarantee' => $r['guarantee']]) + $r, $rows), self::add($rows, ['held', 'guarantee']));
    }

    /** @return Collection<int, ConDeduction> by the day of the payment */
    public static function deductionRows(Business $business, string $from, string $to, ?string $kind, bool $missing): Collection
    {
        return Deductions::seen($business)->when($kind, fn ($q) => $q->where('kind', $kind))->when($missing, fn ($q) => $q->whereNull('paper_got_at'))->whereHas('entry', fn ($q) => $q->whereBetween('day', [$from, $to]))
            ->with(['project.party', 'entry', 'settled.voucher'])->get()->sortBy(fn (ConDeduction $d) => [$d->entry->day->toDateString(), $d->entry->created_at?->getTimestamp(), $d->kind])->values();
    }

    /** By kind: all of it, what stands apart, what is a cost or settled, and what has no paper yet. @param Collection<int, ConDeduction> $rows @return array<string, array{total: int, apart: int, done: int, missing: int}> */
    public static function deductionSums(Collection $rows): array
    {
        return collect(ConDeduction::KINDS)->mapWithKeys(function (string $kind) use ($rows) {
            $of = $rows->where('kind', $kind);
            $apart = (int) $of->filter(fn (ConDeduction $d) => self::where($d) === 'apart')->sum('amount_paisa');

            return [$kind => ['total' => (int) $of->sum('amount_paisa'), 'apart' => $apart, 'done' => (int) $of->sum('amount_paisa') - $apart, 'missing' => $of->whereNull('paper_got_at')->count()]];
        })->all();
    }

    /** Where a deduction stands: apart, cost, settled (used up as a cost) or owner. */
    public static function where(ConDeduction $deduction): string
    {
        return match (true) {
            $deduction->treat === BillSettings::COST => 'cost',
            $deduction->settled_entry_id === null => 'apart',
            (((array) $deduction->settled?->voucher?->meta)['to'] ?? null) === 'owner' => 'owner',
            default => 'settled',
        };
    }

    /** @param Collection<int, ConDeduction> $rows @return array<string, mixed> */
    public static function deductions(Collection $rows): array
    {
        $cells = $rows->map(fn (ConDeduction $d) => ['day' => Fmt::date($d->entry->day->toDateString()), 'project' => $d->project->name, 'client' => (string) $d->project->party?->name, 'paper_no' => (string) $d->paper_no, 'paper_on' => Fmt::date($d->paper_on?->toDateString()), 'paper' => (string) __('con_bills.deduction.'.($d->hasPaper() ? 'got' : 'missing')), 'where' => (string) __('con_bills.deduction.where.'.self::where($d)),
            'vat' => $d->kind === 'vat' ? Fmt::money($d->amount_paisa) : '', 'tax' => $d->kind === 'tax' ? Fmt::money($d->amount_paisa) : ''])->all();

        return self::sheet(['day', 'project', 'client', 'paper_no', 'paper_on', 'paper', 'where'], ['vat', 'tax'], $cells, $rows->isEmpty() ? null : array_map(Fmt::money(...), collect(ConDeduction::KINDS)->mapWithKeys(fn (string $k) => [$k => (int) $rows->where('kind', $k)->sum('amount_paisa')])->all()));
    }

    /** Fiscal years (July to June, or the business's own) with deductions, the newest first: name => the period of the page. @return array<string, array{period: string, from: string, to: string}> */
    public static function years(Business $business): array
    {
        $today = BillSettings::today();
        $first = ConMoneyEntry::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->whereHas('deductions')->min('day');
        $out = [];

        for ($start = FiscalYear::start($today, $business), $n = 0; $n < 10; $n++) {
            $out[FiscalYear::name($start)] = ['period' => 'custom', 'from' => $start, 'to' => min(FiscalYear::end($start), $today)];

            if ($first === null || substr((string) $first, 0, 10) >= $start) {
                break;
            }

            $start = CarbonImmutable::parse($start)->subYearNoOverflow()->toDateString();
        }

        return $out;
    }

    /** @param list<string> $words @param list<string> $money @param list<array<string, mixed>> $rows @param array<string, string>|null $totals @return array{columns: list<array<string, mixed>>, rows: list<array<string, mixed>>, totals: ?array<string, string>} */
    private static function sheet(array $words, array $money, array $rows, ?array $totals): array
    {
        $column = fn (string $k) => ['key' => $k, 'label' => (string) __('con_bills.columns.'.$k)];

        return ['columns' => [...array_map($column, $words), ...array_map(fn (string $k) => $column($k) + ['money' => true, 'align' => 'right'], $money)], 'rows' => array_values($rows), 'totals' => $rows === [] || $totals === null ? null : [$words[0] => (string) __('reports.total')] + $totals];
    }

    /** @param list<array<string, mixed>> $rows @param list<string> $keys @return array<string, string> */
    private static function add(array $rows, array $keys): array
    {
        return array_combine($keys, array_map(fn (string $k) => Fmt::money((int) array_sum(array_column($rows, $k))), $keys));
    }
}
