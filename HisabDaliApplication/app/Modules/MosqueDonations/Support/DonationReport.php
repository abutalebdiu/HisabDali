<?php

namespace App\Modules\MosqueDonations\Support;

use App\Models\Account;
use App\Models\Business;
use App\Modules\CoreReports\Support\Fmt;
use App\Modules\Funds\Models\Fund;
use App\Modules\Parties\Models\Party;
use App\Modules\Reports\Support\ReportExport;
use App\Modules\Reports\Support\ReportPeriod;
use App\Modules\Reports\Support\ReportRegistry;
use App\Support\Access\CurrentBusiness;
use App\Support\Display;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/**
 * M48.02 What was given, by month, kind, fund or account, and by giver for a
 * year; from the ledger, on the day the money came. Whoever gave without a
 * name is one row. The names are private: permission donation.view. Added by
 * hand (batch 30).
 */
final class DonationReport
{
    public const REPORT = 'community.mosque.donations';

    public const DONORS = 'community.mosque.donors';

    public const BY = ['month', 'kind', 'fund', 'account'];

    /** @return array{rows: list<array{key: string, label: string, n: int, paisa: int}>, total: int, n: int} */
    public static function table(Business $business, string $from, string $to, string $by): array
    {
        $key = match ($by) {
            'kind' => 'd.kind', 'fund' => 'l.fund_id', 'account' => 'l.account_id', default => "to_char(l.entry_date, 'YYYY-MM')"
        };
        // The side of cash, bank and wallets: that is the money that came.
        $found = Donations::ledger($business, $from, $to)->where('a.is_payment_account', true)->groupByRaw($key)
            ->selectRaw($key.' as key, sum(l.debit) - sum(l.credit) as paisa, sum(case when l.debit > 0 then 1 else -1 end) as n')->get()->filter(fn ($r) => (int) $r->paisa !== 0);
        $names = self::names($business, $by, $found->pluck('key')->map(fn ($k) => (string) $k)->all());
        $rows = $found->map(fn ($r) => ['key' => (string) $r->key, 'label' => $names[(string) $r->key] ?? (string) $r->key, 'n' => (int) $r->n, 'paisa' => (int) $r->paisa])->all();
        usort($rows, fn (array $a, array $b) => $by === 'month' ? $b['key'] <=> $a['key'] : $b['paisa'] <=> $a['paisa']);

        return ['rows' => $rows, 'total' => (int) array_sum(array_column($rows, 'paisa')), 'n' => (int) array_sum(array_column($rows, 'n'))];
    }

    /** @return array{columns: list<array<string, mixed>>, rows: list<array<string, string>>, totals: ?array<string, string>} */
    public static function sheet(array $table, string $by): array
    {
        $c = fn (string $k) => (string) __('mosque_donations.report.columns.'.$k);

        return [
            'columns' => [['key' => $by, 'label' => $c($by)], ['key' => 'n', 'label' => $c('n'), 'align' => 'right'], ['key' => 'paisa', 'label' => $c('paisa'), 'money' => true, 'align' => 'right']],
            'rows' => array_map(fn (array $r) => [$by => $r['label'], 'n' => Fmt::count($r['n']), 'paisa' => Fmt::money($r['paisa'])], $table['rows']),
            'totals' => $table['rows'] === [] ? null : [$by => (string) __('reports.total'), 'n' => Fmt::count($table['n']), 'paisa' => Fmt::money($table['total'])],
        ];
    }

    /**
     * By giver: gifts, subscriptions, zakat and fitra. '' = everybody without a name.
     *
     * @return array<string, array{party: ?Party, gift: int, subscription: int, zakat: int, total: int}> the largest first
     */
    public static function donors(Business $business, string $from, string $to): array
    {
        $who = 'case when coalesce(c.nameless, false) then null else l.party_id end';
        $lines = Donations::ledger($business, $from, $to)->whereIn('a.code', ['4971', '4972', '4974'])->leftJoin('community_people as c', 'c.party_id', '=', 'l.party_id')
            ->groupByRaw($who.', a.code')->selectRaw($who.' as party_id, a.code, sum(l.credit) - sum(l.debit) as paisa')->get();
        $out = [];

        foreach ($lines as $line) {
            $id = (string) $line->party_id;
            $out[$id] ??= ['party' => null, 'gift' => 0, 'subscription' => 0, 'zakat' => 0, 'total' => 0];
            $out[$id][['4971' => 'gift', '4972' => 'subscription', '4974' => 'zakat'][(string) $line->code]] += (int) $line->paisa;
            $out[$id]['total'] += (int) $line->paisa;
        }

        $out = array_filter($out, fn (array $r) => $r['total'] !== 0);
        $parties = Party::query()->withoutGlobalScope('business')->whereIn('id', array_filter(array_map('strval', array_keys($out))))->get()->keyBy(fn (Party $p) => (string) $p->getKey());

        foreach ($out as $id => $row) {
            $out[$id]['party'] = $parties->get((string) $id);
        }

        uasort($out, fn (array $a, array $b) => $b['total'] <=> $a['total']);

        return $out;
    }

    /** @param array<string, array<string, mixed>> $donors @return array{columns: list<array<string, mixed>>, rows: list<array<string, string>>, totals: ?array<string, string>} */
    public static function donorSheet(array $donors): array
    {
        $sums = ['gift', 'subscription', 'zakat', 'total'];
        $c = fn (string $k) => (string) __('mosque_donations.report.columns.'.$k);
        $cells = fn (array $r) => array_combine($sums, array_map(fn (string $k) => Fmt::money($r[$k]), $sums));

        return [
            'columns' => [['key' => 'giver', 'label' => $c('giver')], ...array_map(fn (string $k) => ['key' => $k, 'label' => $c($k), 'money' => true, 'align' => 'right'], $sums)],
            'rows' => array_values(array_map(fn (array $r) => ['giver' => (string) ($r['party']?->name ?? __('mosque_donations.nameless_many'))] + $cells($r), $donors)),
            'totals' => $donors === [] ? null : ['giver' => (string) __('reports.total')] + $cells(array_combine($sums, array_map(fn (string $k) => (int) array_sum(array_column($donors, $k)), $sums))),
        ];
    }

    /** All that one person gave in a time. */
    public static function givenBy(Business $business, Party $party, string $from, string $to): int
    {
        return (int) Donations::ledger($business, $from, $to)->where('l.party_id', $party->getKey())->whereIn('a.code', ['4971', '4972', '4974'])->sum(DB::raw('l.credit - l.debit'));
    }

    /** One person's gifts in a time, for a statement to print: day, number, kind, fund, sum. @return list<array{day: string, number: string, kind: string, fund: string, paisa: int}> */
    public static function statement(Business $business, Party $party, string $from, string $to, string $lang): array
    {
        return Donations::rows($business)->select('mosque_donations.*')->join('vouchers as v', 'v.id', '=', 'mosque_donations.voucher_id')->where('v.party_id', $party->getKey())->where('v.status', 'posted')
            ->whereBetween('v.voucher_date', [$from, $to])->orderBy('v.voucher_date')->orderBy('v.number')->with('voucher')->get()
            ->map(fn ($d) => ['day' => $d->voucher->voucher_date->toDateString(), 'number' => (string) $d->voucher->number, 'kind' => $d->kindLabel($lang), 'fund_id' => $d->voucher->fund_id, 'paisa' => (int) $d->voucher->total_paisa])
            ->pipe(function ($rows) use ($business) {
                $names = Fund::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->pluck('name', 'id');

                return $rows->map(fn (array $r) => ['fund' => $r['fund_id'] === null ? '' : (string) ($names[$r['fund_id']] ?? '')] + $r)->all();
            });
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
        $year = (int) substr(DonationSettings::today(), 0, 4);

        return collect(range($year, $year - 4))->mapWithKeys(fn (int $y) => [$y => Display::digits((string) $y)])->all();
    }

    /** @param list<string> $keys @return array<string, string> */
    private static function names(Business $business, string $by, array $keys): array
    {
        return match ($by) {
            'month' => array_combine($keys, array_map(fn (string $m) => Fmt::month($m), $keys)),
            'kind' => array_combine($keys, array_map(fn (string $k) => (string) __('mosque_donations.kinds.'.$k), $keys)),
            'fund' => ['' => (string) __('funds.general')] + Fund::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->pluck('name', 'id')->all(),
            default => Account::query()->withoutGlobalScope('business')->whereIn('id', $keys)->get()->mapWithKeys(fn (Account $a) => [(string) $a->getKey() => $a->label()])->all(),
        };
    }
}
