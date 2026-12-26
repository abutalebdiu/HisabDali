<?php

namespace App\Modules\SackAdvances\Support;

use App\Models\Account;
use App\Models\Business;
use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\Ledger\Support\SystemAccounts;
use App\Modules\SackAdvances\Models\SackAdvance;
use App\Modules\SackAdvances\Models\SackAdvanceStep;
use App\Modules\Vouchers\Support\Vouchers;
use Illuminate\Support\Facades\DB;

/**
 * M61.04 Money of a lender in the hands of the storage (account 2240, by
 * lender), read from the ledger each time. Never more goes out than of this
 * lender's money is there: held() is asked behind a lock of the lender. Only
 * here a voucher lender_money is made; one from anywhere else is refused by
 * its type. Added by hand (batch 37).
 */
final class LenderMoney
{
    private static bool $writing = false;

    /** Of one lender, in paisa: came less went. */
    public static function held(Business|string $b, string $lenderId): int
    {
        return self::all($b, $lenderId)[$lenderId] ?? 0;
    }

    /** By lender. @return array<string, int> */
    public static function all(Business|string $b, ?string $lenderId = null): array
    {
        return DB::table('ledger_lines as l')->join('accounts as a', 'a.id', '=', 'l.account_id')->where('l.business_id', $b instanceof Business ? $b->getKey() : $b)->where('a.code', LenderMoneyType::HELD)->whereNotNull('l.party_id')
            ->when($lenderId !== null, fn ($q) => $q->where('l.party_id', $lenderId))->groupBy('l.party_id')->selectRaw('l.party_id, sum(l.credit) - sum(l.debit) as net')->pluck('net', 'party_id')->map(fn ($n) => (int) $n)->all();
    }

    /** One writer for the money of one lender at a time, until the transaction ends. */
    public static function lock(string $lenderId): void
    {
        DB::select('select pg_advisory_xact_lock(hashtext(?))', ['lender_money:'.$lenderId]);
    }

    /** Is LenderMoney writing right now? Asked by the voucher type. */
    public static function writing(): bool
    {
        return self::$writing;
    }

    /** The voucher of one step; no name and no sum in its words. @param string $kind a key of SackAdvanceStep::MONEY @throws AdvanceException not_held, account */
    public static function write(Business $b, SackAdvance $a, string $kind, int $paisa, string $day, string $accountId, ?string $userId): Voucher
    {
        self::lock((string) $a->lender_party_id);
        $way = SackAdvanceStep::MONEY[$kind];

        if ($way === 'out' && self::held($b, (string) $a->lender_party_id) < $paisa) {
            throw new AdvanceException('not_held', [], 'amount');
        }

        Account::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->pickable()->where('is_payment_account', true)->whereKey($accountId)->exists() || throw new AdvanceException('account', [], 'account_id');
        self::$writing = true;

        try {
            return Vouchers::create($b, 'lender_money', ['voucher_date' => $day, 'party_id' => (string) $a->lender_party_id, 'notes' => (string) __('sack_advances.papers.'.$kind, ['no' => $a->number], 'bn'), 'meta' => ['way' => $way, 'step' => $kind, 'sack_advance_id' => (string) $a->getKey()]], [
                ['line_kind' => VoucherLine::ACCOUNT, 'account_id' => (string) SystemAccounts::ensure($b, LenderMoneyType::HELD)->getKey(), 'amount_paisa' => $paisa],
                ['line_kind' => VoucherLine::PAYMENT, 'account_id' => $accountId, 'amount_paisa' => $paisa],
            ], $userId);
        } finally {
            self::$writing = false;
        }
    }
}
