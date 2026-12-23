<?php

namespace App\Modules\ChargingGarage\Support;

use App\Models\Account;
use App\Models\Business;
use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\Ledger\Support\Money;
use App\Modules\Ledger\Support\PostingException;
use App\Modules\Ledger\Support\SystemAccounts;
use App\Modules\Parties\Support\CreditLimit;
use App\Modules\Vouchers\Support\VoucherException;
use App\Modules\Vouchers\Support\Vouchers;
use Illuminate\Support\Collection;

/** M40.04 The one place that writes a charge_bill voucher, for a night (Logs) and for a month (MonthBills). Added by hand (batch 26). */
final class Bill
{
    /**
     * @param  list<array{0: string, 1: int}>  $lines  words and paisa, above zero
     * @param  int  $paid  taken now, at most the sum of the lines
     * @param  array<string, string>  $meta
     *
     * @throws ChargingException paid_more, once_pays, account
     */
    public static function write(Business $business, ?string $partyId, string $day, array $lines, int $paid, ?string $accountId, string $notes, array $meta, ?string $userId): Voucher
    {
        $total = array_sum(array_column($lines, 1));

        if ($paid < 0 || $paid > $total) {
            throw new ChargingException('paid_more', ['amount' => Money::show($total)], 'paid');
        }
        if ($partyId === null && $paid !== $total) {
            throw new ChargingException('once_pays', [], 'paid_by');
        }
        if ($paid > 0 && ! self::accounts((string) $business->getKey())->contains(fn (Account $a) => (string) $a->getKey() === (string) $accountId)) {
            throw new ChargingException('account', [], 'account_id');
        }

        $income = (string) SystemAccounts::ensure($business, ChargingSettings::INCOME_ACCOUNT)->getKey();
        $rows = array_map(fn (array $line) => ['line_kind' => VoucherLine::ACCOUNT, 'account_id' => $income, 'amount_paisa' => $line[1], 'description' => mb_substr($line[0], 0, 190)], $lines);
        $paid > 0 && $rows[] = ['line_kind' => VoucherLine::PAYMENT, 'account_id' => $accountId, 'amount_paisa' => $paid];
        // The battery is charged already, so a limit is only marked, as with sales from the phone.
        $credit = CreditLimit::check($business, $partyId, $total - $paid, $userId, null, false);

        return Vouchers::create($business, 'charge_bill', [
            'voucher_date' => $day, 'party_id' => $partyId, 'notes' => mb_substr($notes, 0, 200), 'meta' => $meta + ($credit === null ? [] : [CreditLimit::FLAG => $credit]), 'flags' => $credit === null ? [] : [CreditLimit::FLAG],
        ], $rows, $userId);
    }

    /** Accounts money can go to; cash first. @return Collection<int, Account> */
    public static function accounts(string $businessId): Collection
    {
        return Account::query()->withoutGlobalScope('business')->where('business_id', $businessId)->pickable()->where('is_payment_account', true)->orderBy('code')->get();
    }

    /** The person's words for what the books or this module refused. */
    public static function words(ChargingException|VoucherException|PostingException $e): string
    {
        return $e instanceof ChargingException ? $e->userMessage() : (string) Vouchers::message($e);
    }
}
