<?php

namespace App\Modules\DailyDeposits\Support;

use App\Models\Account;
use App\Models\Business;
use App\Models\Voucher;
use App\Modules\DailyDeposits\Models\DailyDay;
use App\Modules\DailyDeposits\Models\DailyDeposit;
use App\Modules\Ledger\Support\Money;
use App\Modules\Ledger\Support\PostingException;
use App\Modules\Ledger\Support\SystemAccounts;
use App\Modules\Parties\Models\Party;
use App\Modules\Vouchers\Support\VoucherException;
use App\Modules\Vouchers\Support\Vouchers;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M38.02 Money drivers hand in. Each amount is a voucher of its own
 * (daily_deposit) and one row here. Every row of the list has a key made
 * when the page was opened, so a button pressed twice, or a page sent
 * again, writes it once; the page also says what it had seen as handed in,
 * so two people do not write the same money from two phones.
 *
 * The only writer of daily_deposits but for the SMS (DepositSms). Added by
 * hand (batch 21).
 */
final class Deposits
{
    /**
     * Many rows of one day, each on its own: a bad one does not lose the others.
     *
     * @param  array<string, array{amount: int, account_id: string, key: string, seen: ?int}>  $rows  by id of the day row, amounts in paisa
     * @param  ?string  $late  why it is written now, when the day is over (M38.05)
     * @return array{saved: list<DailyDeposit>, before: int, errors: array<string, string>} before = already written by an earlier press
     */
    public static function many(Business $business, string $day, array $rows, ?string $userId, ?string $late = null): array
    {
        $out = ['saved' => [], 'before' => 0, 'errors' => []];
        $found = DailyDay::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('day', $day)->whereKey(array_keys($rows))->get()->keyBy(fn (DailyDay $r) => (string) $r->getKey());

        foreach ($rows as $id => $row) {
            try {
                $dayRow = $found->get((string) $id) ?? throw new DailyException('gone', [], 'day');
                $deposit = self::write($business, $dayRow, null, $day, $row['amount'], $row['account_id'], $row['key'], $userId, $row['seen'] ?? null, $late);
                $deposit->wasRecentlyCreated ? $out['saved'][] = $deposit : $out['before']++;
            } catch (DailyException|VoucherException|PostingException $e) {
                $out['errors'][(string) $id] = self::words($e);
            }
        }

        return $out;
    }

    /** Old money handed in on the driver's own page, for no vehicle and no day's due. @throws DailyException|VoucherException|PostingException */
    public static function old(Business $business, Party $party, string $day, int $amount, string $accountId, string $key, ?string $userId, ?string $late = null): DailyDeposit
    {
        return self::write($business, null, $party, $day, $amount, $accountId, $key, $userId, null, $late);
    }

    /** Taken back, with the reason; what the driver owes is as before. @throws DailyException|VoucherException|PostingException */
    public static function reverse(Business $business, DailyDeposit $deposit, string $reason, ?string $userId): void
    {
        DB::transaction(function () use ($business, $deposit, $reason, $userId) {
            DayBook::lock($business);
            $voucher = Voucher::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->findOrFail($deposit->voucher_id);

            if (! $voucher->isPosted()) {
                throw new DailyException('reversed_already', [], 'reason');
            }

            Vouchers::reverse($voucher, $reason, $userId);
        });
    }

    /** Accounts money can go to: active, not hidden; cash first. @return Collection<int, Account> */
    public static function accounts(string $businessId): Collection
    {
        return Account::query()->withoutGlobalScope('business')->where('business_id', $businessId)->pickable()->where('is_payment_account', true)->orderBy('code')->get();
    }

    /** The person's words for what the books or this module refused. */
    public static function words(DailyException|VoucherException|PostingException $e): string
    {
        return $e instanceof DailyException ? $e->userMessage() : (string) Vouchers::message($e);
    }

    // ------------------------------------------------------------------ steps

    private static function write(Business $business, ?DailyDay $dayRow, ?Party $party, string $day, int $amount, string $accountId, string $key, ?string $userId, ?int $seen, ?string $late): DailyDeposit
    {
        if (! Str::isUuid($key)) {
            throw new DailyException('form', [], 'amount');
        }

        if ($amount <= 0) {
            throw new DailyException('amount', [], 'amount');
        }

        return DB::transaction(function () use ($business, $dayRow, $party, $day, $amount, $accountId, $key, $userId, $seen, $late) {
            $business = DayBook::lock($business);
            $before = DailyDeposit::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('form_key', strtolower($key))->first();

            if ($before !== null) {
                return $before;
            }

            DailySettings::mustBeOpen($business, $day);
            $late = Backdated::mark($business, $day, $late);

            if ($dayRow !== null) {
                $dayRow = DailyDay::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->whereKey($dayRow->getKey())->with(['asset', 'party', 'deposits.voucher'])->lockForUpdate()->firstOrFail();

                if ($dayRow->state === DailyDay::DROPPED) {
                    throw new DailyException('gone', [], 'day');
                }

                // A variable target of a day the vehicle stood: there is no income to write.
                if ($dayRow->stood() && $dayRow->mode === DailyDay::VARIABLE) {
                    throw new DailyException('stood_variable', [], 'amount');
                }

                if ($seen !== null && $dayRow->paid() !== $seen) {
                    throw new DailyException('written_meanwhile', ['amount' => Money::show($dayRow->paid())], 'amount');
                }

                $party = $dayRow->party;
            }

            $kind = $dayRow?->depositKind() ?? DailyDeposit::DUE;

            // Money for a due that was given up: that is taken back first, or he would stand as paid ahead (M38.04).
            if ($kind === DailyDeposit::DUE && ($gone = LetOffs::writtenOff((string) $business->getKey(), [(string) $party->getKey()])) !== [] && $amount > max(0, DriverMoney::due((string) $business->getKey(), (string) $party->getKey()))) {
                throw new DailyException('write_off_first', ['amount' => Money::show(array_sum($gone))], 'amount');
            }

            $kind === DailyDeposit::INCOME && SystemAccounts::ensure($business, DailySettings::INCOME_ACCOUNT);

            $voucher = Vouchers::create($business, 'daily_deposit', [
                'voucher_date' => $day, 'party_id' => (string) $party->getKey(), 'asset_id' => $dayRow?->asset_id,
                'notes' => mb_substr($party->name.($dayRow === null ? '' : ', '.Roster::label($dayRow->asset)), 0, 200),
                'meta' => array_filter(['kind' => $kind, 'daily_day_id' => $dayRow === null ? null : (string) $dayRow->getKey(), 'shift' => $dayRow?->shift]),
            ], [['line_kind' => 'payment', 'account_id' => $accountId, 'amount_paisa' => $amount]], $userId);

            $deposit = new DailyDeposit;
            $deposit->forceFill([
                'business_id' => $business->getKey(), 'day' => $day, 'daily_deposit_day_id' => $dayRow?->getKey(), 'party_id' => $party->getKey(), 'asset_id' => $dayRow?->asset_id,
                'kind' => $kind, 'amount_paisa' => $amount, 'account_id' => $accountId, 'voucher_id' => $voucher->getKey(), 'form_key' => strtolower($key), 'created_by' => $userId,
            ] + $late + DepositSms::start($business, $party))->save();
            $late['late_days'] > 0 && Backdated::log($business, $deposit, 'daily_deposit', 'written', $day, $late['late_reason']);

            return $deposit->setRelation('voucher', $voucher)->setRelation('party', $party);
        });
    }
}
