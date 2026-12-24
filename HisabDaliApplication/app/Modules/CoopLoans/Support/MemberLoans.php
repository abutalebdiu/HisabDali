<?php

namespace App\Modules\CoopLoans\Support;

use App\Models\Business;
use App\Models\JournalEntry;
use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\CoopLoans\Models\CoopLoan;
use App\Modules\CoopLoans\Models\CoopLoanLet;
use App\Modules\CoopLoans\Support\Types\CoopLoanLetType;
use App\Modules\CoopMembers\Support\CoopException;
use App\Modules\CoopMembers\Support\CoopSettings;
use App\Modules\CoopMembers\Support\Members;
use App\Modules\Ledger\Support\Money;
use App\Modules\Ledger\Support\SystemAccounts;
use App\Modules\Loans\Models\Loan;
use App\Modules\Loans\Support\Loans;
use App\Modules\Loans\Support\LoanSettings;
use App\Modules\Parties\Models\Party;
use App\Modules\Vouchers\Support\Vouchers;
use App\Support\Audit\Audit;
use App\Support\Display;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Ramsey\Uuid\Uuid;

/**
 * M49.03 The money of a member's loan. Paying out makes a loan of M13.05
 * through Loans::create (kind lending, with its plan of instalments) and
 * needs LoanGate to be open, asked inside the transaction. Money that comes
 * back never asks: also a society that was shut has to be paid.
 *
 *     $loan = MemberLoans::payOut($asked, ['day' => …, 'account_id' => …, 'first_due_on' => …, 'form_key' => …], $userId);
 *     MemberLoans::take($loan, ['day' => …, 'account_id' => …, 'paisa' => 55000, 'form_key' => …], $userId);
 *
 * What comes is shared between loan (1120) and service charge (4976) in the
 * proportion in which both are still open, so the last taka closes both. The
 * charge is income only when it comes. Lock order: the society
 * (Members::lock), the row of coop_loans, then what Loans locks. Added by
 * hand (batch 30).
 */
final class MemberLoans
{
    // ------------------------------------------------------------- reading

    /** What a member still owes on loans of the society, principal and charge together (paisa). */
    public static function owed(Party $party): int
    {
        return self::principal($party) + array_sum(array_column(LoanFigures::of(self::open($party)), 'charge_left'));
    }

    /** Loans alone, from the books: also those written in M13.05 before, less what is written as paid too much. */
    public static function principal(Party $party): int
    {
        return max(0, self::books((string) $party->business_id)->where('a.code', LoanSettings::accountCode('lending'))->where('l.party_id', $party->getKey())->selectRaw('COALESCE(SUM(l.debit), 0) - COALESCE(SUM(l.credit), 0) AS n')->value('n'));
    }

    /** Loans given here that are not paid back, the oldest first. @return Collection<int, CoopLoan> */
    public static function open(Party $party): Collection
    {
        return self::running((string) $party->business_id)->where('coop_loans.party_id', $party->getKey())->get();
    }

    /** All loans of a society that are not paid back, the oldest first. */
    public static function running(string $businessId): Builder
    {
        return CoopLoan::query()->withoutGlobalScope('business')->where('coop_loans.business_id', $businessId)->where('coop_loans.status', CoopLoan::PAID)
            ->whereHas('loan', fn ($q) => $q->where('status', Loan::ACTIVE))->with(['loan', 'party'])->orderBy('number');
    }

    /**
     * Entries for the passbook, oldest first: day, words, out (given), in
     * (paid back or let off, loan and charge together), principal, charge,
     * balance (left of the loans alone after it), voucher_id, number. What was
     * taken back on a later day has a line of its own the other way. With
     * $operationId only of that loan.
     *
     * @return Collection<int, object{day: string, words: string, out: int, in: int, principal: int, charge: int, balance: int, voucher_id: ?string, number: string}>
     */
    public static function lines(Party $party, string $from, string $until, ?string $operationId = null): Collection
    {
        $given = LoanSettings::accountCode('lending');
        $income = [LoanFigures::CHARGE, (string) LoanSettings::get('interest_income_account')];
        $base = fn () => self::books((string) $party->business_id)->where('l.party_id', $party->getKey())->when($operationId !== null, fn ($q) => $q->where('l.operation_id', $operationId));
        $balance = (int) $base()->where('a.code', $given)->where('l.entry_date', '<', $from)->selectRaw('COALESCE(SUM(l.debit), 0) - COALESCE(SUM(l.credit), 0) AS n')->value('n');

        // Written and taken back on the same day: neither is shown, as in the savings.
        return $base()->join('ledger_entries as e', 'e.id', '=', 'l.entry_id')->leftJoin('vouchers as v', 'v.id', '=', 'e.voucher_id')->leftJoin('loans as n', 'n.operation_id', '=', 'l.operation_id')
            ->leftJoin('ledger_entries as r', fn ($j) => $j->on('r.reverses_entry_id', '=', 'e.id')->on('r.entry_date', '=', 'e.entry_date'))
            ->leftJoin('ledger_entries as o', fn ($j) => $j->on('o.id', '=', 'e.reverses_entry_id')->on('o.entry_date', '=', 'e.entry_date'))
            ->whereNull('r.id')->whereNull('o.id')
            ->whereBetween('l.entry_date', [$from, $until])->where(fn ($q) => $q->where('a.code', $given)->orWhere(fn ($w) => $w->whereIn('a.code', $income)->whereNotNull('n.id')))
            ->orderBy('l.entry_date')->orderBy('e.posted_at')->orderBy('e.id')->orderBy('l.line_no')
            ->get(['l.entry_id', 'l.entry_date', 'l.debit', 'l.credit', 'a.code', 'e.entry_kind', 'e.voucher_id', 'v.voucher_type', 'v.number', 'n.code as loan_code'])
            ->groupBy('entry_id')->map(function (Collection $rows) use (&$balance, $given) {
                $first = $rows->first();
                $loan = (int) $rows->where('code', $given)->sum(fn ($r) => (int) $r->debit - (int) $r->credit);
                $charge = (int) $rows->where('code', '!=', $given)->sum(fn ($r) => (int) $r->credit - (int) $r->debit);
                $balance += $loan;
                $kind = match (true) {
                    $first->entry_kind === JournalEntry::REVERSAL => 'back',
                    in_array($first->voucher_type, ['loan_given', 'loan_collected', 'coop_loan_let', 'opening_balance'], true) => $first->voucher_type,
                    default => 'other',
                };

                return (object) [
                    'day' => substr((string) $first->entry_date, 0, 10), 'words' => (string) __('coop_loans.line.'.$kind, ['code' => Display::digits((string) $first->loan_code)]),
                    'out' => max(0, $loan - $charge), 'in' => max(0, $charge - $loan), 'principal' => $loan, 'charge' => $charge, 'balance' => $balance, 'voucher_id' => $first->voucher_id === null ? null : (string) $first->voucher_id, 'number' => Display::digits((string) $first->number),
                ];
            })->values();
    }

    /**
     * What is due on a day, for a sheet of the day's collecting: by loan id.
     *
     * @return array<string, array{loan: CoopLoan, party_id: string, due: int, late: int, left: int, late_days: int, next: ?array<string, mixed>}>
     */
    public static function dueOn(Business $business, ?string $day = null, bool $all = false): array
    {
        $loans = self::running((string) $business->getKey())->get()->keyBy(fn (CoopLoan $l) => (string) $l->getKey());
        $out = [];

        foreach (LoanFigures::of($loans, $day) as $id => $f) {
            if ($f['left'] > 0 && ($all || $f['due'] > 0)) {
                $out[$id] = ['loan' => $loans[$id], 'party_id' => (string) $loans[$id]->party_id] + array_intersect_key($f, array_flip(['due', 'late', 'left', 'late_days', 'next']));
            }
        }

        return $out;
    }

    // ------------------------------------------------------------- writing

    /**
     * Hand the money over: the loan begins.
     *
     * @param  array{day: string, account_id: string, first_due_on: string, note?: ?string, form_key?: ?string}  $form
     *
     * @throws CoopException
     */
    public static function payOut(CoopLoan $loan, array $form, string $userId): CoopLoan
    {
        return self::locked($loan, function (CoopLoan $loan, Business $business) use ($form, $userId) {
            if ($loan->status === CoopLoan::PAID && filled($form['form_key'] ?? null) && $loan->pay_key === $form['form_key']) {
                return $loan;
            }

            LoanGate::assertOpen($business);
            $loan->status === CoopLoan::APPROVED || throw self::no('state', ['state' => (string) __('coop_loans.status.'.$loan->status)], 'coop');
            Members::isActive($loan->party) || throw self::no('not_member', ['name' => (string) $loan->party->name], 'coop');
            [$day, $first] = [(string) $form['day'], (string) $form['first_due_on']];
            $day <= CoopSettings::today() || throw self::no('future', [], 'day');
            $day >= $loan->decided_on->toDateString() || throw self::no('before_yes', ['day' => Display::date($loan->decided_on)], 'day');
            $first >= $day || throw self::no('first_due', [], 'first_due_on');
            LoanCheck::assertWithin($business, $loan);
            $terms = LoanTerms::of($loan);
            SystemAccounts::ensure($business, LoanFigures::CHARGE);

            $made = Loans::create($business, [
                'loan_kind' => 'lending', 'party_id' => $loan->party_id, 'started_on' => $day, 'amount_paisa' => $loan->amount_paisa, 'account_id' => $form['account_id'], 'charge_account' => LoanFigures::CHARGE,
                'name' => $loan->numberLabel('bn'), 'interest_terms' => $loan->charge_paisa > 0 ? __('coop_loans.charge_words', ['sum' => Money::show($loan->charge_paisa)], 'bn') : null, 'notes' => $form['note'] ?? null,
                'client_uuid' => $form['form_key'] ?? null,
                'plan' => ['freq' => $loan->freq, 'instalment_paisa' => $terms['each'], 'first_due_on' => $first, 'count' => $loan->count, 'remind_before_days' => 0],
            ], $userId);

            $loan->forceFill(['status' => CoopLoan::PAID, 'loan_id' => $made->getKey(), 'pay_key' => $form['form_key'] ?? null])->save();
            $loan->setRelation('loan', $made);
            self::log('paid', $loan);

            return $loan;
        });
    }

    /**
     * Money that comes back. let_charge: what is let off of the service
     * charge because everything is paid now; only then.
     *
     * @param  array{day: string, account_id: string, paisa: int, note?: ?string, form_key?: ?string, let_charge?: int, reason?: ?string}  $form
     *
     * @throws CoopException
     */
    public static function take(CoopLoan $loan, array $form, string $userId): Voucher
    {
        return self::locked($loan, function (CoopLoan $loan, Business $business) use ($form, $userId) {
            $key = $form['form_key'] ?? null;

            if (filled($key) && ($done = Voucher::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('client_uuid', strtolower($key))->first()) !== null) {
                return $done;
            }

            $f = self::standing($loan, (string) $form['day']);
            $paisa = (int) $form['paisa'];
            $let = max(0, (int) ($form['let_charge'] ?? 0));
            $paisa > 0 || throw self::no('sum', [], 'sum');
            $let <= $f['charge_left'] || throw self::no('let_charge_more', ['sum' => Money::show($f['charge_left'])], 'let_charge');
            $charge = $f['charge_left'] - $let;
            $left = $f['loan_left'] + $charge;
            $paisa <= $left || throw self::no('more', ['sum' => Money::show($left)], 'sum');
            $let === 0 || $paisa === $left || throw self::no('let_not_all', ['sum' => Money::show($left)], 'sum');
            $let === 0 || filled($form['reason'] ?? null) || throw self::no('reason', [], 'reason');
            $principal = $paisa === $left ? $f['loan_left'] : intdiv($paisa * $f['loan_left'], $left);

            $voucher = Loans::record($loan->loan, 'back', [
                'member_loan' => true, 'voucher_date' => $form['day'], 'account_id' => $form['account_id'], 'principal_paisa' => $principal, 'interest_paisa' => $paisa - $principal, 'notes' => $form['note'] ?? null, 'client_uuid' => $key,
            ], $userId);

            if ($let > 0) {
                self::write($loan, CoopLoanLet::CHARGE, $let, $form, $voucher, $userId);
            }

            return $voucher;
        });
    }

    /**
     * Many instalments in one press: one voucher each, all or none. A form sent twice does it once.
     *
     * @param  array<string, int>  $sums  coop_loans id => paisa
     * @param  array{day: string, account_id: string, form_key: string}  $form
     * @return list<Voucher>
     *
     * @throws CoopException field sums.<id>
     */
    public static function takeMany(Business $business, array $sums, array $form, string $userId): array
    {
        return DB::transaction(function () use ($business, $sums, $form, $userId) {
            Members::lock($business);
            $loans = CoopLoan::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->whereIn('id', array_keys($sums))->orderBy('number')->get();
            $out = [];

            foreach ($loans as $loan) {
                $id = (string) $loan->getKey();

                if ($sums[$id] <= 0) {
                    continue;
                }

                try {
                    $out[] = self::take($loan, ['paisa' => $sums[$id], 'form_key' => Uuid::uuid5($form['form_key'], $id)->toString()] + $form, $userId);
                } catch (CoopException $e) {
                    throw new CoopException($e->reason, $e->values, $e->field === 'sum' ? 'sums.'.$id : $e->field, $e->words);
                }
            }

            $out !== [] || throw self::no('nothing', [], 'coop');

            return $out;
        });
    }

    /**
     * What a member need not pay any more, of the charge or of the loan
     * itself. The loan is written off to 5950; the charge was never in the books.
     *
     * @param  array{day: string, charge: int, loan: int, reason: string, form_key?: ?string}  $form
     *
     * @throws CoopException
     */
    public static function letOff(CoopLoan $loan, array $form, string $userId): CoopLoan
    {
        return self::locked($loan, function (CoopLoan $loan, Business $business) use ($form, $userId) {
            if (filled($form['form_key'] ?? null) && CoopLoanLet::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('form_key', $form['form_key'])->exists()) {
                return $loan;
            }

            $f = self::standing($loan, (string) $form['day']);
            [$charge, $sum] = [max(0, (int) $form['charge']), max(0, (int) $form['loan'])];
            $charge + $sum > 0 || throw self::no('sum', [], 'charge');
            filled($form['reason'] ?? null) || throw self::no('reason', [], 'reason');
            $charge <= $f['charge_left'] || throw self::no('let_charge_more', ['sum' => Money::show($f['charge_left'])], 'charge');
            $sum <= $f['loan_left'] || throw self::no('let_more', [], 'loan');
            // The loan closes when nothing is left of it, and then no charge can be taken any more.
            $sum < $f['loan_left'] || $charge === $f['charge_left'] || throw self::no('let_charge_too', ['sum' => Money::show($f['charge_left'])], 'charge');

            if ($charge > 0) {
                self::write($loan, CoopLoanLet::CHARGE, $charge, $form, null, $userId);
            }

            if ($sum > 0) {
                $account = SystemAccounts::ensure($business, CoopLoanLetType::COST);
                $voucher = Vouchers::create($business, 'coop_loan_let', [
                    'voucher_date' => $form['day'], 'party_id' => $loan->party_id, 'operation_id' => $loan->loan->operation_id, 'notes' => $form['reason'], 'meta' => ['loan_id' => $loan->loan_id],
                ], [
                    ['line_kind' => VoucherLine::ACCOUNT, 'account_id' => $account->getKey(), 'amount_paisa' => $sum],
                    ['line_kind' => VoucherLine::PAYMENT, 'account_id' => Loans::loanAccount($business, $loan->loan->loan_kind)->getKey(), 'amount_paisa' => $sum, 'party_id' => $loan->party_id, 'operation_id' => $loan->loan->operation_id],
                ], $userId);
                self::write($loan, CoopLoanLet::LOAN, $sum, $form, $voucher, $userId);
                Loans::refreshForOperation((string) $loan->loan->operation_id);
            }

            self::log('let', $loan);

            return $loan;
        });
    }

    /** Take back one entry: an instalment, what was let off, or, when nothing came after it, the paying out itself. @throws CoopException */
    public static function undo(CoopLoan $loan, Voucher $voucher, string $reason, string $userId): void
    {
        self::locked($loan, function (CoopLoan $loan) use ($voucher, $reason, $userId) {
            $loan->loan !== null && $voucher->operation_id === $loan->loan->operation_id || throw self::no('not_here', [], 'reason');

            if ($voucher->voucher_type === 'coop_loan_let') {
                Vouchers::reverse($voucher, $reason, $userId);
            } else {
                Loans::reverse($loan->loan, $voucher, $reason, $userId);
            }

            self::log('undone', $loan);
        });
    }

    /** Charge that was let off by itself is asked for again. @throws CoopException */
    public static function undoLet(CoopLoanLet $let, string $reason, string $userId): void
    {
        $loan = CoopLoan::query()->withoutGlobalScope('business')->findOrFail($let->coop_loan_id);
        self::locked($loan, function (CoopLoan $loan) use ($let, $reason, $userId) {
            $row = CoopLoanLet::query()->withoutGlobalScope('business')->lockForUpdate()->findOrFail($let->getKey());
            $row->voucher_id === null && $row->undone_at === null || throw self::no('not_here', [], 'reason');
            $loan->loan->isSettled() && throw self::no('let_settled', [], 'reason');
            trim($reason) !== '' || throw self::no('reason', [], 'reason');
            $row->forceFill(['undone_at' => now(), 'undone_by' => $userId, 'undo_reason' => trim($reason)])->save();
            self::log('undone', $loan);
        });
    }

    /** The owner's account is deleted and the society closed with it: words about people go, the sums stay in the books. Called by AccountDeletion. */
    public static function forget(string $userId): void
    {
        $closed = DB::table('businesses')->where('owner_id', $userId)->where('status', 'closed')->select('id');
        DB::table('coop_loans')->whereIn('business_id', clone $closed)->update(['purpose' => null, 'note' => null, 'decision_words' => null]);
        DB::table('coop_loan_lets')->whereIn('business_id', clone $closed)->update(['reason' => '-', 'undo_reason' => null]);
        DB::table('coop_loan_guarantors')->whereIn('business_id', clone $closed)->delete();
    }

    // ------------------------------------------------------------- helpers

    /** @return array<string, mixed> how the loan stands, refused when no money can come on it any more */
    private static function standing(CoopLoan $loan, string $day): array
    {
        $loan->status === CoopLoan::PAID && $loan->loan !== null || throw self::no('state', ['state' => (string) __('coop_loans.status.'.$loan->status)], 'coop');
        $day <= CoopSettings::today() || throw self::no('future', [], 'day');
        $day >= $loan->loan->started_on->toDateString() || throw self::no('before_given', ['day' => Display::date($loan->loan->started_on)], 'day');
        $f = LoanFigures::one($loan);
        $f['left'] > 0 || throw self::no($f['undone'] ? 'undone' : 'settled', [], 'coop');

        return $f;
    }

    /** @param array<string, mixed> $form */
    private static function write(CoopLoan $loan, string $kind, int $paisa, array $form, ?Voucher $voucher, string $userId): void
    {
        (new CoopLoanLet)->forceFill(['business_id' => $loan->business_id, 'coop_loan_id' => $loan->getKey(), 'kind' => $kind, 'day' => $form['day'], 'paisa' => $paisa, 'reason' => mb_substr(trim((string) $form['reason']), 0, 200), 'voucher_id' => $voucher?->getKey(), 'form_key' => $form['form_key'] ?? null, 'created_by' => $userId])->save();
    }

    /** @template T @param Closure(CoopLoan, Business): T $do @return T */
    private static function locked(CoopLoan $loan, Closure $do): mixed
    {
        return DB::transaction(function () use ($loan, $do) {
            $business = Business::query()->findOrFail($loan->business_id);
            Members::lock($business);

            return $do(LoanRequests::query($business)->with(['party', 'loan'])->lockForUpdate()->findOrFail($loan->getKey()), $business);
        });
    }

    private static function books(string $businessId): \Illuminate\Database\Query\Builder
    {
        return DB::table('ledger_lines as l')->join('accounts as a', 'a.id', '=', 'l.account_id')->where('l.business_id', $businessId);
    }

    private static function log(string $what, CoopLoan $loan): void
    {
        Audit::record('community.association.loan.'.$what, $loan, summary: __('coop_loans.audit.'.$what, ['number' => $loan->numberLabel('bn')], 'bn'), business: $loan->business_id);
    }

    /** @param array<string, string> $values */
    private static function no(string $reason, array $values, string $field): CoopException
    {
        return new CoopException($reason, $values, $field, 'coop_loans');
    }
}
