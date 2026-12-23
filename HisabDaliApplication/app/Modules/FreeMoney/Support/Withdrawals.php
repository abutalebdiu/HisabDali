<?php

namespace App\Modules\FreeMoney\Support;

use App\Models\Account;
use App\Models\Business;
use App\Models\VoucherLine;
use App\Modules\FreeMoney\Models\FreeWallet;
use App\Modules\FreeMoney\Models\FreeWithdrawal;
use App\Modules\FreeProjects\Support\Fx;
use App\Modules\Ledger\Support\SystemAccounts;
use App\Modules\Vouchers\Support\VoucherException;
use App\Modules\Vouchers\Support\Vouchers;
use App\Support\Audit\Audit;
use App\Support\Display;
use Illuminate\Support\Facades\DB;

/**
 * M47.03 Money that leaves a wallet for an account of the business or for
 * another wallet of the same currency. "On the way" is only written down:
 * it still stands on 1190 but can no longer be used. When it arrived there
 * is a voucher free_withdraw, dated the day it came:
 *
 *     Dr account (taka that came), 5999 (fee), 1185 (tax the bank took)
 *     Cr 1190 with the average the money stood at in the books
 *     the difference Dr 5997 or Cr 4963.
 *
 * To another wallet there is no difference: what is left after the fee goes
 * on standing at the same taka. The only writer of free_withdrawals. Added
 * by hand (batch 29).
 */
final class Withdrawals
{
    /**
     * @param  array{form_key: string, account_id?: ?string, to_wallet_id?: ?string, minor: int, fee_minor?: int, left_on: string, reference?: ?string, note?: ?string, arrived?: ?array<string, mixed>}  $data  minor: all that left the wallet, fee_minor of it a fee; arrived: as for arrive()
     *
     * @throws VoucherException
     */
    public static function send(FreeWallet $wallet, array $data, string $userId): FreeWithdrawal
    {
        $key = WalletBook::key($data['form_key']);
        SystemAccounts::ensure((string) $wallet->business_id, WalletBook::HELD);

        return DB::transaction(function () use ($wallet, $data, $userId, $key) {
            $to = $data['to_wallet_id'] ?? null;
            $rows = Wallets::lockMany(array_values(array_filter([(string) $wallet->getKey(), $to])));
            $from = $rows[(string) $wallet->getKey()];
            $before = FreeWithdrawal::query()->withoutGlobalScope('business')->where('business_id', $from->business_id)->where('form_key', $key)->first();

            if ($before !== null) {
                return $before;
            }

            $from->active || Wallets::refuse('closed', ['wallet' => $from->label()]);
            [$minor, $fee] = [(int) $data['minor'], (int) ($data['fee_minor'] ?? 0)];
            $minor > 0 || Wallets::refuse('amount', [], 'amount');
            ($fee >= 0 && $fee < $minor) || Wallets::refuse('fee_bigger', [], 'fee');
            self::target($from, $data['account_id'] ?? null, $to === null ? null : ($rows[$to] ?? Wallets::refuse('to', [], 'to')));
            // Is there so much, that day and since?
            Wallets::need($from, $minor, $data['left_on']);
            $row = new FreeWithdrawal;
            $row->forceFill(['business_id' => $from->business_id, 'wallet_id' => $from->getKey(), 'account_id' => $to === null ? $data['account_id'] : null, 'to_wallet_id' => $to, 'state' => FreeWithdrawal::WAY, 'minor' => $minor, 'fee_minor' => $fee, 'left_on' => $data['left_on'],
                'reference' => $data['reference'] ?? null, 'note' => $data['note'] ?? null, 'form_key' => $key, 'created_by' => $userId])->save();
            self::audit($row, 'sent');

            return isset($data['arrived']) ? self::arrive($row, $data['arrived'], $userId) : $row;
        });
    }

    /**
     * It came. Sums in paisa; none of them for another wallet.
     *
     * @param  array{came_on: string, got?: ?int, fee?: ?int, tax?: ?int, fee_minor?: ?int, certificate_no?: ?string, paper_on?: ?string, sure?: bool}  $data
     *
     * @throws VoucherException
     */
    public static function arrive(FreeWithdrawal $withdrawal, array $data, string $userId): FreeWithdrawal
    {
        return DB::transaction(function () use ($withdrawal, $data, $userId) {
            $wallets = Wallets::lockMany(array_values(array_filter([(string) $withdrawal->wallet_id, $withdrawal->to_wallet_id])));
            $row = self::locked($withdrawal);

            if ($row->state === FreeWithdrawal::ARRIVED) {
                return $row;
            }

            $row->state === FreeWithdrawal::WAY || Wallets::refuse('not_on_way');
            $wallet = $wallets[(string) $row->wallet_id];
            $business = Business::query()->findOrFail($row->business_id);
            $data['came_on'] >= $row->left_on->toDateString() || Wallets::refuse('before_left', ['day' => Display::date($row->left_on)], 'came_on');
            $feeMinor = (int) ($data['fee_minor'] ?? $row->fee_minor);
            ($feeMinor >= 0 && $feeMinor < $row->minor) || Wallets::refuse('fee_bigger', [], 'fee');
            $booked = Wallets::worth($wallet, $row->minor, $data['came_on'], $row);
            $feeBooked = $feeMinor > 0 ? Wallets::share($booked, $feeMinor, $row->minor) : 0;
            $toWallet = $row->to_wallet_id === null ? null : $wallets[(string) $row->to_wallet_id];
            [$got, $fee, $tax] = $toWallet !== null ? [$booked - $feeBooked, 0, 0] : [(int) ($data['got'] ?? 0), (int) ($data['fee'] ?? 0), (int) ($data['tax'] ?? 0)];
            ($got > 0 && $fee >= 0 && $tax >= 0) || Wallets::refuse('got', [], 'got');
            self::plausible($wallet, $got + $fee + $tax, $booked - $feeBooked, $row->minor - $feeMinor, (bool) ($data['sure'] ?? false));

            $pay = fn (string $account, int $sum, string $words) => ['line_kind' => VoucherLine::PAYMENT, 'account_id' => WalletBook::account($business, $account), 'amount_paisa' => $sum, 'description' => __('free_money.lines.'.$words, [], 'bn')];
            $credit = fn (string $account, int $sum, string $words) => ['line_kind' => VoucherLine::ACCOUNT, 'side' => 'credit', 'account_id' => WalletBook::account($business, $account), 'amount_paisa' => $sum, 'description' => mb_substr($wallet->label().': '.__('free_money.lines.'.$words, [], 'bn'), 0, 190)];
            $gain = $got + $fee + $tax + $feeBooked - $booked;
            $lines = [$credit(WalletBook::HELD, $booked, 'left')];
            $gain > 0 && $lines[] = $credit(WalletBook::GAINED, $gain, 'gained');
            $lines[] = $pay($toWallet !== null ? WalletBook::HELD : (string) $row->account_id, $got, 'got');
            $fee + $feeBooked > 0 && $lines[] = $pay(WalletBook::MOVE_FEE, $fee + $feeBooked, 'fee');
            $tax > 0 && $lines[] = $pay(WalletBook::TAX, $tax, 'tax');
            $gain < 0 && $lines[] = $pay(WalletBook::LOST, -$gain, 'lost');

            $voucher = Vouchers::create($business, 'free_withdraw', ['voucher_date' => $data['came_on'], 'notes' => mb_substr(implode(', ', array_filter([$wallet->label().' → '.$row->toLabel(), $row->reference, $row->note])), 0, 200), 'meta' => ['free_withdrawal_id' => (string) $row->getKey()]], $lines, $userId);

            Wallets::out($wallet, $row->minor, $booked, $voucher, ['kind' => $toWallet !== null ? 'transfer' : 'withdraw', 'words' => $row->toLabel()]);
            $toWallet !== null && Wallets::in($toWallet, $row->minor - $feeMinor, $got, $voucher, ['kind' => 'transfer', 'words' => $wallet->label()]);
            $row->forceFill(['state' => FreeWithdrawal::ARRIVED, 'came_on' => $data['came_on'], 'fee_minor' => $feeMinor, 'got_paisa' => $got, 'fee_paisa' => $fee, 'tax_paisa' => $tax, 'booked_paisa' => $booked, 'voucher_id' => $voucher->getKey()]
                + ($toWallet !== null ? [] : ['certificate_no' => $data['certificate_no'] ?? $row->certificate_no, 'paper_on' => $data['paper_on'] ?? null]))->save();

            return $row;
        });
    }

    /** The bank's certificate, its day, a reference: also long after the money came. @param array{certificate_no?: ?string, paper_on?: ?string, reference?: ?string, note?: ?string} $data */
    public static function papers(FreeWithdrawal $withdrawal, array $data): FreeWithdrawal
    {
        return DB::transaction(function () use ($withdrawal, $data) {
            $row = self::locked($withdrawal);
            $row->state !== FreeWithdrawal::CANCELLED || Wallets::refuse('not_on_way');
            $had = $row->paper_on !== null;
            $row->forceFill(array_intersect_key($data, array_flip(['certificate_no', 'paper_on', 'reference', 'note'])))->save();
            $had !== ($row->paper_on !== null) && self::audit($row, $had ? 'paper_missing' : 'paper');

            return $row;
        });
    }

    /** It never went, or was written by mistake; only while it is on the way. What arrived is taken back with its voucher. */
    public static function cancel(FreeWithdrawal $withdrawal, string $why): FreeWithdrawal
    {
        return DB::transaction(function () use ($withdrawal, $why) {
            Wallets::lock($withdrawal->wallet);
            $row = self::locked($withdrawal);

            if ($row->state === FreeWithdrawal::CANCELLED) {
                return $row;
            }

            $row->state === FreeWithdrawal::WAY || Wallets::refuse('arrived_already');
            $row->forceFill(['state' => FreeWithdrawal::CANCELLED, 'note' => mb_substr(implode('; ', array_filter([$row->note, $why])), 0, 200)])->save();
            self::audit($row, 'cancelled');

            return $row;
        });
    }

    /** The rate the bank or the service gave: all the taka for what was sent on. Null while it is on the way or for another wallet. */
    public static function rate(FreeWithdrawal $row): ?string
    {
        return $row->state !== FreeWithdrawal::ARRIVED || $row->to_wallet_id !== null ? null : Fx::rate($row->got_paisa + $row->fee_paisa + $row->tax_paisa, $row->sentMinor());
    }

    private static function target(FreeWallet $from, ?string $accountId, ?FreeWallet $to): void
    {
        if ($to !== null) {
            ((string) $to->business_id === (string) $from->business_id && $to->active && (string) $to->getKey() !== (string) $from->getKey()) || Wallets::refuse('to', [], 'to');
            $to->currency === $from->currency || Wallets::refuse('other_currency', ['wallet' => $to->label()], 'to');

            return;
        }

        $account = blank($accountId) ? null : Account::query()->withoutGlobalScope('business')->where('business_id', $from->business_id)->where('is_payment_account', true)->find($accountId);
        ($account !== null && $account->isActive()) || Wallets::refuse('to', [], 'to');
    }

    /** Less than half or more than twice what the money stood at is most often a slip of the pen: a yes is asked. */
    private static function plausible(FreeWallet $wallet, int $got, int $stood, int $minor, bool $sure): void
    {
        if (! $sure && ($got * 2 < $stood || $got > $stood * 2)) {
            Wallets::refuse('far_off', ['rate' => Fx::showRate(Fx::rate($got, $minor), $wallet->currency), 'stood' => Fx::showRate(Fx::rate($stood, $minor), $wallet->currency)], 'sure');
        }
    }

    private static function locked(FreeWithdrawal $withdrawal): FreeWithdrawal
    {
        return FreeWithdrawal::query()->withoutGlobalScope('business')->whereKey($withdrawal->getKey())->lockForUpdate()->firstOrFail();
    }

    private static function audit(FreeWithdrawal $row, string $event): void
    {
        Audit::record('service.freelance.withdrawal.'.$event, $row, summary: __('free_money.audit.withdrawal_'.$event, ['wallet' => (string) $row->wallet?->label()], 'bn'), business: Business::query()->find($row->business_id));
    }
}
