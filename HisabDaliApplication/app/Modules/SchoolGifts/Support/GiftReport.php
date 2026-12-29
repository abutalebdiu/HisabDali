<?php

namespace App\Modules\SchoolGifts\Support;

use App\Models\Account;
use App\Models\Business;
use App\Modules\CoreReports\Support\Fmt;
use App\Modules\Funds\Support\Funds;
use App\Modules\Parties\Models\Party;
use App\Modules\Reports\Support\ReportExport;
use App\Modules\Reports\Support\ReportPeriod;
use App\Modules\Reports\Support\ReportRegistry;
use App\Modules\SchoolGifts\Models\SchoolGift;
use App\Support\Access\CurrentBusiness;
use App\Support\Display;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * M73.05 What was given to a school or madrasa, by month, kind, fund or
 * account, by giver, and the paper of one giver for a year; from the ledger,
 * on the day the money came. The names are private: permission gift.view.
 * Added by hand (batch 43).
 */
final class GiftReport
{
    public const REPORT = 'education.school.gifts';

    public const DONORS = 'education.school.donors';

    public const BY = ['month', 'kind', 'fund', 'account'];

    /** @return array{rows: list<array{key: string, label: string, n: int, paisa: int}>, total: int, n: int} */
    public static function table(Business $business, string $from, string $to, string $by): array
    {
        $key = match ($by) {
            'kind' => 'g.kind', 'fund' => 'l.fund_id', 'account' => 'l.account_id', default => "to_char(l.entry_date, 'YYYY-MM')"
        };
        // The side of cash, bank and wallets: that is the money that came.
        $found = Gifts::ledger($business, $from, $to)->where('a.is_payment_account', true)->groupByRaw($key)
            ->selectRaw($key.' as key, sum(l.debit) - sum(l.credit) as paisa, sum(case when l.debit > 0 then 1 else -1 end) as n')->get()->filter(fn ($r) => (int) $r->paisa !== 0);
        $names = match ($by) {
            'kind' => (array) __('school_gifts.kinds'),
            'fund' => Funds::names($business),
            'account' => Account::query()->withoutGlobalScope('business')->whereIn('id', $found->pluck('key'))->get()->mapWithKeys(fn (Account $a) => [(string) $a->getKey() => $a->label()])->all(),
            default => $found->mapWithKeys(fn ($r) => [(string) $r->key => Fmt::month((string) $r->key)])->all(),
        };
        $rows = $found->map(fn ($r) => ['key' => (string) $r->key, 'label' => $names[(string) $r->key] ?? (string) $r->key, 'n' => (int) $r->n, 'paisa' => (int) $r->paisa])->values()->all();
        usort($rows, fn (array $a, array $b) => $by === 'month' ? $b['key'] <=> $a['key'] : $b['paisa'] <=> $a['paisa']);

        return ['rows' => $rows, 'total' => (int) array_sum(array_column($rows, 'paisa')), 'n' => (int) array_sum(array_column($rows, 'n'))];
    }

    /** @return array{columns: list<array<string, mixed>>, rows: list<array<string, string>>, totals: ?array<string, string>} */
    public static function sheet(array $table, string $by): array
    {
        return [
            'columns' => [['key' => $by, 'label' => self::label($by)], ['key' => 'n', 'label' => self::label('n'), 'align' => 'right'], ['key' => 'paisa', 'label' => self::label('paisa'), 'money' => true, 'align' => 'right']],
            'rows' => array_map(fn (array $r) => [$by => $r['label'], 'n' => Fmt::count($r['n']), 'paisa' => Fmt::money($r['paisa'])], $table['rows']),
            'totals' => $table['rows'] === [] ? null : [$by => (string) __('reports.total'), 'n' => Fmt::count($table['n']), 'paisa' => Fmt::money($table['total'])],
        ];
    }

    /**
     * By giver, each kind by itself; everybody without a name is one row (party null).
     *
     * @return list<array<string, mixed>> party (?Party), a sum for each kind, total; the largest first
     */
    public static function donors(Business $business, string $from, string $to): array
    {
        $who = 'case when coalesce(c.nameless, false) then null else l.party_id end';
        $lines = Gifts::ledger($business, $from, $to)->whereIn('a.code', array_values(SchoolGiftType::ACCOUNTS))->leftJoin('community_people as c', 'c.party_id', '=', 'l.party_id')
            ->groupByRaw($who.', g.kind')->selectRaw($who.' as party_id, g.kind, sum(l.credit) - sum(l.debit) as paisa')->get();
        $parties = Party::query()->withoutGlobalScope('business')->whereIn('id', $lines->pluck('party_id')->filter())->get()->keyBy(fn (Party $p) => (string) $p->getKey());

        return $lines->groupBy(fn ($l) => (string) $l->party_id)->map(function ($own, string $id) use ($parties) {
            $sums = collect(SchoolGift::KINDS)->mapWithKeys(fn (string $k) => [$k => (int) $own->where('kind', $k)->sum('paisa')])->all();

            return ['party' => $parties->get($id)] + $sums + ['total' => array_sum($sums)];
        })->filter(fn (array $r) => $r['total'] !== 0)->sortByDesc('total')->values()->all();
    }

    /** Kinds nobody gave stay out of the table. @param list<array<string, mixed>> $donors @return array{columns: list<array<string, mixed>>, rows: list<array<string, string>>, totals: ?array<string, string>} */
    public static function donorSheet(array $donors): array
    {
        $sums = [...array_values(array_filter(SchoolGift::KINDS, fn (string $k) => array_filter(array_column($donors, $k)) !== [])), 'total'];
        $cells = fn (array $r) => array_combine($sums, array_map(fn (string $k) => Fmt::money((int) $r[$k]), $sums));

        return [
            'columns' => [['key' => 'giver', 'label' => self::label('giver')], ...array_map(fn (string $k) => ['key' => $k, 'label' => $k === 'total' ? self::label('total') : (string) __('school_gifts.kinds.'.$k), 'money' => true, 'align' => 'right'], $sums)],
            'rows' => array_map(fn (array $r) => ['giver' => (string) ($r['party']?->name ?? __('school_gifts.nameless_many'))] + $cells($r), $donors),
            'totals' => $donors === [] ? null : ['giver' => (string) __('reports.total')] + $cells(array_combine($sums, array_map(fn (string $k) => (int) array_sum(array_column($donors, $k)), $sums))),
        ];
    }

    /** One person's gifts in a time, for a statement to print. @return list<array{day: string, number: string, kind: string, paisa: int}> */
    public static function statement(Business $business, Party $party, string $from, string $to, string $lang): array
    {
        return Gifts::rows($business)->select('school_gifts.*')->join('vouchers as v', 'v.id', '=', 'school_gifts.voucher_id')->where('v.party_id', $party->getKey())->where('v.status', 'posted')
            ->whereBetween('v.voucher_date', [$from, $to])->orderBy('v.voucher_date')->orderBy('v.number')->with('voucher')->get()
            ->map(fn (SchoolGift $g) => ['day' => $g->voucher->voucher_date->toDateString(), 'number' => (string) $g->voucher->number, 'kind' => $g->kindLabel($lang), 'paisa' => (int) $g->voucher->total_paisa])->all();
    }

    /** @param array<string, mixed> $sheet */
    public static function export(Request $request, array $sheet, ReportPeriod $period, string $report): ?Response
    {
        $format = $request->query('export');

        return ! is_string($format) || $format === '' || $period->error !== null ? null : ReportExport::respond(CurrentBusiness::get(), $request->user(), ReportRegistry::find($report), $period, $sheet['columns'], $sheet['rows'], $sheet['totals'], $format, true);
    }

    /** The calendar years a statement can be printed for, this one first. @return array<int, string> */
    public static function years(): array
    {
        $year = (int) substr(GiftList::today(), 0, 4);

        return collect(range($year, $year - 4))->mapWithKeys(fn (int $y) => [$y => Display::digits((string) $y)])->all();
    }

    private static function label(string $column): string
    {
        return (string) __('school_gifts.report.columns.'.$column);
    }
}
