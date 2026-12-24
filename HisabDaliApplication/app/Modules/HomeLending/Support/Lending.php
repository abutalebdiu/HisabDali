<?php

namespace App\Modules\HomeLending\Support;

use App\Models\Business;
use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\HomeSavings\Support\HomeException;
use App\Modules\Instalments\Support\InstalmentBook;
use App\Modules\Ledger\Support\Money;
use App\Modules\Ledger\Support\SystemAccounts;
use App\Modules\Loans\Models\Loan;
use App\Modules\Loans\Support\Loans;
use App\Modules\Loans\Support\LoanSchedule;
use App\Modules\Parties\Models\Party;
use App\Modules\Vouchers\Support\OpeningBalances;
use App\Modules\Vouchers\Support\VoucherAccess;
use App\Modules\Vouchers\Support\Vouchers;
use App\Support\Audit\Audit;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * M52.04 Money lent and borrowed at home. The books are those of the loans
 * (M13.05, App\Modules\Loans): this class only asks Loans in the few words a
 * home needs, finds or adds the person, sets one day of return or a few parts,
 * and writes the one thing Loans does not know, letting somebody off (voucher
 * LW). Interest is not asked here; the page of Loans stays for loans of a bank.
 *
 * For other parts: figures(). Added by hand (batch 32).
 */
final class Lending
{
    public const LENT = 'lent';

    public const BORROWED = 'borrowed';

    /** Which kind of loan it is in Loans. */
    private const KIND = [self::LENT => 'lending', self::BORROWED => 'borrowing'];

    /** Lent money that will not come back, and borrowed money somebody let off. */
    public const WILL_NOT_COME = '5974';

    public const LET_OFF_TO_ME = '4989';

    public static function today(): string
    {
        return CarbonImmutable::now('Asia/Dhaka')->toDateString();
    }

    /** @return Builder loans of a home, both ways */
    public static function query(Business $business): Builder
    {
        return Loan::query()->withoutGlobalScope('business')->where('loans.business_id', $business->getKey())->with('party');
    }

    public static function side(Loan $loan): string
    {
        return $loan->isTaken() ? self::BORROWED : self::LENT;
    }

    /** 5974 for money lent, 4989 for money borrowed. */
    public static function letOffAccount(Loan $loan): string
    {
        return $loan->isTaken() ? self::LET_OFF_TO_ME : self::WILL_NOT_COME;
    }

    /**
     * What is still open on a day (today when null), from the ledger: those whose day has gone by first, then by the day, those without a day last.
     *
     * @return array{lent: list<array{loan: Loan, party: ?Party, left: int, due: ?string, late: bool}>, borrowed: list<array{loan: Loan, party: ?Party, left: int, due: ?string, late: bool}>}
     */
    public static function figures(Business $business, ?string $asOf = null): array
    {
        $day = $asOf ?? self::today();
        $loans = self::query($business)->orderBy('started_on')->orderBy('created_at')->get();
        $left = self::left($business, $loans->pluck('operation_id')->all(), $day);
        $loans = $loans->filter(fn (Loan $l) => ($left[$l->operation_id][$l->accountCode()] ?? 0) * ($l->isTaken() ? -1 : 1) > 0)->values();
        $paid = InstalmentBook::paidOnLoans($loans->filter->hasPlan()->values());
        $out = [self::LENT => [], self::BORROWED => []];

        foreach ($loans as $loan) {
            $due = $loan->hasPlan() ? (LoanSchedule::next($loan, $paid[(string) $loan->operation_id] ?? 0)['due_on'] ?? null) : $loan->due_on?->toDateString();
            $out[self::side($loan)][] = ['loan' => $loan, 'party' => $loan->party, 'left' => abs($left[$loan->operation_id][$loan->accountCode()]), 'due' => $due, 'late' => $due !== null && $due < $day];
        }

        return array_map(fn (array $rows) => collect($rows)->sortBy(fn (array $r) => $r['due'] ?? '9999')->values()->all(), $out);
    }

    /**
     * New money lent or borrowed.
     *
     * @param  array<string, mixed>  $data  side, party_id or new_name with new_mobile, amount_paisa, day, account_id, opening (was there before: no money moves; the sum is what is
     *                                      left of it), back (none, once, parts), return_on, parts, every (weekly, monthly), first_on, words, form_key
     *
     * @throws HomeException|\App\Modules\Loans\Support\LoanException
     */
    public static function add(Business $business, array $data, string $userId): Loan
    {
        return DB::transaction(function () use ($business, $data, $userId) {
            $business = Business::query()->whereKey($business->getKey())->lockForUpdate()->firstOrFail();

            if (filled($data['form_key'] ?? null) && ($old = self::query($business)->where('client_uuid', strtolower((string) $data['form_key']))->first()) !== null) {
                return $old;
            }

            $opening = (bool) ($data['opening'] ?? false);
            $day = (string) $data['day'];
            $amount = (int) $data['amount_paisa'];
            ! $opening && blank($data['account_id'] ?? null) && throw self::no('account', [], 'account_id');
            [$due, $plan] = self::plan($data, $day, $amount);
            $party = self::person($business, $data);

            return Loans::create($business, [
                'loan_kind' => self::KIND[$data['side']], 'party_id' => $party->getKey(), 'started_on' => $day, 'amount_paisa' => $amount, 'account_id' => $data['account_id'] ?? null, 'is_opening' => $opening,
                // What was there before stands in the books at the end of last month, or on its own day when that is later.
                'opening_date' => $opening ? min(self::today(), max($day, OpeningBalances::defaultDate())) : null,
                'due_on' => $due, 'plan' => $plan, 'notes' => $data['words'] ?? null, 'client_uuid' => $data['form_key'] ?? null,
            ], $userId);
        });
    }

    /** Got back, or gave back: all of it or a part. @param array<string, mixed> $data amount_paisa (null = all that is left), day, account_id, words, form_key */
    public static function back(Loan $loan, array $data, string $userId): Voucher
    {
        return DB::transaction(function () use ($loan, $data, $userId) {
            $row = self::lock($loan);

            if (($old = self::sent($row, $data)) !== null) {
                return $old;
            }

            self::open($row, (string) $data['day']);
            $left = Loans::balance($row);
            $amount = $data['amount_paisa'] ?? $left;
            $amount > $left && throw self::no('more', ['left' => Money::show($left)], 'amount');

            return Loans::record($row, 'back', ['voucher_date' => $data['day'], 'principal_paisa' => $amount, 'account_id' => $data['account_id'], 'notes' => $data['words'] ?? null, 'client_uuid' => $data['form_key'] ?? null], $userId);
        });
    }

    /** Another day of return, or none, with a word about it that stays with the loan. */
    public static function newDay(Loan $loan, ?string $day, ?string $words, string $userId): Loan
    {
        return DB::transaction(function () use ($loan, $day, $words, $userId) {
            $row = self::lock($loan);
            self::open($row);
            $day !== null && $day < self::today() && throw self::no('day_gone', [], 'return_on');
            $line = Display::digits(CarbonImmutable::parse(self::today())->format('d-m-Y')).': '.__($day === null ? 'home_lending.noted_none' : 'home_lending.noted', ['date' => $day === null ? '' : Display::date(CarbonImmutable::parse($day))]).(filled($words) ? ' '.$words : '');
            $keep = array_intersect_key($row->getAttributes(), array_flip(['charge_per_instalment_paisa', 'item_id', 'planned_qty', 'planned_qty_entered', 'planned_unit_id', 'agreed_rate']));

            return Loans::updateTerms($row, $keep + [
                'name' => $row->name, 'interest_terms' => $row->interest_terms, 'due_on' => $day, 'notes' => mb_substr(trim($line."\n".$row->notes), 0, 500),
                // The plan counts everything that came back so far, so the one part is what was lent in all.
                'plan' => $day === null ? [] : ['freq' => 'once', 'first_due_on' => $day, 'instalment_paisa' => Loans::balance($row) + Loans::paidTowardPlan($row), 'remind_before_days' => self::remindDays()],
            ], $userId);
        });
    }

    /** Let off all that is left (amount null) or a part of it. @param array<string, mixed> $data amount_paisa, day, words, sure, form_key */
    public static function letOff(Loan $loan, array $data, string $userId): Voucher
    {
        return DB::transaction(function () use ($loan, $data, $userId) {
            $row = self::lock($loan);

            if (($old = self::sent($row, $data)) !== null) {
                return $old;
            }

            self::open($row, (string) $data['day']);
            ($data['sure'] ?? false) || throw self::no('sure', [], 'sure');
            $left = Loans::balance($row);
            $amount = (int) ($data['amount_paisa'] ?? $left);
            ($amount <= 0 || $amount > $left) && throw self::no('more', ['left' => Money::show($left)], 'amount');
            $business = Business::query()->findOrFail($row->business_id);
            $voucher = Vouchers::create($business, 'loan_let_off', ['voucher_date' => $data['day'], 'party_id' => $row->party_id, 'operation_id' => $row->operation_id, 'notes' => $data['words'] ?? null, 'meta' => ['loan_id' => $row->getKey()], 'client_uuid' => $data['form_key'] ?? null], [
                ['line_kind' => VoucherLine::ACCOUNT, 'account_id' => (string) SystemAccounts::ensure($business, self::letOffAccount($row))->getKey(), 'side' => $row->isTaken() ? 'credit' : 'debit', 'amount_paisa' => $amount],
                ['line_kind' => VoucherLine::PAYMENT, 'account_id' => (string) Loans::loanAccount($business, $row->loan_kind)->getKey(), 'party_id' => $row->party_id, 'operation_id' => $row->operation_id, 'amount_paisa' => $amount],
            ], $userId);
            Loans::refreshForOperation((string) $row->operation_id);

            return $voucher;
        });
    }

    /** One entry of a loan is taken back; the first one only when nothing came after it. */
    public static function undo(Loan $loan, Voucher $voucher, string $reason, string $userId): Voucher
    {
        abort_unless((string) $voucher->operation_id === (string) $loan->operation_id, 404);
        VoucherAccess::assertMayTakeBack();

        return DB::transaction(function () use ($loan, $voucher, $reason, $userId) {
            $row = self::lock($loan);

            // LoanKeeper settles the loan or opens it again.
            return $voucher->voucher_type === 'loan_let_off' ? Vouchers::reverse($voucher, $reason, $userId) : Loans::reverse($row, $voucher, $reason, $userId);
        });
    }

    /** The first entry was undone: it never was. */
    public static function wasMistake(Loan $loan): bool
    {
        return $loan->firstVoucher !== null && ! $loan->firstVoucher->isPosted();
    }

    // ------------------------------------------------------------------ steps

    private static function remindDays(): int
    {
        return (int) config('hisabdali.home_lending.remind_before_days', 3);
    }

    /** @return array{0: ?string, 1: array<string, mixed>} the last day, and the plan as Loans wants it */
    private static function plan(array $data, string $day, int $amount): array
    {
        $how = (string) ($data['back'] ?? 'none');

        if ($how === 'none') {
            return [null, []];
        }

        if ($how === 'once') {
            $on = (string) ($data['return_on'] ?? '');
            $on < $day && throw self::no('return_on', [], 'return_on');

            return [$on, ['freq' => 'once', 'first_due_on' => $on, 'instalment_paisa' => $amount, 'remind_before_days' => self::remindDays()]];
        }

        [$first, $n, $every] = [(string) ($data['first_on'] ?? ''), (int) ($data['parts'] ?? 0), (string) ($data['every'] ?? 'monthly')];
        $first < $day && throw self::no('return_on', [], 'first_on');
        $start = CarbonImmutable::parse($first);
        $last = $every === 'weekly' ? $start->addWeeks($n - 1) : $start->addMonthsNoOverflow($n - 1);

        // Whole taka, so that the last part is the small one.
        return [$last->toDateString(), ['freq' => $every, 'count' => $n, 'first_due_on' => $first, 'instalment_paisa' => intdiv($amount + $n * 100 - 1, $n * 100) * 100, 'remind_before_days' => self::remindDays()]];
    }

    /** Somebody of the list, or a new person written on the spot; a mobile that is there already is that person. */
    private static function person(Business $business, array $data): Party
    {
        $all = Party::query()->withoutGlobalScope('business')->where('business_id', $business->getKey());

        if (filled($data['party_id'] ?? null)) {
            return (clone $all)->whereKey($data['party_id'])->first() ?? throw self::no('person', [], 'party_id');
        }

        $name = trim((string) ($data['new_name'] ?? ''));
        $name === '' && throw self::no('person', [], 'party_id');
        $mobile = filled($data['new_mobile'] ?? null) ? (string) $data['new_mobile'] : null;

        if ($mobile !== null && ($known = (clone $all)->where('mobile', $mobile)->first()) !== null) {
            mb_strtolower($known->name) === mb_strtolower($name) || throw self::no('mobile', ['name' => $known->name], 'new_mobile');

            return $known;
        }

        $party = new Party(['name' => $name, 'mobile' => $mobile]);
        $party->business_id = $business->getKey();
        $party->save();
        Audit::record('core.party.party.created', $party, summary: __('home_lending.audit.person', [], 'bn'), business: $business);

        return $party;
    }

    private static function lock(Loan $loan): Loan
    {
        return Loan::query()->withoutGlobalScope('business')->whereKey($loan->getKey())->lockForUpdate()->firstOrFail();
    }

    private static function open(Loan $row, ?string $day = null): void
    {
        $row->isSettled() && throw self::no('settled');
        $first = ($row->opening_date ?? $row->started_on)->toDateString();
        $day !== null && $day < $first && throw self::no('before', ['date' => Display::date(CarbonImmutable::parse($first))], 'day');
    }

    private static function sent(Loan $row, array $data): ?Voucher
    {
        return blank($data['form_key'] ?? null) ? null
            : Voucher::query()->withoutGlobalScope('business')->where('business_id', $row->business_id)->where('client_uuid', strtolower((string) $data['form_key']))->first();
    }

    /** Debit less credit by operation and account. @param list<string> $operations @return array<string, array<string, int>> */
    private static function left(Business $business, array $operations, string $day): array
    {
        $out = [];

        foreach (DB::table('ledger_lines as l')->join('accounts as a', 'a.id', '=', 'l.account_id')->where('l.business_id', $business->getKey())->whereIn('l.operation_id', $operations)->where('l.entry_date', '<=', $day)
            ->whereIn('a.code', ['1120', '2100', '2110'])->groupBy('l.operation_id', 'a.code')->selectRaw('l.operation_id, a.code, sum(l.debit - l.credit) as paisa')->get() as $row) {
            $out[(string) $row->operation_id][(string) $row->code] = (int) $row->paisa;
        }

        return $out;
    }

    /** @param array<string, string|int> $values */
    private static function no(string $reason, array $values = [], string $field = 'form'): HomeException
    {
        return new HomeException($reason, $values, $field, 'home_lending');
    }
}
