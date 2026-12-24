<?php

namespace App\Modules\CoopLoans\Support;

use App\Models\Business;
use App\Modules\CommunityPeople\Models\CommunityPerson;
use App\Modules\CoopLoans\Models\CoopLoan;
use App\Modules\CoopMembers\Support\CoopSettings;
use App\Modules\CoreReports\Support\Fmt;
use App\Modules\Loans\Support\LoanSettings;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * M49.03 Loans of members in a time: what is out, what was expected and has
 * not come, how late, what came and what was let off. The loans out are the
 * account 1120 of these loans on the last day. Added by hand (batch 30).
 */
final class LoanReport
{
    public const KEY = 'community.association.loans';

    public const BUCKETS = ['1_30' => 30, '31_90' => 90, '91_180' => 180, '181_plus' => PHP_INT_MAX];

    /** @return array{columns: list<array<string, mixed>>, rows: list<array<string, string>>, totals: ?array<string, string>, links: list<string>, sums: array<string, int>, buckets: array<string, int>, day: string} */
    public static function of(Business $business, string $from, string $until): array
    {
        $day = min($until, CoopSettings::today());
        $loans = LoanRequests::query($business)->where('coop_loans.status', CoopLoan::PAID)->whereHas('loan', fn ($q) => $q->where('started_on', '<=', $day))->with(['party', 'loan'])->orderBy('number')->get();
        $figures = LoanFigures::of($loans, $day);
        $came = self::came($business, $from, $day);
        $numbers = CommunityPerson::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->whereIn('party_id', $loans->pluck('party_id'))->pluck('number', 'party_id');
        $buckets = array_fill_keys(array_keys(self::BUCKETS), 0);
        $sums = array_fill_keys(['given', 'charge', 'back', 'charge_got', 'left_loan', 'left_charge', 'due', 'given_now', 'let'], 0);
        [$rows, $links] = [[], []];

        foreach ($loans as $loan) {
            $f = $figures[(string) $loan->getKey()];
            $in = $came[(string) $loan->loan->operation_id] ?? ['back' => 0, 'charge' => 0, 'given' => 0, 'let' => 0];

            // Paid back before this time, or undone: nothing to say about it here.
            if ($f['left'] === 0 && array_filter($in) === []) {
                continue;
            }

            foreach ($f['rows'] as $row) {
                $days = $row['left'] > 0 && $row['day'] < $day ? (int) CarbonImmutable::parse($row['day'])->diffInDays($day) : 0;
                $days > 0 && $buckets[array_key_first(array_filter(self::BUCKETS, fn (int $most) => $days <= $most))] += $row['left'];
            }

            $now = ['given' => $loan->amount_paisa, 'charge' => $loan->charge_paisa, 'back' => $in['back'], 'charge_got' => $in['charge'], 'left_loan' => $f['loan_left'], 'left_charge' => $f['charge_left'], 'due' => $f['due']];

            foreach ($now + ['given_now' => $in['given'], 'let' => $in['let']] as $k => $v) {
                $sums[$k] += $v;
            }

            $no = $numbers[(string) $loan->party_id] ?? null;
            $rows[] = ['number' => Display::number($loan->number), 'member' => ($no === null ? '' : Display::number($no).'. ').$loan->party?->name, 'given_on' => Fmt::date($loan->loan->started_on->toDateString()), 'late_days' => $f['late_days'] > 0 ? Fmt::count($f['late_days']) : ''] + array_map(Fmt::money(...), $now);
            $links[] = route('panel.coop_loans.show', $loan);
        }

        $column = fn (string $k) => ['key' => $k, 'label' => (string) __('coop_loans.columns.'.$k)];
        $money = ['given', 'charge', 'back', 'charge_got', 'left_loan', 'left_charge', 'due'];

        return [
            'columns' => [...array_map($column, ['number', 'member', 'given_on']), ...array_map(fn (string $k) => $column($k) + ['money' => true, 'align' => 'right'], $money), $column('late_days') + ['align' => 'right']],
            'rows' => $rows, 'totals' => $rows === [] ? null : ['number' => (string) __('reports.total')] + array_map(Fmt::money(...), array_intersect_key($sums, array_flip($money))), 'links' => $links, 'sums' => $sums, 'buckets' => $buckets, 'day' => $day,
        ];
    }

    /** What moved on each loan in a time, by operation, with what was undone taken off. @return array<string, array{back: int, charge: int, given: int, let: int}> */
    private static function came(Business $business, string $from, string $until): array
    {
        $rows = DB::table('ledger_lines as l')->join('accounts as a', 'a.id', '=', 'l.account_id')->join('ledger_entries as e', 'e.id', '=', 'l.entry_id')->join('vouchers as v', 'v.id', '=', 'e.voucher_id')->join('loans as n', 'n.operation_id', '=', 'l.operation_id')
            ->where('l.business_id', $business->getKey())->whereNotNull('n.charge_account')->whereBetween('l.entry_date', [$from, $until])->whereIn('a.code', [LoanSettings::accountCode('lending'), LoanFigures::CHARGE])
            ->groupBy('l.operation_id', 'a.code', 'v.voucher_type')->selectRaw('l.operation_id, a.code, v.voucher_type, SUM(l.credit) - SUM(l.debit) AS n')->get();
        $out = [];

        foreach ($rows as $row) {
            $out[$row->operation_id] ??= ['back' => 0, 'charge' => 0, 'given' => 0, 'let' => 0];
            $key = match (true) {
                $row->code === LoanFigures::CHARGE => 'charge', $row->voucher_type === 'loan_given' => 'given', $row->voucher_type === 'coop_loan_let' => 'let', default => 'back'
            };
            $out[$row->operation_id][$key] += $key === 'given' ? -(int) $row->n : (int) $row->n;
        }

        return $out;
    }
}
