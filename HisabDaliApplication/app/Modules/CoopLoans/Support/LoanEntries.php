<?php

namespace App\Modules\CoopLoans\Support;

use App\Models\Voucher;
use App\Modules\CoopLoans\Models\CoopLoan;
use App\Modules\CoopLoans\Models\CoopLoanLet;
use App\Modules\Ledger\Support\Money;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/** M49.03 What was written on one loan, and which of it can be undone. Added by hand (batch 30). */
final class LoanEntries
{
    /** Money and what was let off, oldest first: the lines of the passbook with those of the charge that has no voucher. @return Collection<int, object> */
    public static function of(CoopLoan $loan): Collection
    {
        $money = MemberLoans::lines($loan->party, '2000-01-01', '9999-12-31', (string) $loan->loan->operation_id);
        $lets = self::lets($loan)->map(fn (CoopLoanLet $l) => (object) ['day' => $l->day->toDateString(), 'words' => (string) __('coop_loans.show.let_charge_line').': '.$l->reason, 'out' => 0, 'in' => 0, 'principal' => 0, 'charge' => 0, 'balance' => null, 'voucher_id' => null, 'number' => '', 'off' => $l->paisa]);

        return $money->concat($lets)->sortBy('day', SORT_STRING)->values();
    }

    /** What is let off of the charge and still stands. @return Collection<int, CoopLoanLet> */
    public static function lets(CoopLoan $loan): Collection
    {
        return CoopLoanLet::query()->withoutGlobalScope('business')->where('coop_loan_id', $loan->getKey())->where('kind', CoopLoanLet::CHARGE)->standing()->orderBy('day')->orderBy('created_at')->get();
    }

    /** "v:<voucher>" or "l:<let off>" => words, the newest first. The paying out only when nothing came after it. @param Collection<int, object> $entries @param array<string, mixed>|null $figures @return array<string, string> */
    public static function undoable(CoopLoan $loan, Collection $entries, ?array $figures): array
    {
        if ($figures === null || $figures['undone']) {
            return [];
        }

        $day = fn (string $d) => Display::date(CarbonImmutable::parse($d));
        $vouchers = Voucher::query()->withoutGlobalScope('business')->where('business_id', $loan->business_id)->where('operation_id', $loan->loan->operation_id)->where('status', Voucher::POSTED)->orderByDesc('voucher_date')->orderByDesc('created_at')->get();
        $later = $vouchers->reject(fn (Voucher $v) => $v->getKey() === $loan->loan->first_voucher_id);
        $out = [];

        foreach ($later->isEmpty() ? $vouchers : $later as $voucher) {
            $out['v:'.$voucher->getKey()] = $day($voucher->voucher_date->toDateString()).', '.__('coop_loans.line.'.$voucher->voucher_type, ['code' => Display::digits((string) $voucher->number)]).', '.Money::show((int) $voucher->total_paisa);
        }

        foreach ($figures['left'] > 0 ? self::lets($loan)->whereNull('voucher_id')->reverse() : [] as $let) {
            $out['l:'.$let->getKey()] = $day($let->day->toDateString()).', '.__('coop_loans.show.let_charge_line').', '.Money::show($let->paisa);
        }

        return $out;
    }
}
