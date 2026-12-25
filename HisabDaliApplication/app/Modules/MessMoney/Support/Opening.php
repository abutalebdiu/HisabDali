<?php

namespace App\Modules\MessMoney\Support;

use App\Models\Account;
use App\Models\Business;
use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\Ledger\Support\SystemAccounts;
use App\Modules\Mess\Models\MessMember;
use App\Modules\Mess\Support\Mess;
use App\Modules\Vouchers\Support\Vouchers;
use Illuminate\Support\Facades\DB;

/** M54.04 What stood between a member and the mess before HisabDali: the only writer of mess_start. Added by hand (batch 33). */
final class Opening
{
    /**
     * Paisa above 0: he had paid in so much; below 0: he owed; 0: nothing (takes an earlier one back). Setting the same
     * sum again changes nothing.
     */
    public static function set(MessMember $member, int $paisa, string $userId): ?Voucher
    {
        $business = Business::query()->findOrFail($member->business_id);
        SystemAccounts::ensure($business, Mess::ACCOUNT);

        return DB::transaction(function () use ($business, $member, $paisa, $userId) {
            Mess::lock($business);
            $old = self::of($member);

            if (self::sum($old) === $paisa) {
                return $old;
            }

            // Counted at the start of the running month, or on the day he came when that is later.
            $day = $old === null ? max(Mess::thisMonth().'-01', min(Mess::today(), $member->joined_on->toDateString())) : substr((string) $old->getRawOriginal('voucher_date'), 0, 10);
            Months::needOpen($business, $day, 'start');
            $header = ['voucher_date' => $day, 'party_id' => $member->party_id];
            $lines = [['line_kind' => VoucherLine::ACCOUNT, 'account_id' => (string) Account::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('code', Mess::ACCOUNT)->value('id'),
                'amount_paisa' => abs($paisa), 'side' => $paisa > 0 ? 'credit' : 'debit']];
            $why = (string) __('mess_money.reasons.start', [], 'bn');

            if ($paisa === 0) {
                Vouchers::reverse($old, $why, $userId);

                return null;
            }

            return $old === null ? Vouchers::create($business, 'mess_start', $header, $lines, $userId) : Vouchers::correct($old, $why, $header, $lines, $userId);
        });
    }

    /** What was set for this person, in paisa (above 0 = he had paid in). */
    public static function get(MessMember $member): int
    {
        return self::sum(self::of($member));
    }

    private static function of(MessMember $member): ?Voucher
    {
        return Voucher::query()->withoutGlobalScope('business')->where('business_id', $member->business_id)->where('voucher_type', 'mess_start')->where('party_id', $member->party_id)->where('status', Voucher::POSTED)->with('lines')->latest('created_at')->first();
    }

    private static function sum(?Voucher $voucher): int
    {
        return $voucher === null ? 0 : (int) $voucher->total_paisa * ($voucher->lines->first()?->side === 'debit' ? -1 : 1);
    }
}
