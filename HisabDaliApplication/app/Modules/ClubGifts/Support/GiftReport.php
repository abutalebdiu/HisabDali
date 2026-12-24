<?php

namespace App\Modules\ClubGifts\Support;

use App\Models\Account;
use App\Models\Business;
use App\Modules\ClubGifts\Models\ClubGift;
use App\Modules\ClubGifts\Models\ClubThing;
use App\Modules\ClubPeople\Support\ClubSettings;
use App\Modules\CoreReports\Support\Fmt;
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
 * M51.02 What was given, by month, kind, project or account, by giver for a
 * year, and what came from abroad for the yearly accounts to the NGO Affairs
 * Bureau; from the ledger, on the day the money came. The names are private:
 * permission gift.view. Added by hand (batch 31).
 */
final class GiftReport
{
    public const REPORT = 'community.club.gifts';

    public const DONORS = 'community.club.donors';

    public const FOREIGN = 'community.club.foreign';

    public const BY = ['month', 'kind', 'project', 'account'];

    /** Columns of the report by giver. */
    private const SUMS = [ClubGift::SUBSCRIPTION, ClubGift::ADMISSION, ClubGift::DONATION, ClubGift::GRANT, ClubGift::FOREIGN];

    /** @return array{rows: list<array{key: string, label: string, n: int, paisa: int}>, total: int, n: int} */
    public static function table(Business $business, string $from, string $to, string $by): array
    {
        $key = match ($by) {
            'kind' => 'g.kind', 'project' => 'l.operation_id', 'account' => 'l.account_id', default => "to_char(l.entry_date, 'YYYY-MM')"
        };
        // The side of cash, bank and wallets: that is the money that came.
        $found = Gifts::ledger($business, $from, $to)->where('a.is_payment_account', true)->groupByRaw($key)
            ->selectRaw($key.' as key, sum(l.debit) - sum(l.credit) as paisa, sum(case when l.debit > 0 then 1 else -1 end) as n')->get()->filter(fn ($r) => (int) $r->paisa !== 0);
        $names = self::names($by, $found->pluck('key')->map(fn ($k) => (string) $k)->all());
        $rows = $found->map(fn ($r) => ['key' => (string) $r->key, 'label' => $names[(string) $r->key] ?? (string) $r->key, 'n' => (int) $r->n, 'paisa' => (int) $r->paisa])->all();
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
     * By giver, each kind by itself. '' = everybody without a name.
     *
     * @return array<string, array<string, mixed>> party (?Party), a sum for each kind, total; the largest first
     */
    public static function donors(Business $business, string $from, string $to): array
    {
        $who = 'case when coalesce(c.nameless, false) then null else l.party_id end';
        $lines = Gifts::ledger($business, $from, $to)->whereIn('a.code', array_values(ClubGift::ACCOUNTS))->leftJoin('community_people as c', 'c.party_id', '=', 'l.party_id')
            ->groupByRaw($who.', g.kind')->selectRaw($who.' as party_id, g.kind, sum(l.credit) - sum(l.debit) as paisa')->get();
        $out = [];

        foreach ($lines as $line) {
            $id = (string) $line->party_id;
            $out[$id] ??= ['party' => null] + array_fill_keys([...self::SUMS, 'total'], 0);
            $out[$id][(string) $line->kind] += (int) $line->paisa;
            $out[$id]['total'] += (int) $line->paisa;
        }

        $out = array_filter($out, fn (array $r) => $r['total'] !== 0);
        $parties = Party::query()->withoutGlobalScope('business')->whereIn('id', array_filter(array_map('strval', array_keys($out))))->get()->keyBy(fn (Party $p) => (string) $p->getKey());

        foreach (array_keys($out) as $id) {
            $out[$id]['party'] = $parties->get((string) $id);
        }

        uasort($out, fn (array $a, array $b) => $b['total'] <=> $a['total']);

        return $out;
    }

    /** Kinds nobody gave stay out of the table. @param array<string, array<string, mixed>> $donors @return array{columns: list<array<string, mixed>>, rows: list<array<string, string>>, totals: ?array<string, string>} */
    public static function donorSheet(array $donors): array
    {
        $sums = [...array_values(array_filter(self::SUMS, fn (string $k) => array_filter(array_column($donors, $k)) !== [])), 'total'];
        $cells = fn (array $r) => array_combine($sums, array_map(fn (string $k) => Fmt::money((int) $r[$k]), $sums));

        return [
            'columns' => [['key' => 'giver', 'label' => self::label('giver')], ...array_map(fn (string $k) => ['key' => $k, 'label' => $k === 'total' ? self::label('total') : (string) __('club_gifts.kinds.'.$k), 'money' => true, 'align' => 'right'], $sums)],
            'rows' => array_values(array_map(fn (array $r) => ['giver' => (string) ($r['party']?->name ?? __('club_gifts.nameless_many'))] + $cells($r), $donors)),
            'totals' => $donors === [] ? null : ['giver' => (string) __('reports.total')] + $cells(array_combine($sums, array_map(fn (string $k) => (int) array_sum(array_column($donors, $k)), $sums))),
        ];
    }

    /** Money and goods from abroad, by day: who, from where, for which project and on which approval. @return array{columns: list<array<string, mixed>>, rows: list<array<string, string>>, totals: ?array<string, string>} */
    public static function foreignSheet(Business $business, string $from, string $to): array
    {
        $gifts = Gifts::posted(Gifts::rows($business))->where('kind', ClubGift::FOREIGN)->whereHas('voucher', fn ($q) => $q->whereBetween('voucher_date', [$from, $to]))->with(['voucher.party', 'voucher.lines.account'])->get();
        $things = ClubThing::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->whereNotNull('foreign_country')->whereNull('cancelled_at')->whereBetween('got_on', [$from, $to])->with('party')->get();
        $projects = self::names('project', [...$gifts->pluck('voucher.operation_id')->all(), ...$things->pluck('operation_id')->all()]);
        $row = fn ($r, string $day, string $number, ?Party $party, ?string $project) => [
            'sort' => $day.$number, 'day' => Fmt::date($day), 'number' => Display::digits($number), 'giver' => (string) $party?->name, 'foreign_from' => $r->foreign_from === null ? '' : (string) __('club_people.abroad.'.$r->foreign_from), 'country' => (string) $r->foreign_country,
            'project' => $projects[(string) $project] ?? '', 'approval' => trim($r->approval_no.($r->approval_on ? ', '.Fmt::date($r->approval_on->toDateString()) : ''), ', '),
        ];
        $rows = [
            ...$gifts->map(fn (ClubGift $g) => $row($g, $g->voucher->voucher_date->toDateString(), (string) $g->voucher->number, $g->voucher->party, $g->voucher->operation_id) + ['account' => GiftList::account($g->voucher), 'what' => '', 'paisa' => Fmt::money((int) $g->voucher->total_paisa)])->all(),
            ...$things->map(fn (ClubThing $t) => $row($t, $t->got_on->toDateString(), $t->label(), $t->party, $t->operation_id) + ['account' => '', 'what' => implode(', ', array_filter([$t->what, $t->how_much])), 'paisa' => ''])->all(),
        ];
        usort($rows, fn (array $a, array $b) => $a['sort'] <=> $b['sort']);

        return [
            'columns' => [...array_map(fn (string $k) => ['key' => $k, 'label' => self::label($k)], ['day', 'number', 'giver', 'foreign_from', 'country', 'project', 'approval', 'account', 'what']), ['key' => 'paisa', 'label' => self::label('paisa'), 'money' => true, 'align' => 'right']],
            'rows' => array_map(fn (array $r) => array_diff_key($r, ['sort' => 1]), $rows),
            'totals' => $rows === [] ? null : ['day' => (string) __('reports.total'), 'paisa' => Fmt::money((int) $gifts->sum(fn (ClubGift $g) => (int) $g->voucher->total_paisa))],
        ];
    }

    /** All that one person gave in a time. */
    public static function givenBy(Business $business, Party $party, string $from, string $to): int
    {
        return (int) Gifts::ledger($business, $from, $to)->where('l.party_id', $party->getKey())->whereIn('a.code', array_values(ClubGift::ACCOUNTS))->sum(DB::raw('l.credit - l.debit'));
    }

    /** One person's gifts in a time, for a statement to print. @return list<array{day: string, number: string, kind: string, project: string, paisa: int}> */
    public static function statement(Business $business, Party $party, string $from, string $to, string $lang): array
    {
        $rows = Gifts::rows($business)->select('club_gifts.*')->join('vouchers as v', 'v.id', '=', 'club_gifts.voucher_id')->where('v.party_id', $party->getKey())->where('v.status', 'posted')
            ->whereBetween('v.voucher_date', [$from, $to])->orderBy('v.voucher_date')->orderBy('v.number')->with('voucher')->get();
        $names = self::names('project', $rows->pluck('voucher.operation_id')->all());

        return $rows->map(fn (ClubGift $g) => ['day' => $g->voucher->voucher_date->toDateString(), 'number' => (string) $g->voucher->number, 'kind' => $g->kindLabel($lang), 'project' => $g->voucher->operation_id === null ? '' : ($names[$g->voucher->operation_id] ?? ''), 'paisa' => (int) $g->voucher->total_paisa])->all();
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
        $year = (int) substr(ClubSettings::today(), 0, 4);

        return collect(range($year, $year - 4))->mapWithKeys(fn (int $y) => [$y => Display::digits((string) $y)])->all();
    }

    private static function label(string $column): string
    {
        return (string) __('club_gifts.report.columns.'.$column);
    }

    /** @param array<int, ?string> $keys @return array<string, string> */
    private static function names(string $by, array $keys): array
    {
        $keys = array_values(array_unique(array_filter($keys, fn ($k) => filled($k))));

        return match ($by) {
            'month' => array_combine($keys, array_map(fn (string $m) => Fmt::month($m), $keys)),
            'kind' => array_combine($keys, array_map(fn (string $k) => (string) __('club_gifts.kinds.'.$k), $keys)),
            'project' => ['' => (string) __('club_gifts.no_project')] + DB::table('community_works')->whereIn('id', $keys)->pluck('name', 'id')->all(),
            default => Account::query()->withoutGlobalScope('business')->whereIn('id', $keys)->get()->mapWithKeys(fn (Account $a) => [(string) $a->getKey() => $a->label()])->all(),
        };
    }
}
