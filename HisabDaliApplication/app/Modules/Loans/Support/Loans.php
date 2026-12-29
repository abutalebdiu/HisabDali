<?php

namespace App\Modules\Loans\Support;

use App\Models\Account;
use App\Models\Business;
use App\Models\JournalLine;
use App\Models\Operation;
use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\CoopLoans\Support\LoanGate;
use App\Modules\Home\Support\Home;
use App\Modules\Loans\Models\Loan;
use App\Modules\Parties\Models\Party;
use App\Modules\Parties\Models\PartyRole;
use App\Modules\Stock\Support\Num;
use App\Modules\Vouchers\Support\Vouchers;
use App\Support\Audit\Audit;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * M13.05 The loan service (SRS R1 Part 4b M13.05). Added by hand. Every
 * screen (and later the app's sync) goes through here:
 *
 *     $loan = Loans::create($business, ['loan_kind' => 'borrowing', 'party_id' => …, 'started_on' => '2026-12-10',
 *         'amount_paisa' => 3000000, 'fee_paisa' => 30000, 'account_id' => $cashId, 'plan' => [...]], $userId);
 *     Loans::record($loan, 'back', ['voucher_date' => …, 'principal_paisa' => 500000, 'interest_paisa' => 50000, 'account_id' => $cashId]);
 *     Loans::reverse($loan, $voucher, 'ভুল তারিখে কিস্তি লেখা হয়েছিল');
 *     Loans::balance($loan);     // paisa, from ledger_lines (FR-M13.05-05)
 *
 * Money moves only as vouchers (Vouchers::create), the ledger only through
 * Posting (inside the engine). After every voucher or reversal the loan is
 * settled or reopened by its balance (FR-M13.05-09), and its instalments
 * follow what was paid (FR-M13.05-12).
 *
 * Other modules that post on a loan's account with its operation_id (the
 * দাদন set-off line of a sale, M12.01, or of a purchase for a দাদন given)
 * call Loans::refreshForOperation($operationId) in the same transaction.
 */
final class Loans
{
    /** Voucher types this module makes. */
    public const VOUCHER_TYPES = ['loan_received', 'loan_repayment', 'loan_given', 'loan_collected'];

    // ------------------------------------------------------------------ create

    /**
     * Save a new loan: the operation, the loan row, its first voucher (LR,
     * LG, or an opening_balance voucher for a loan from before HisabDali),
     * the party's role and the instalment plan, in one transaction
     * (FR-M13.05-02, -03, -04, -11).
     *
     * @param  array<string, mixed>  $data  loan_kind, party_id, name, started_on, amount_paisa, fee_paisa,
     *                                      account_id, is_opening, opening_date, due_on, interest_terms,
     *                                      charge_per_instalment_paisa, item_id, planned_qty (base, string),
     *                                      planned_qty_entered, planned_unit_id, agreed_rate, notes,
     *                                      plan => [freq, instalment_paisa, first_due_on, count, remind_before_days]
     */
    public static function create(Business $business, array $data, ?string $userId = null, string $origin = 'web'): Loan
    {
        $kind = (string) $data['loan_kind'];
        LoanSettings::kind($kind);
        $amount = (int) $data['amount_paisa'];
        $fee = LoanSettings::isTaken($kind) && empty($data['is_opening']) ? (int) ($data['fee_paisa'] ?? 0) : 0;

        if ($amount <= 0) {
            throw new LoanException('loans.msg.amount_needed', [], 'amount');
        }
        if ($fee >= $amount) {
            throw new LoanException('loans.msg.fee_too_high', [], 'fee');
        }

        return DB::transaction(function () use ($business, $data, $kind, $amount, $fee, $userId, $origin) {
            $party = Party::withoutGlobalScope('business')->where('business_id', $business->getKey())->findOrFail($data['party_id']);
            // Batch 30 (M49.03): an association lends to its members only once its legal check is written down, and then by request and approval.
            LoanSettings::isTaken($kind) || LoanGate::guard($business, $party, ! empty($data['charge_account']) || ! empty($data['is_opening']));
            $loanAccount = self::loanAccount($business, $kind);
            $startedOn = (string) $data['started_on'];
            $name = trim((string) ($data['name'] ?? '')) ?: self::defaultName($party->name, $kind, $startedOn);
            $atHome = Home::isPrivate($business); // batch 32: words of a home stand nowhere open
            $code = LoanCodes::next($business, $kind, $startedOn);

            $operation = new Operation;
            $operation->forceFill([
                'business_id' => $business->getKey(),
                'operation_type' => $kind,
                'code' => $code,
                'title' => $atHome ? __('loans.kind_short.'.$kind, [], 'bn') : mb_substr($name, 0, 120),
                'status' => Loan::ACTIVE,
                'starts_on' => $startedOn,
                'planned_start_on' => $startedOn,
                'planned_end_on' => $data['due_on'] ?? null,
                'party_id' => $party->getKey(),
                'planned_qty' => $data['planned_qty'] ?? null,
                'attributes' => array_filter([
                    'interest_terms' => $atHome ? null : ($data['interest_terms'] ?? null),
                    'agreed_rate' => $data['agreed_rate'] ?? null,
                    'agreed_rate_unit_id' => $data['planned_unit_id'] ?? null,
                ], fn ($v) => $v !== null && $v !== ''),
                'status_changed_at' => now(),
                'created_by' => $userId,
            ]);
            $operation->save();

            $loan = new Loan;
            $loan->forceFill([
                'business_id' => $business->getKey(),
                'operation_id' => $operation->getKey(),
                'loan_kind' => $kind,
                'code' => $code,
                'party_id' => $party->getKey(),
                'name' => mb_substr($name, 0, 120),
                'started_on' => $startedOn,
                'due_on' => $data['due_on'] ?? null,
                'principal_paisa' => $amount,
                'fee_paisa' => $fee,
                'is_opening' => ! empty($data['is_opening']),
                'opening_date' => ! empty($data['is_opening']) ? ($data['opening_date'] ?? $startedOn) : null,
                'interest_terms' => self::blank($data['interest_terms'] ?? null),
                'charge_per_instalment_paisa' => ($data['charge_per_instalment_paisa'] ?? null) ?: null,
                'item_id' => LoanSettings::hasCrop($kind) ? ($data['item_id'] ?? null) : null,
                'planned_qty' => LoanSettings::hasCrop($kind) ? ($data['planned_qty'] ?? null) : null,
                'planned_qty_entered' => LoanSettings::hasCrop($kind) ? ($data['planned_qty_entered'] ?? null) : null,
                'planned_unit_id' => LoanSettings::hasCrop($kind) ? ($data['planned_unit_id'] ?? null) : null,
                'agreed_rate' => LoanSettings::hasCrop($kind) ? ($data['agreed_rate'] ?? null) : null,
                'notes' => self::blank($data['notes'] ?? null),
                // Set by MemberLoans (M49.03) only: where the service charge of a member's loan goes.
                'charge_account' => LoanSettings::isTaken($kind) ? null : ($data['charge_account'] ?? null),
                // Batch 42 (M72.03): money given ahead at a brick kiln (BrickDadons\Support\Dadons).
                'kept_by' => LoanSettings::isTaken($kind) ? null : ($data['kept_by'] ?? null),
                'created_by' => $userId,
            ]);

            if (! empty($data['client_uuid'])) {
                $loan->client_uuid = $data['client_uuid'];
            }

            $loan->save();

            // Batch 30: a member who borrows from an association stays only a member, so that no list of borrowers names one; batch 42: the same for a sardar of a brick kiln.
            $loan->isMemberLoan() || $loan->isDadon() || self::addRole($party, (string) LoanSettings::kind($kind)['role']);

            $voucher = $loan->is_opening
                ? Vouchers::create($business, 'opening_balance', [
                    'voucher_date' => $loan->opening_date->toDateString(),
                    'party_id' => $party->getKey(),
                    'operation_id' => $operation->getKey(),
                    'notes' => $loan->notes,
                    'meta' => ['loan_id' => $loan->getKey()],
                ], [[
                    'line_kind' => VoucherLine::ACCOUNT,
                    'account_id' => $loanAccount->getKey(),
                    'side' => LoanSettings::isTaken($kind) ? 'credit' : 'debit',
                    'amount_paisa' => $amount,
                    'party_id' => $party->getKey(),
                    'operation_id' => $operation->getKey(),
                    'description' => mb_substr($loan->code.' '.$loan->name, 0, 200),
                ]], $userId, $origin)
                : Vouchers::create($business, $loan->moreType(), [
                    'voucher_date' => $startedOn,
                    'party_id' => $party->getKey(),
                    'operation_id' => $operation->getKey(),
                    'notes' => $loan->notes,
                    'meta' => ['loan_id' => $loan->getKey()],
                ], self::moreLines($loan, $loanAccount, $amount - $fee, $fee, (string) $data['account_id']), $userId, $origin);

            $loan->first_voucher_id = $voucher->getKey();

            if (! empty($data['plan']['freq'])) {
                LoanSchedule::apply($loan, (array) $data['plan'], $userId);
            }

            $loan->save();

            $quiet = $loan->isMemberLoan() || $loan->isDadon() || $atHome;
            Audit::record('core.ledger.loan.created', $loan, $loan->auditLabel().($quiet ? '' : ': '.Display::money($amount / 100)), [], [
                'kind' => $kind,
                ...($quiet ? [] : ['party_id' => $party->getKey(), 'amount_paisa' => $amount, 'fee_paisa' => $fee]),
                'opening' => $loan->is_opening,
                'voucher' => $voucher->number,
            ], $business);

            self::refreshStatus($loan);

            return $loan->refresh();
        });
    }

    /**
     * Change the terms (FR-M13.05-13): name, due date, interest terms, flat
     * charge per instalment, crop terms, notes and the plan. Money is never
     * changed here: the amount is in the first voucher, which is reversed
     * and entered again to change it. Optimistic lock on version.
     *
     * @param  array<string, mixed>  $data
     */
    public static function updateTerms(Loan $loan, array $data, ?string $userId = null): Loan
    {
        return DB::transaction(function () use ($loan, $data, $userId) {
            $fresh = Loan::withoutGlobalScope('business')->whereKey($loan->getKey())->lockForUpdate()->firstOrFail();

            // Batch 30 (M49.03): what a member agreed to is not changed behind the approval.
            if ($fresh->isMemberLoan()) {
                throw new LoanException('coop_loans.own_page', ['code' => $fresh->code], 'name');
            }

            // Batch 42 (M72.03): no interest and no charge on money given ahead at a brick kiln.
            if ($fresh->isDadon() && (filled($data['interest_terms'] ?? null) || (int) ($data['charge_per_instalment_paisa'] ?? 0) > 0)) {
                throw new LoanException('brick_dadons.errors.no_interest', [], filled($data['interest_terms'] ?? null) ? 'interest_terms' : 'charge');
            }

            if (isset($data['version']) && (int) $data['version'] !== (int) $fresh->version) {
                throw new LoanException('loans.msg.changed_elsewhere', [], 'name');
            }

            $before = $fresh->only(['name', 'due_on', 'interest_terms', 'charge_per_instalment_paisa', 'planned_qty', 'agreed_rate', 'notes', 'plan_freq', 'instalment_paisa', 'first_due_on', 'instalment_count']);
            $crop = $fresh->hasCropTerms();

            $fresh->forceFill([
                'name' => mb_substr(trim((string) ($data['name'] ?? $fresh->name)) ?: $fresh->name, 0, 120),
                'due_on' => $data['due_on'] ?? null,
                'interest_terms' => self::blank($data['interest_terms'] ?? null),
                'charge_per_instalment_paisa' => ($data['charge_per_instalment_paisa'] ?? null) ?: null,
                'item_id' => $crop ? ($data['item_id'] ?? null) : null,
                'planned_qty' => $crop ? ($data['planned_qty'] ?? null) : null,
                'planned_qty_entered' => $crop ? ($data['planned_qty_entered'] ?? null) : null,
                'planned_unit_id' => $crop ? ($data['planned_unit_id'] ?? null) : null,
                'agreed_rate' => $crop ? ($data['agreed_rate'] ?? null) : null,
                'notes' => self::blank($data['notes'] ?? null),
                'version' => (int) $fresh->version + 1,
            ])->save();

            Operation::withoutGlobalScope('business')->whereKey($fresh->operation_id)->update([
                'title' => $fresh->isAtHome() ? __('loans.kind_short.'.$fresh->loan_kind, [], 'bn') : $fresh->name,
                'planned_end_on' => $fresh->due_on?->toDateString(),
                'planned_qty' => $fresh->planned_qty,
            ]);

            if (array_key_exists('plan', $data)) {
                $plan = (array) ($data['plan'] ?? []);
                $same = ($plan['freq'] ?? null) === $fresh->plan_freq
                    && (int) ($plan['instalment_paisa'] ?? 0) === (int) $fresh->instalment_paisa
                    && ($plan['first_due_on'] ?? null) === $fresh->first_due_on?->toDateString()
                    && (int) ($plan['count'] ?? 1) === (int) $fresh->instalment_count
                    && (int) ($plan['remind_before_days'] ?? 0) === (int) $fresh->remind_before_days;

                if (! $same && ! $fresh->isSettled()) {
                    LoanSchedule::apply($fresh, $plan, $userId);
                }
            }

            $after = $fresh->refresh()->only(array_keys($before));
            $changes = [];

            foreach ($after as $key => $value) {
                $old = $before[$key] instanceof \DateTimeInterface ? $before[$key]->format('Y-m-d') : $before[$key];
                $new = $value instanceof \DateTimeInterface ? $value->format('Y-m-d') : $value;

                if ((string) $old !== (string) $new) {
                    $changes[$key] = [$old, $new];
                }
            }

            if ($fresh->isAtHome() || $fresh->isDadon()) {
                unset($changes['name'], $changes['instalment_paisa'], $changes['charge_per_instalment_paisa'], $changes['agreed_rate']);
            }

            if ($changes !== []) {
                Audit::record('core.ledger.loan.updated', $fresh, $fresh->auditLabel(), $changes, [], $fresh->business_id);
            }

            return $fresh;
        });
    }

    // ------------------------------------------------------------------ money on a loan

    /**
     * Money on an existing loan. $action "more" = LR or LG (a further draw,
     * FR-M13.05-10), "back" = LP or LC (an instalment paid or money
     * received back, FR-M13.05-06, -07). The loan row is locked FOR UPDATE
     * first, so two payments at once see each other's balance
     * (FR-M13.05-08, AC-M13.05-09).
     *
     * @param  array<string, mixed>  $data  voucher_date, account_id, principal_paisa, interest_paisa,
     *                                      cost_paisa (LC: a cost of receiving), fee_paisa (LR), notes
     */
    public static function record(Loan $loan, string $action, array $data, ?string $userId = null, string $origin = 'web'): Voucher
    {
        return DB::transaction(function () use ($loan, $action, $data, $userId, $origin) {
            self::businessFirst($loan);
            $loan = Loan::withoutGlobalScope('business')->whereKey($loan->getKey())->lockForUpdate()->firstOrFail();
            $business = Business::query()->findOrFail($loan->business_id);

            // Batch 30 (M49.03): the instalment of a member's loan is shared between loan and charge on its own page, and no more money goes onto it.
            if ($loan->isMemberLoan() && ($action === 'more' || empty($data['member_loan']))) {
                throw new LoanException('coop_loans.own_page', ['code' => $loan->code], 'principal');
            }

            // Batch 42 (M72.03): money given ahead at a brick kiln never bears interest, and more of it is a loan of its own.
            if ($loan->isDadon() && ((int) ($data['interest_paisa'] ?? 0) > 0 || $action === 'more')) {
                throw new LoanException('brick_dadons.errors.'.($action === 'more' ? 'own_loan' : 'no_interest'), [], $action === 'more' ? 'principal' : 'interest');
            }

            $loanAccount = self::loanAccount($business, $loan->loan_kind);
            $principal = (int) ($data['principal_paisa'] ?? 0);
            $interest = (int) ($data['interest_paisa'] ?? 0);
            $accountId = (string) $data['account_id'];

            if ($origin === 'web' && $loan->isSettled()) {
                throw new LoanException('loans.msg.settled_new_loan', ['code' => $loan->code], 'principal');
            }

            if ($action === 'more') {
                $fee = $loan->isTaken() ? (int) ($data['fee_paisa'] ?? 0) : 0;

                if ($principal <= 0) {
                    throw new LoanException('loans.msg.amount_needed', [], 'principal');
                }
                if ($fee >= $principal) {
                    throw new LoanException('loans.msg.fee_too_high', [], 'fee');
                }

                $type = $loan->moreType();
                $lines = self::moreLines($loan, $loanAccount, $principal - $fee, $fee, $accountId);
            } else {
                $cost = $loan->isTaken() ? 0 : (int) ($data['cost_paisa'] ?? 0);

                if ($principal + $interest <= 0) {
                    throw new LoanException('loans.msg.amount_needed', [], 'principal');
                }

                $balance = self::balance($loan);

                if ($origin === 'web' && $principal > $balance) {
                    throw new LoanException('loans.msg.more_than_balance', ['code' => $loan->code, 'balance' => Display::money(max($balance, 0) / 100)], 'principal');
                }

                $type = $loan->backType();
                $lines = self::backLines($loan, $loanAccount, $principal, $interest, $cost, $accountId);
            }

            $voucher = Vouchers::create($business, $type, [
                'voucher_date' => (string) $data['voucher_date'],
                'party_id' => $loan->party_id,
                'operation_id' => $loan->operation_id,
                'notes' => self::blank($data['notes'] ?? null),
                'meta' => array_filter(['loan_id' => $loan->getKey(), 'occurrence_id' => $data['occurrence_id'] ?? null]),
                'client_uuid' => $data['client_uuid'] ?? null,
            ], $lines, $userId, $origin);

            self::refreshStatus($loan, $voucher->voucher_date?->toDateString());
            LoanSchedule::sync($loan);

            return $voucher;
        });
    }

    /** Lines of an LR or LG: the loan-account line, one payment line, the fee kept (LR). @return list<array<string, mixed>> */
    public static function moreLines(Loan $loan, Account $loanAccount, int $received, int $fee, string $paymentAccountId): array
    {
        $lines = [
            ['line_kind' => VoucherLine::ACCOUNT, 'account_id' => $loanAccount->getKey(), 'amount_paisa' => $received,
                'side' => $loan->isTaken() ? 'credit' : 'debit', 'party_id' => $loan->party_id, 'operation_id' => $loan->operation_id],
            ['line_kind' => VoucherLine::PAYMENT, 'account_id' => $paymentAccountId, 'amount_paisa' => $received],
        ];

        if ($fee > 0) {
            $lines[] = ['line_kind' => VoucherLine::CHARGE, 'account_id' => self::accountId($loan->business_id, (string) LoanSettings::get('interest_expense_account')),
                'paid_from_account_id' => $loanAccount->getKey(), 'amount_paisa' => $fee, 'operation_id' => $loan->operation_id,
                'description' => __('loans.lines.fee', [], 'bn')];
        }

        return $lines;
    }

    /** Lines of an LP or LC: principal on the loan account, interest, money moved, a cost of receiving (LC). @return list<array<string, mixed>> */
    public static function backLines(Loan $loan, Account $loanAccount, int $principal, int $interest, int $cost, string $paymentAccountId): array
    {
        $lines = [];

        if ($principal > 0) {
            $lines[] = ['line_kind' => VoucherLine::ACCOUNT, 'account_id' => $loanAccount->getKey(), 'amount_paisa' => $principal,
                'side' => $loan->isTaken() ? 'debit' : 'credit', 'party_id' => $loan->party_id, 'operation_id' => $loan->operation_id];
        }

        if ($loan->isTaken()) {
            // LP: payment lines hold the principal; interest is a charge on 5210 paid from the same account.
            if ($principal > 0) {
                $lines[] = ['line_kind' => VoucherLine::PAYMENT, 'account_id' => $paymentAccountId, 'amount_paisa' => $principal];
            }
            if ($interest > 0) {
                $lines[] = ['line_kind' => VoucherLine::CHARGE, 'account_id' => self::accountId($loan->business_id, (string) LoanSettings::get('interest_expense_account')),
                    'paid_from_account_id' => $paymentAccountId, 'amount_paisa' => $interest, 'operation_id' => $loan->operation_id,
                    'description' => __('loans.lines.interest', [], 'bn')];
            }

            return $lines;
        }

        // LC: interest received is a 4090 line of the same voucher; money in covers both.
        if ($interest > 0) {
            $lines[] = ['line_kind' => VoucherLine::ACCOUNT, 'account_id' => self::accountId($loan->business_id, LoanSettings::incomeAccount($loan)),
                'amount_paisa' => $interest, 'side' => 'credit', 'party_id' => $loan->party_id, 'operation_id' => $loan->operation_id,
                'description' => __('loans.lines.interest_received', [], 'bn')];
        }
        if ($principal + $interest > 0) {
            $lines[] = ['line_kind' => VoucherLine::PAYMENT, 'account_id' => $paymentAccountId, 'amount_paisa' => $principal + $interest];
        }
        if ($cost > 0) {
            $lines[] = ['line_kind' => VoucherLine::CHARGE, 'account_id' => self::accountId($loan->business_id, (string) LoanSettings::get('collect_cost_account')),
                'paid_from_account_id' => $paymentAccountId, 'amount_paisa' => $cost, 'operation_id' => $loan->operation_id,
                'description' => __('loans.lines.collect_cost', [], 'bn')];
        }

        return $lines;
    }

    // ------------------------------------------------------------------ reverse

    /**
     * Reverse one entry of the loan (FR-M13.05-15): its own LR, LP, LG, LC
     * or opening voucher. The first voucher waits until every later entry on
     * the loan is reversed (MSG-M13.05-07). A sale or purchase that set off
     * a দাদন is reversed from its own page.
     */
    public static function reverse(Loan $loan, Voucher $voucher, string $reason, ?string $userId = null): Voucher
    {
        return DB::transaction(function () use ($loan, $voucher, $reason, $userId) {
            self::businessFirst($loan);
            $loan = Loan::withoutGlobalScope('business')->whereKey($loan->getKey())->lockForUpdate()->firstOrFail();

            $own = $voucher->getKey() === $loan->first_voucher_id
                || ($voucher->operation_id === $loan->operation_id && in_array($voucher->voucher_type, self::VOUCHER_TYPES, true));

            if (! $own) {
                throw new LoanException('loans.errors.reverse_elsewhere', ['number' => $voucher->number], 'reason');
            }

            if ($voucher->getKey() === $loan->first_voucher_id && self::laterVoucherIds($loan)->isNotEmpty()) {
                throw new LoanException('loans.msg.reverse_later_first', [], 'reason');
            }

            $reversed = Vouchers::reverse($voucher, $reason, $userId);
            self::refreshStatus($loan);
            LoanSchedule::sync($loan);

            return $reversed;
        });
    }

    /** Posted vouchers on the loan other than its first: its own LR/LP/LG/LC and set-off lines of sales or purchases. */
    public static function laterVoucherIds(Loan $loan): \Illuminate\Support\Collection
    {
        $viaHeader = Voucher::withoutGlobalScope('business')->where('business_id', $loan->business_id)
            ->where('operation_id', $loan->operation_id)->where('status', Voucher::POSTED)->pluck('id');
        $viaLines = VoucherLine::withoutGlobalScope('business')->where('voucher_lines.business_id', $loan->business_id)
            ->join('vouchers', 'vouchers.id', '=', 'voucher_lines.voucher_id')
            ->where('voucher_lines.operation_id', $loan->operation_id)->where('vouchers.status', Voucher::POSTED)
            ->pluck('vouchers.id');

        return $viaHeader->merge($viaLines)->unique()->reject(fn ($id) => $id === $loan->first_voucher_id)->values();
    }

    /** Money ahead at a brick kiln is settled with the business locked before its loans (BrickDadons\Support\Settling): every other way takes them in the same order. */
    public static function businessFirst(?Loan $loan): void
    {
        $loan?->isDadon() && Business::query()->whereKey($loan->business_id)->lockForUpdate()->first();
    }

    // ------------------------------------------------------------------ balance and status

    /**
     * Balance in paisa, never stored (FR-M13.05-05): Σ (credit − debit) on
     * 2100 or 2110 for a loan taken, Σ (debit − credit) on 1120 for a loan
     * given, over ledger lines with the loan's operation_id. Interest and
     * charges are on other accounts, so they never change it. Negative =
     * more was paid than was owed (MSG-M13.05-06).
     */
    public static function balance(Loan $loan, ?string $asOf = null): int
    {
        $accountId = self::accountId($loan->business_id, $loan->accountCode());

        $row = JournalLine::withoutGlobalScope('business')
            ->where('business_id', $loan->business_id)
            ->where('operation_id', $loan->operation_id)
            ->where('account_id', $accountId)
            ->when($asOf, fn ($q) => $q->where('entry_date', '<=', $asOf))
            ->selectRaw('COALESCE(SUM(debit), 0) AS d, COALESCE(SUM(credit), 0) AS c')
            ->first();

        $net = (int) $row->d - (int) $row->c;

        return $loan->isTaken() ? -$net : $net;
    }

    /**
     * Balances of many loans in one query: loan id => paisa.
     *
     * @param  iterable<Loan>  $loans
     * @return array<string, int>
     */
    public static function balances(iterable $loans): array
    {
        $byOp = [];
        $business = null;

        foreach ($loans as $loan) {
            $byOp[$loan->operation_id] = $loan;
            $business ??= $loan->business_id;
        }

        if ($byOp === []) {
            return [];
        }

        $accounts = Account::withoutGlobalScope('business')->where('business_id', $business)
            ->whereIn('code', array_unique(array_map(fn (Loan $l) => $l->accountCode(), $byOp)))->pluck('id', 'code');

        $rows = JournalLine::withoutGlobalScope('business')
            ->where('business_id', $business)
            ->whereIn('operation_id', array_keys($byOp))
            ->whereIn('account_id', $accounts->values()->all())
            ->groupBy('operation_id', 'account_id')
            ->selectRaw('operation_id, account_id, COALESCE(SUM(debit), 0) AS d, COALESCE(SUM(credit), 0) AS c')
            ->get();

        $out = array_fill_keys(array_map(fn (Loan $l) => $l->getKey(), $byOp), 0);

        foreach ($rows as $row) {
            $loan = $byOp[$row->operation_id] ?? null;

            if (! $loan || $accounts->get($loan->accountCode()) !== $row->account_id) {
                continue;
            }

            $net = (int) $row->d - (int) $row->c;
            $out[$loan->getKey()] += $loan->isTaken() ? -$net : $net;
        }

        return $out;
    }

    /**
     * Settle or reopen by the balance (FR-M13.05-09): exactly ৳0.00 →
     * settled with ended_on (the voucher date, else the last line's date)
     * and the open plan completed; a settled loan whose balance is no
     * longer zero → active again. Returns "settled", "reopened" or null.
     */
    public static function refreshStatus(Loan $loan, ?string $on = null): ?string
    {
        $balance = self::balance($loan);
        $changed = null;

        if ($balance === 0 && ! $loan->isSettled()) {
            $last = JournalLine::withoutGlobalScope('business')->where('business_id', $loan->business_id)
                ->where('operation_id', $loan->operation_id)->max('entry_date');
            $ended = $on ?? ($last ? CarbonImmutable::parse($last)->toDateString() : LoanSettings::today());
            $loan->forceFill(['status' => Loan::SETTLED, 'ended_on' => max($ended, $loan->started_on->toDateString())])->save();
            $changed = 'settled';
        } elseif ($balance !== 0 && $loan->isSettled()) {
            $loan->forceFill(['status' => Loan::ACTIVE, 'ended_on' => null])->save();
            $changed = 'reopened';
        }

        if ($changed !== null) {
            Operation::withoutGlobalScope('business')->whereKey($loan->operation_id)->update([
                'status' => $loan->status,
                'ends_on' => $loan->ended_on?->toDateString(),
                'status_changed_at' => now(),
            ]);

            if ($changed === 'settled') {
                LoanSchedule::complete($loan);
            }

            Audit::record('core.ledger.loan.'.$changed, $loan, $loan->auditLabel(), ['status' => [$changed === 'settled' ? Loan::ACTIVE : Loan::SETTLED, $loan->status]], $loan->isMemberLoan() || $loan->isDadon() || $loan->isAtHome() ? [] : ['balance_paisa' => $balance], $loan->business_id, actorType: 'system');
        }

        return $changed;
    }

    /** For other modules: a voucher with this operation_id on a loan account was posted or reversed. */
    public static function refreshForOperation(?string $operationId): ?string
    {
        if ($operationId === null) {
            return null;
        }

        $loan = Loan::withoutGlobalScope('business')->where('operation_id', $operationId)->first();

        if (! $loan) {
            return null;
        }

        $changed = self::refreshStatus($loan);
        LoanSchedule::sync($loan);

        return $changed;
    }

    // ------------------------------------------------------------------ reads

    /**
     * What has been paid toward the instalments (paisa): principal and
     * interest of posted LP or LC vouchers, plus দাদন set-off lines of
     * sales or purchases on the loan.
     */
    public static function paidTowardPlan(Loan $loan): int
    {
        $own = Voucher::withoutGlobalScope('business')->where('business_id', $loan->business_id)
            ->where('operation_id', $loan->operation_id)->where('status', Voucher::POSTED)
            ->where('voucher_type', $loan->backType())->get(['id', 'paid_paisa']);

        $paid = (int) $own->sum('paid_paisa');

        if ($loan->isTaken() && $own->isNotEmpty()) {
            $paid += (int) VoucherLine::withoutGlobalScope('business')->whereIn('voucher_id', $own->pluck('id'))
                ->where('line_kind', VoucherLine::CHARGE)->sum('amount_paisa');
        }

        $paid += (int) VoucherLine::withoutGlobalScope('business')->where('voucher_lines.business_id', $loan->business_id)
            ->join('vouchers', 'vouchers.id', '=', 'voucher_lines.voucher_id')
            ->where('vouchers.status', Voucher::POSTED)
            ->whereNotIn('vouchers.voucher_type', [...self::VOUCHER_TYPES, 'opening_balance'])
            ->where('voucher_lines.operation_id', $loan->operation_id)
            ->where('voucher_lines.line_kind', VoucherLine::PAYMENT)
            ->where('voucher_lines.account_id', self::accountId($loan->business_id, $loan->accountCode()))
            ->sum('voucher_lines.amount_paisa');

        return $paid;
    }

    /**
     * Crop delivered against a দাদন (base unit, thousandths): item lines of
     * the loan's item on posted sales or purchases that set off this loan.
     */
    public static function deliveredQty(Loan $loan): int
    {
        if (! $loan->item_id) {
            return 0;
        }

        $voucherIds = VoucherLine::withoutGlobalScope('business')->where('business_id', $loan->business_id)
            ->where('operation_id', $loan->operation_id)->where('line_kind', VoucherLine::PAYMENT)
            ->pluck('voucher_id')->unique();

        if ($voucherIds->isEmpty()) {
            return 0;
        }

        $posted = Voucher::withoutGlobalScope('business')->whereIn('id', $voucherIds)->where('status', Voucher::POSTED)->pluck('id');
        $sum = 0;

        foreach (VoucherLine::withoutGlobalScope('business')->whereIn('voucher_id', $posted)->where('line_kind', VoucherLine::ITEM)
            ->where('item_id', $loan->item_id)->pluck('qty_base') as $q) {
            $sum += Num::parse((string) ($q ?? '0'), 3);
        }

        return $sum;
    }

    /**
     * The loan's statement (PG-A72): one row per ledger entry that touches
     * the loan, oldest first, with principal in and out on the loan
     * account, interest or charges, and the balance after it.
     *
     * @return list<array{date: string, entry_id: string, voucher: ?Voucher, kind: string, principal_up: int, principal_down: int, interest: int, balance: int, reversal: bool}>
     */
    public static function statement(Loan $loan): array
    {
        $loanAccount = self::accountId($loan->business_id, $loan->accountCode());

        $lines = JournalLine::withoutGlobalScope('business')
            ->where('ledger_lines.business_id', $loan->business_id)
            ->where('ledger_lines.operation_id', $loan->operation_id)
            ->join('ledger_entries', 'ledger_entries.id', '=', 'ledger_lines.entry_id')
            ->orderBy('ledger_lines.entry_date')->orderBy('ledger_entries.posted_at')->orderBy('ledger_lines.line_no')
            ->get(['ledger_lines.*', 'ledger_entries.voucher_id as entry_voucher_id', 'ledger_entries.source_id as entry_source_id', 'ledger_entries.entry_kind as entry_kind', 'ledger_entries.posted_at as entry_posted_at']);

        $voucherIds = $lines->map(fn ($l) => $l->entry_voucher_id ?? $l->entry_source_id)->filter()->unique()->values();
        $vouchers = Voucher::withoutGlobalScope('business')->whereIn('id', $voucherIds)->get()->keyBy('id');

        $rows = [];
        $balance = 0;

        foreach ($lines->groupBy('entry_id') as $entryId => $group) {
            $first = $group->first();
            $up = 0;
            $down = 0;
            $interest = 0;

            foreach ($group as $line) {
                if ($line->account_id === $loanAccount) {
                    $increase = $loan->isTaken() ? (int) $line->credit - (int) $line->debit : (int) $line->debit - (int) $line->credit;
                    $increase >= 0 ? $up += $increase : $down += -$increase;
                } else {
                    // 5210 charges (debit) on a loan taken, 4090 interest (credit) on a loan given; a reversal swaps the sign.
                    $interest += $loan->isTaken() ? (int) $line->debit - (int) $line->credit : (int) $line->credit - (int) $line->debit;
                }
            }

            $balance += $up - $down;
            $voucher = $vouchers->get($first->entry_voucher_id ?? $first->entry_source_id);

            $rows[] = [
                'date' => CarbonImmutable::parse($first->entry_date)->toDateString(),
                'entry_id' => (string) $entryId,
                'voucher' => $voucher,
                'kind' => $voucher?->voucher_type ?? 'other',
                'principal_up' => $up,
                'principal_down' => $down,
                'interest' => $interest,
                'balance' => $balance,
                'reversal' => $first->entry_kind === 'reversal',
            ];
        }

        return $rows;
    }

    /** Σ interest and charges (paisa) on the loan: 5210 paid on a loan taken, 4090 received on a loan given. */
    public static function interestTotal(Loan $loan): int
    {
        return array_sum(array_column(self::statement($loan), 'interest'));
    }

    /** The interest of the loan's previous repayment, else its flat charge per instalment (BR-M13.05-10 default). */
    public static function suggestedInterest(Loan $loan): int
    {
        $last = Voucher::withoutGlobalScope('business')->where('business_id', $loan->business_id)
            ->where('operation_id', $loan->operation_id)->where('status', Voucher::POSTED)
            ->where('voucher_type', $loan->backType())->orderByDesc('voucher_date')->orderByDesc('created_at')->first();

        if ($last) {
            $lines = VoucherLine::withoutGlobalScope('business')->where('voucher_id', $last->getKey())->get();
            $interestAccount = self::accountId($loan->business_id, $loan->isTaken() ? (string) LoanSettings::get('interest_expense_account') : LoanSettings::incomeAccount($loan));
            $value = (int) $lines->filter(fn (VoucherLine $l) => $l->account_id === $interestAccount)->sum('amount_paisa');

            if ($value > 0) {
                return $value;
            }
        }

        return (int) ($loan->charge_per_instalment_paisa ?? 0);
    }

    // ------------------------------------------------------------------ helpers

    /** Kinds this business can use: those whose loan account it has (2110 is in the farm chart only). @return list<string> */
    public static function availableKinds(Business $business): array
    {
        $codes = Account::withoutGlobalScope('business')->where('business_id', $business->getKey())->pluck('code')->all();

        return array_values(array_filter(LoanSettings::kinds(), fn (string $k) => in_array(LoanSettings::accountCode($k), $codes, true)));
    }

    public static function loanAccount(Business $business, string $kind): Account
    {
        $code = LoanSettings::accountCode($kind);

        return Account::withoutGlobalScope('business')->where('business_id', $business->getKey())->where('code', $code)->first()
            ?? throw new LoanException('loans.errors.no_account', ['code' => $code], 'loan_kind');
    }

    /** Account id of a code in a business (cached per request). */
    public static function accountId(string $businessId, string $code): string
    {
        static $cache = [];

        return $cache[$businessId.'|'.$code] ??= (string) (Account::withoutGlobalScope('business')->where('business_id', $businessId)->where('code', $code)->value('id')
            ?? throw new LoanException('loans.errors.no_account', ['code' => $code], 'loan_kind'));
    }

    /** "গ্রাম সমিতি – ঋণ ১০/১২/২০২৬" (name template of BR-M13.05-01). */
    public static function defaultName(string $party, string $kind, string $date): string
    {
        return strtr((string) LoanSettings::get('name_template'), [
            '{party}' => $party,
            '{kind}' => __('loans.kind_short.'.$kind, [], 'bn'),
            '{date}' => strtr(CarbonImmutable::parse($date)->format('d/m/Y'), ['0' => '০', '1' => '১', '2' => '২', '3' => '৩', '4' => '৪', '5' => '৫', '6' => '৬', '7' => '৭', '8' => '৮', '9' => '৯']),
        ]);
    }

    /** Give the party the lender or borrower role when it is missing [PROPOSED, OI-22]. */
    private static function addRole(Party $party, string $role): void
    {
        if (! PartyRole::query()->where('party_id', $party->getKey())->where('role_key', $role)->exists()) {
            $party->roles()->create(['role_key' => $role]);
        }
    }

    private static function blank(mixed $value): ?string
    {
        $value = is_string($value) ? trim($value) : $value;

        return $value === null || $value === '' ? null : (string) $value;
    }
}
