<?php

namespace App\Modules\BrickDadons\Support;

use App\Models\Business;
use App\Models\User;
use App\Modules\CoreReports\Support\Fmt;
use App\Modules\Ledger\Support\Money;
use App\Modules\Reports\Support\ReportExport;
use App\Modules\Reports\Support\ReportPeriod;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/** M72.03 Money given ahead by person, season or month: what went out and came back in the period by the day of the voucher, and what was left on its last day. Vouchers that stand only, so the sums are those of the books (1120 of these loans). Reads only. Added by hand (batch 42). */
final class DadonReport
{
    public const REPORT = 'commerce.brick.dadons';

    public const BY = ['person', 'season', 'month'];

    private const MONEY = ['given', 'off', 'back', 'let', 'left'];

    /** @return array{rows: list<array<string, mixed>>, sums: ?array<string, mixed>} */
    public static function report(Business $business, ReportPeriod $period, string $by): array
    {
        [$from, $to] = [$period->from->toDateString(), $period->to->toDateString()];
        $lines = DB::table('brick_dadons as d')->join('loans as n', 'n.id', '=', 'd.loan_id')->join('ledger_lines as l', 'l.operation_id', '=', 'n.operation_id')->join('accounts as a', 'a.id', '=', 'l.account_id')->join('ledger_entries as e', 'e.id', '=', 'l.entry_id')->join('vouchers as v', 'v.id', '=', 'e.voucher_id')
            ->join('parties as p', 'p.id', '=', 'd.party_id')->join('brick_seasons as s', 's.operation_id', '=', 'd.operation_id')
            ->where('d.business_id', $business->getKey())->where('a.code', DadonOffType::LENT)->where('v.status', 'posted')->where('v.voucher_date', '<=', $to)
            ->get(['d.party_id', 'p.name as person', 's.operation_id', 's.name as season', 's.starts_on', 'v.voucher_type', 'v.voucher_date', DB::raw("to_char(v.voucher_date, 'YYYY-MM') as month"), DB::raw('l.debit - l.credit as paisa')])
            ->map(fn (object $l) => $l->voucher_date >= $from ? $l : tap($l, fn (object $o) => $o->old = true));

        if ($by === 'month') {
            $left = (int) $lines->filter(fn (object $l) => isset($l->old))->sum('paisa');
            $rows = $lines->reject(fn (object $l) => isset($l->old))->groupBy('month')->sortKeys()->map(function (Collection $some, string $month) use (&$left) {
                $left += (int) $some->sum('paisa');

                return ['key' => $month, 'name' => Fmt::month($month), 'left' => $left] + self::sums($some);
            })->values()->all();
        } else {
            $rows = $lines->groupBy($by === 'person' ? 'party_id' : 'operation_id')->map(fn (Collection $some, string $key) => ['key' => $by === 'person' ? $some->first()->person : $some->first()->starts_on, 'name' => $by === 'person' ? $some->first()->person : $some->first()->season] + self::sums($some))
                ->filter(fn (array $r) => array_filter(array_intersect_key($r, array_flip(self::MONEY))) !== [])->sortBy('key')->values()->all();
        }

        return ['rows' => $rows, 'sums' => $rows === [] ? null : self::sums($lines)];
    }

    /** @return list<array{key: string, label: string, align?: string, numeric?: bool, money?: bool}> */
    public static function columns(string $by): array
    {
        return [['key' => 'name', 'label' => (string) __('brick_dadons.report.by.'.$by)], ...array_map(fn (string $c) => ['key' => $c, 'label' => (string) __($c === 'left' ? 'brick_dadons.report.left_end' : 'brick_dadons.columns.'.$c), 'numeric' => true, 'align' => 'right', 'money' => true], self::MONEY)];
    }

    /** @param array<string, mixed> $row @return array<string, string> */
    public static function cells(array $row): array
    {
        return ['name' => (string) $row['name']] + array_map(fn ($n) => Money::signed((int) $n), array_intersect_key($row, array_flip(self::MONEY)));
    }

    /** @param array{rows: list<array<string, mixed>>, sums: ?array<string, mixed>} $report */
    public static function respond(Business $business, User $user, array $entry, ReportPeriod $period, string $by, array $report, string $format): Response
    {
        return ReportExport::respond($business, $user, $entry, $period, self::columns($by), array_map(self::cells(...), $report['rows']), $report['sums'] === null ? null : self::cells(['name' => (string) __('reports.total')] + $report['sums']), $format, true, [(string) __('brick_dadons.report.by_word') => (string) __('brick_dadons.report.by.'.$by)]);
    }

    /** @param Collection<int, object> $lines @return array{given: int, off: int, back: int, let: int, left: int} */
    private static function sums(Collection $lines): array
    {
        $now = $lines->reject(fn (object $l) => isset($l->old));
        $of = fn (string $column) => (int) $now->filter(fn (object $l) => DadonBook::column($l->voucher_type) === $column)->sum('paisa');

        return ['given' => $of('given'), 'off' => -$of('off'), 'back' => -$of('back'), 'let' => -$of('let'), 'left' => (int) $lines->sum('paisa')];
    }
}
