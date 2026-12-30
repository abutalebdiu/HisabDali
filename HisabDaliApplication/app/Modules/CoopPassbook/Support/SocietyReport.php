<?php

namespace App\Modules\CoopPassbook\Support;

use App\Models\Business;
use App\Models\JournalEntry;
use App\Modules\CommunityPeople\Support\People;
use App\Modules\CoopLoans\Support\LoanFigures;
use App\Modules\CoopMembers\Support\CoopBooks;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * M49.04 The society month by month: members, savings, shares, loans out,
 * fees, fines, service charge, costs and money in hand. All sums from the
 * ledger; what is held or owed is as it stood at the end of the month (or of
 * the period). Added by hand (batch 30).
 */
final class SocietyReport
{
    /** Added up over the months; the others are as they stand at the end. */
    public const MOVED = ['saving_in', 'saving_out', 'fee', 'fine', 'charge', 'other_income', 'cost', 'loan_given', 'loan_back'];

    public const HELD = ['members', 'saving', 'share', 'loan', 'money'];

    /** @return list<array<string, int|string>> one for each month, key and label of the month beside the sums (paisa) */
    public static function months(Business $business, string $from, string $until): array
    {
        $id = (string) $business->getKey();
        $loan = Passbook::loanCode();
        // What was taken back lowers what it was written as: an undone deposit is no money paid back.
        $side = fn (string $side, string $other) => "coalesce(sum(case when e.entry_kind = '".JournalEntry::REVERSAL."' then -l.{$other} else l.{$side} end) filter (where a.code = ?), 0)";
        $moved = DB::table('ledger_lines as l')->join('accounts as a', 'a.id', '=', 'l.account_id')->join('ledger_entries as e', 'e.id', '=', 'l.entry_id')->where('l.business_id', $id)->whereBetween('l.entry_date', [$from, $until])->whereRaw('coalesce(l.is_closing, false) = false')
            ->groupByRaw("to_char(l.entry_date, 'YYYY-MM')")->selectRaw("to_char(l.entry_date, 'YYYY-MM') as month,
                {$side('credit', 'debit')} as saving_in, {$side('debit', 'credit')} as saving_out,
                coalesce(sum(l.credit - l.debit) filter (where a.code = ?), 0) as fee, coalesce(sum(l.credit - l.debit) filter (where a.code = ?), 0) as fine, coalesce(sum(l.credit - l.debit) filter (where a.code = ?), 0) as charge,
                coalesce(sum(l.credit - l.debit) filter (where a.account_type = 'income' and a.code not in (?, ?, ?)), 0) as other_income, coalesce(sum(l.debit - l.credit) filter (where a.account_type = 'expense'), 0) as cost,
                {$side('debit', 'credit')} as loan_given, {$side('credit', 'debit')} as loan_back",
                [CoopBooks::SAVINGS, CoopBooks::SAVINGS, CoopBooks::FEES, CoopBooks::FINES, LoanFigures::CHARGE, CoopBooks::FEES, CoopBooks::FINES, LoanFigures::CHARGE, $loan, $loan])->get()->keyBy('month');
        $out = [];

        for ($m = CarbonImmutable::parse($from)->startOfMonth(); $m->toDateString() <= $until; $m = $m->addMonth()) {
            $key = $m->format('Y-m');
            $row = $moved->get($key);
            $out[] = ['key' => $key, 'label' => Carbon::parse($key.'-01')->locale(app()->getLocale())->translatedFormat('F Y')] + array_combine(self::MOVED, array_map(fn (string $k) => (int) ($row->{$k} ?? 0), self::MOVED)) + self::held($business, min($until, $m->endOfMonth()->toDateString()));
        }

        return $out;
    }

    /** What stood on a day: members, and in paisa savings, shares, loans out (without their charge) and money in hand. @return array{members: int, saving: int, share: int, loan: int, money: int} */
    public static function held(Business $business, string $day): array
    {
        $id = (string) $business->getKey();
        $row = DB::table('ledger_lines as l')->join('accounts as a', 'a.id', '=', 'l.account_id')->where('l.business_id', $id)->where('l.entry_date', '<=', $day)
            ->selectRaw('coalesce(sum(l.credit - l.debit) filter (where a.code = ?), 0) as saving, coalesce(sum(l.credit - l.debit) filter (where a.code = ?), 0) as share, coalesce(sum(l.debit - l.credit) filter (where a.code = ?), 0) as loan, coalesce(sum(l.debit - l.credit) filter (where a.is_payment_account), 0) as money', [CoopBooks::SAVINGS, CoopBooks::SHARES, Passbook::loanCode()])->first();
        $members = DB::table('party_roles as r')->join('parties as p', 'p.id', '=', 'r.party_id')->leftJoin('community_people as c', 'c.party_id', '=', 'p.id')->where('p.business_id', $id)->where('r.role_key', People::MEMBER)
            ->whereRaw("coalesce(c.member_since, (r.created_at at time zone 'UTC' at time zone 'Asia/Dhaka')::date) <= ?", [$day])->where(fn ($q) => $q->whereNull('c.member_until')->orWhere('c.member_until', '>', $day))
            ->where(fn ($q) => $q->whereNull('r.archived_at')->orWhereNotNull('c.member_until'))->count();

        return ['members' => $members, 'saving' => (int) $row->saving, 'share' => (int) $row->share, 'loan' => (int) $row->loan, 'money' => (int) $row->money];
    }
}
