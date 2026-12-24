<?php

namespace App\Modules\Cheques\Support;

use App\Models\Account;
use App\Models\Business;
use App\Models\Voucher;
use App\Modules\Cheques\Models\Cheque;
use App\Modules\Cheques\Models\ChequeEvent;
use App\Modules\IncomeExpense\Support\CategoryVouchers;
use App\Modules\Ledger\Support\Money;
use App\Modules\Parties\Models\Party;
use App\Modules\Purchases\Support\PurchaseBook;
use App\Modules\Purchases\Support\Suppliers;
use App\Modules\Sales\Support\SalesBook;
use App\Modules\Sales\Support\SalesException;
use App\Modules\Sales\Support\SalesService;
use App\Modules\Vouchers\Support\Vouchers;
use App\Support\Audit\Audit;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

/**
 * M13.15 The one way cheques are made and moved (plan M13.15: "clear হলে
 * তবেই bank-এ post"). Added by hand (batch 9).
 *
 *     $cheque = Cheques::create($business, $data, $userId, $photo);
 *     Cheques::deposit($cheque, '2027-01-02', $accountId, $note, $userId);
 *     Cheques::clear($business, $cheque, '2027-01-04', $accountId, $userId);
 *     Cheques::bounce($business, $cheque, '2027-01-05', 'অপর্যাপ্ত টাকা', $chargeTaka, $userId);
 *     Cheques::returnToParty($cheque, '2027-01-06', $note, $userId);
 *     Cheques::cancel($cheque, '2027-01-06', 'ভুল নম্বর', $userId);
 *
 *  - Nothing is posted until a cheque clears. On clear, a received cheque
 *    posts a collection (SalesService::createCollection) into our bank
 *    account, so the buyer's due goes down; an issued cheque posts a
 *    supplier payment (PurchaseBook::payment) out of our bank account, so
 *    what we owe goes down. The voucher is kept on the cheque.
 *  - A bounce before clearing posts nothing: the due simply stays. A bounce
 *    after clearing reverses that voucher with the reason, through the same
 *    service (SalesService::reverseCollection / PurchaseBook::reverse), so
 *    the due comes back. An optional bank charge (setting bounce_charge,
 *    off) is an ordinary expense voucher from our bank account.
 *  - Every step is one row in cheque_events and one audit line.
 */
final class Cheques
{
    /** Which steps may follow which status. */
    public const NEXT = [
        'pending' => ['deposit', 'clear', 'bounce', 'cancel'],
        'deposited' => ['clear', 'bounce', 'cancel'],
        'cleared' => ['bounce'],
        'bounced' => ['deposit', 'return', 'cancel'],
        'returned' => [],
        'cancelled' => [],
    ];

    public static function can(Cheque $cheque, string $action): bool
    {
        return in_array($action, self::NEXT[$cheque->status] ?? [], true);
    }

    /** Money accounts a cheque can use (bank accounts by default), id => label. */
    public static function accountOptions(Business $business): array
    {
        return Account::withoutGlobalScope('business')->where('business_id', $business->getKey())->pickable()
            ->where('is_payment_account', true)
            ->whereIn('subtype', (array) ChequeSettings::get('account_subtypes'))
            ->orderBy('code')->get()
            ->mapWithKeys(fn (Account $a) => [(string) $a->id => $a->optionLabel()])->all();
    }

    /** The party's due now: what the buyer owes us (received) or what we owe the supplier (issued). */
    public static function partyDue(Business $business, Cheque $cheque): int
    {
        return $cheque->isReceived()
            ? SalesBook::receivable((string) $business->getKey(), (string) $cheque->party_id)
            : Suppliers::owed($business, (string) $cheque->party_id);
    }

    /** @param  array<string, mixed>  $data  direction, party_id, bank_name, branch, cheque_no, cheque_date, entry_date, amount (taka), money_account_id, note */
    public static function create(Business $business, array $data, ?string $userId, ?UploadedFile $photo = null): Cheque
    {
        $cheque = DB::transaction(function () use ($business, $data, $userId) {
            $cheque = new Cheque(self::fields($data));
            $cheque->forceFill([
                'business_id' => $business->getKey(),
                'direction' => (string) $data['direction'],
                'amount_paisa' => Money::toPaisa((string) $data['amount']),
                'status' => 'pending',
                'created_by' => $userId,
            ])->save();

            self::event($cheque, 'created', null, 'pending', $cheque->entry_date->toDateString(), null, null, $userId);
            Audit::record('core.ledger.cheque.created', $cheque,
                summary: __('cheques.audit.created', self::auditValues($cheque), 'bn'),
                meta: ['direction' => $cheque->direction, 'amount_paisa' => $cheque->amount_paisa, 'cheque_date' => $cheque->cheque_date->toDateString()],
                business: $business);

            return $cheque;
        });

        if ($photo !== null) {
            ChequePhoto::store($cheque, $photo, $business);
        }

        return $cheque->refresh();
    }

    /** Edit while nothing was posted (status pending). */
    public static function update(Business $business, Cheque $cheque, array $data, ?string $userId, ?UploadedFile $photo = null, bool $removePhoto = false): Cheque
    {
        $cheque = DB::transaction(function () use ($business, $cheque, $data, $userId) {
            $locked = self::lock($cheque);

            if (! $locked->editable()) {
                throw new ChequeException('not_editable', ['status' => __('cheques.status.'.$locked->status)], 'cheque_no');
            }

            $before = $locked->only(['party_id', 'bank_name', 'branch', 'cheque_no', 'cheque_date', 'entry_date', 'amount_paisa', 'money_account_id', 'note']);
            $locked->fill(self::fields($data));
            $locked->amount_paisa = Money::toPaisa((string) $data['amount']);
            $locked->save();

            $changes = [];
            foreach ($before as $field => $old) {
                $new = $locked->getAttribute($field);
                $old = $old instanceof \DateTimeInterface ? $old->format('Y-m-d') : $old;
                $new = $new instanceof \DateTimeInterface ? $new->format('Y-m-d') : $new;
                if ((string) $old !== (string) $new) {
                    $changes[$field] = [$old, $new];
                }
            }

            self::event($locked, 'updated', 'pending', 'pending', ChequeSettings::today(), null, null, $userId);
            Audit::record('core.ledger.cheque.updated', $locked,
                summary: __('cheques.audit.updated', self::auditValues($locked), 'bn'), changes: $changes, business: $business);

            return $locked;
        });

        if ($removePhoto) {
            ChequePhoto::remove($cheque);
        }

        if ($photo !== null) {
            ChequePhoto::store($cheque, $photo, $business);
        }

        return $cheque->refresh();
    }

    /** Received: put into our bank (or again after a bounce). Issued: the payee presented it. Posts nothing. */
    public static function deposit(Business $business, Cheque $cheque, string $date, ?string $accountId, ?string $note, ?string $userId): Cheque
    {
        return DB::transaction(function () use ($business, $cheque, $date, $accountId, $note, $userId) {
            $locked = self::lock($cheque);
            self::assertStep($locked, 'deposit');
            self::assertDate($locked, $date, false);
            $account = self::account($business, $accountId ?: $locked->money_account_id);

            $from = $locked->status;
            $locked->forceFill(['status' => 'deposited', 'deposited_on' => $date, 'money_account_id' => $account])->save();

            self::event($locked, 'deposited', $from, 'deposited', $date, $note, null, $userId);
            Audit::record('core.ledger.cheque.deposited', $locked,
                summary: __('cheques.audit.deposited', self::auditValues($locked), 'bn'), meta: ['on' => $date, 'from' => $from], business: $business);

            return $locked;
        });
    }

    /** The bank paid: post the collection or supplier payment now, into or out of our bank account. */
    public static function clear(Business $business, Cheque $cheque, string $date, ?string $accountId, ?string $userId): Cheque
    {
        return DB::transaction(function () use ($business, $cheque, $date, $accountId, $userId) {
            $locked = self::lock($cheque);
            self::assertStep($locked, 'clear');
            self::assertDate($locked, $date, (bool) ChequeSettings::get('no_clear_before_cheque_date'));
            $account = self::account($business, $accountId ?: $locked->money_account_id);

            $party = Party::withoutGlobalScope('business')->where('business_id', $business->getKey())->find($locked->party_id);
            if (! $party) {
                throw new ChequeException('party_missing', [], 'party_id');
            }

            $notes = mb_substr(__('cheques.voucher_note', ['no' => $locked->cheque_no, 'bank' => $locked->bank_name], 'bn'), 0, 250);
            $amount = Money::toTaka((int) $locked->amount_paisa);

            $voucher = self::post(fn () => $locked->isReceived()
                ? SalesService::createCollection($business, [
                    'party_id' => (string) $party->id,
                    'voucher_date' => $date,
                    'payments' => [['account_id' => $account, 'amount' => $amount]],
                    'notes' => $notes,
                    'meta' => ['cheque_id' => (string) $locked->getKey()],
                ], $userId)
                : PurchaseBook::payment($business, [
                    'party_id' => (string) $party->id,
                    'voucher_date' => $date,
                    'payments' => [['account_id' => $account, 'amount' => $amount]],
                    'notes' => $notes,
                ], $userId));

            $from = $locked->status;
            $locked->forceFill(['status' => 'cleared', 'cleared_on' => $date, 'money_account_id' => $account, 'voucher_id' => $voucher->getKey(), 'reversal_voucher_id' => null])->save();

            self::event($locked, 'cleared', $from, 'cleared', $date, null, (string) $voucher->getKey(), $userId);
            Audit::record('core.ledger.cheque.cleared', $locked,
                summary: __('cheques.audit.cleared', self::auditValues($locked) + ['number' => $voucher->number], 'bn'),
                meta: ['on' => $date, 'voucher_id' => (string) $voucher->getKey()], business: $business);

            return $locked;
        });
    }

    /**
     * The bank refused it. Before clearing nothing was posted, so nothing is
     * undone (the due stays). After clearing the posted voucher is reversed
     * with the reason. An optional bank charge is an expense from our bank.
     */
    public static function bounce(Business $business, Cheque $cheque, string $date, string $reason, ?string $chargeTaka, ?string $userId): Cheque
    {
        return DB::transaction(function () use ($business, $cheque, $date, $reason, $chargeTaka, $userId) {
            $locked = self::lock($cheque);
            self::assertStep($locked, 'bounce');
            self::assertDate($locked, $date, false);

            $from = $locked->status;
            $reversalId = null;

            if ($from === 'cleared') {
                $posted = Voucher::withoutGlobalScope('business')->where('business_id', $business->getKey())->find($locked->voucher_id);

                if ($posted && $posted->isPosted()) {
                    $text = mb_substr(__('cheques.bounce_reverse_reason', ['no' => $locked->cheque_no, 'reason' => $reason], 'bn'), 0, 250);
                    $reversal = self::post(fn () => $locked->isReceived()
                        ? SalesService::reverseCollection($posted, $text, $userId)
                        : PurchaseBook::reverse($posted, $text, $userId));
                    $reversalId = (string) $reversal->getKey();
                }
            }

            $chargePaisa = filled($chargeTaka) ? Money::toPaisa((string) $chargeTaka) : 0;
            $chargeVoucherId = null;

            if ($chargePaisa > 0) {
                if (! (bool) ChequeSettings::get('bounce_charge.enabled')) {
                    throw new ChequeException('charge_off', [], 'charge');
                }
                $chargeVoucherId = self::charge($business, $locked, $date, $chargePaisa, $userId);
            }

            $locked->forceFill([
                'status' => 'bounced',
                'bounced_on' => $date,
                'bounce_count' => (int) $locked->bounce_count + 1,
                'last_reason' => mb_substr($reason, 0, 250),
                'reversal_voucher_id' => $reversalId ?? $locked->reversal_voucher_id,
            ])->save();

            self::event($locked, 'bounced', $from, 'bounced', $date, $reason, $reversalId ?? $chargeVoucherId, $userId);
            Audit::record('core.ledger.cheque.bounced', $locked,
                summary: __($reversalId ? 'cheques.audit.bounced_reversed' : 'cheques.audit.bounced', self::auditValues($locked) + ['reason' => $reason], 'bn'),
                meta: ['on' => $date, 'from' => $from, 'reversal_voucher_id' => $reversalId, 'charge_voucher_id' => $chargeVoucherId, 'charge_paisa' => $chargePaisa ?: null],
                business: $business);

            return $locked;
        });
    }

    /** A bounced cheque handed back to (or got back from) the party. Posts nothing. */
    public static function returnToParty(Business $business, Cheque $cheque, string $date, ?string $note, ?string $userId): Cheque
    {
        return self::close($business, $cheque, 'return', 'returned', 'returned_on', $date, $note, $userId);
    }

    /** A cheque that will not go to the bank (wrong, replaced, torn). Posts nothing; a cleared cheque must bounce first. */
    public static function cancel(Business $business, Cheque $cheque, string $date, string $reason, ?string $userId): Cheque
    {
        return self::close($business, $cheque, 'cancel', 'cancelled', 'cancelled_on', $date, $reason, $userId);
    }

    // ------------------------------------------------------------------ helpers

    private static function close(Business $business, Cheque $cheque, string $action, string $status, string $column, string $date, ?string $note, ?string $userId): Cheque
    {
        return DB::transaction(function () use ($business, $cheque, $action, $status, $column, $date, $note, $userId) {
            $locked = self::lock($cheque);
            self::assertStep($locked, $action);
            self::assertDate($locked, $date, false);

            $from = $locked->status;
            $locked->forceFill(['status' => $status, $column => $date, 'last_reason' => filled($note) ? mb_substr((string) $note, 0, 250) : $locked->last_reason])->save();

            self::event($locked, $status, $from, $status, $date, $note, null, $userId);
            Audit::record('core.ledger.cheque.'.$status, $locked,
                summary: __('cheques.audit.'.$status, self::auditValues($locked) + ['reason' => (string) $note], 'bn'),
                meta: ['on' => $date, 'from' => $from], business: $business);

            return $locked;
        });
    }

    /** Bank charge for a bounce: Dr 5220 (or 5290) / Cr our bank account, through the income/expense voucher. */
    private static function charge(Business $business, Cheque $cheque, string $date, int $paisa, ?string $userId): string
    {
        if (! $cheque->money_account_id) {
            throw new ChequeException('account_required', [], 'money_account_id');
        }

        $expense = Suppliers::accountId($business, (string) ChequeSettings::get('bounce_charge.expense_account'))
            ?? Suppliers::accountId($business, (string) ChequeSettings::get('bounce_charge.fallback_account'));

        if (! $expense) {
            throw new ChequeException('charge_account', [], 'charge');
        }

        $voucher = self::post(fn () => CategoryVouchers::record($business, 'expense', [
            'voucher_date' => $date,
            'notes' => mb_substr(__('cheques.charge_note', ['no' => $cheque->cheque_no], 'bn'), 0, 250),
            'lines' => [['account_id' => $expense, 'amount_paisa' => $paisa, 'description' => mb_substr(__('cheques.charge_line', ['no' => $cheque->cheque_no], 'bn'), 0, 200)]],
            'payments' => [['account_id' => (string) $cheque->money_account_id, 'amount_paisa' => $paisa]],
        ], $userId));

        return (string) $voucher->getKey();
    }

    /** Run a posting through its service; its own refusal becomes a ChequeException with the service's message. */
    private static function post(\Closure $fn): Voucher
    {
        try {
            return $fn();
        } catch (SalesException $e) {
            throw new ChequeException('post_failed', ['message' => $e->userMessage()], 'on_date');
        } catch (ChequeException $e) {
            throw $e;
        } catch (\Throwable $e) {
            $message = Vouchers::message($e);

            if ($message === null) {
                throw $e;
            }

            // Batch 32: a fund that cannot pay is said at its own box.
            throw new ChequeException('post_failed', ['message' => $message], $e instanceof \App\Modules\Vouchers\Support\VoucherException && $e->field() === 'fund_id' ? 'fund_id' : 'on_date');
        }
    }

    private static function lock(Cheque $cheque): Cheque
    {
        return Cheque::withoutGlobalScope('business')->whereKey($cheque->getKey())->lockForUpdate()->firstOrFail();
    }

    private static function assertStep(Cheque $cheque, string $action): void
    {
        if (! self::can($cheque, $action)) {
            throw new ChequeException('wrong_status', [
                'status' => __('cheques.status.'.$cheque->status),
                'action' => __('cheques.actions.'.$action),
            ], 'on_date');
        }
    }

    /** Not before the cheque was received or issued, not in the future; clearing not before the cheque date. */
    private static function assertDate(Cheque $cheque, string $date, bool $notBeforeChequeDate): void
    {
        if ($date > ChequeSettings::today()) {
            throw new ChequeException('date_future', [], 'on_date');
        }

        if ($date < $cheque->entry_date->toDateString()) {
            throw new ChequeException('date_before_entry', ['date' => \App\Support\Display::date($cheque->entry_date)], 'on_date');
        }

        if ($notBeforeChequeDate && $date < $cheque->cheque_date->toDateString()) {
            throw new ChequeException('date_before_cheque', ['date' => \App\Support\Display::date($cheque->cheque_date)], 'on_date');
        }
    }

    /** An active money account of the allowed kinds in this business, else a refusal. */
    private static function account(Business $business, ?string $accountId): string
    {
        if (! $accountId || ! array_key_exists($accountId, self::accountOptions($business))) {
            throw new ChequeException('account_required', [], 'money_account_id');
        }

        return $accountId;
    }

    private static function fields(array $data): array
    {
        return [
            'party_id' => (string) $data['party_id'],
            'bank_name' => (string) $data['bank_name'],
            'branch' => filled($data['branch'] ?? null) ? (string) $data['branch'] : null,
            'cheque_no' => (string) $data['cheque_no'],
            'cheque_date' => (string) $data['cheque_date'],
            'entry_date' => (string) $data['entry_date'],
            'money_account_id' => filled($data['money_account_id'] ?? null) ? (string) $data['money_account_id'] : null,
            'note' => filled($data['note'] ?? null) ? (string) $data['note'] : null,
        ];
    }

    private static function event(Cheque $cheque, string $action, ?string $from, string $to, string $date, ?string $note, ?string $voucherId, ?string $userId): void
    {
        $event = new ChequeEvent;
        $event->forceFill([
            'business_id' => $cheque->business_id,
            'cheque_id' => $cheque->getKey(),
            'action' => $action,
            'from_status' => $from,
            'to_status' => $to,
            'on_date' => $date,
            'note' => filled($note) ? mb_substr((string) $note, 0, 250) : null,
            'voucher_id' => $voucherId,
            'created_by' => $userId,
        ])->save();
    }

    private static function auditValues(Cheque $cheque): array
    {
        return [
            'no' => $cheque->cheque_no,
            'bank' => $cheque->bank_name,
            'amount' => Money::show((int) $cheque->amount_paisa),
            'direction' => __('cheques.direction_short.'.$cheque->direction, [], 'bn'),
        ];
    }
}
