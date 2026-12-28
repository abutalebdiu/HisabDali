<?php

namespace App\Modules\MfsCommissions\Support;

use App\Models\Business;
use App\Models\VoucherLine;
use App\Modules\Cashbook\Support\MoneyAccounts;
use App\Modules\Ledger\Support\SystemAccounts;
use App\Modules\MfsCommissions\Models\MfsCommission;
use App\Modules\MfsDays\Support\Days;
use App\Modules\MfsFloats\Support\Drawer;
use App\Modules\MfsFloats\Support\MfsException;
use App\Modules\Vouchers\Support\VoucherException;
use App\Modules\Vouchers\Support\Vouchers;
use App\Support\Display;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * M65.03 The only writer of mfs_commissions: commission that came later in one
 * sum, for some days of one company.
 *
 *     mfs_commission: Dr float, cash or bank / Cr 4994
 *
 * Whether it stands is read from its voucher, so it can be taken back from
 * any page. Added by hand (batch 39).
 */
final class Received
{
    /**
     * @param  array{float_id: string, account_id: ?string, amount_paisa: int, from_on: string, to_on: string, came_on: string, key: string, again: bool}  $form
     *
     * @throws MfsException float, account, days, again, at_once_too, day_closed|\App\Modules\Vouchers\Support\VoucherException|\App\Modules\Ledger\Support\PostingException
     */
    public static function write(Business $business, array $form, string $userId): MfsCommission
    {
        return DB::transaction(function () use ($business, $form, $userId) {
            Drawer::of($business, lock: true); // what every writer of these books locks first
            $mine = fn () => MfsCommission::query()->withoutGlobalScope('business')->where('business_id', $business->getKey());

            if ($found = $mine()->where('form_key', $form['key'])->first()) {
                // The same form with another sum in it (the back button) must not vanish.
                [(string) $found->float_id, (int) $found->amount_paisa, $found->from_on->toDateString(), $found->to_on->toDateString()] === [$form['float_id'], $form['amount_paisa'], $form['from_on'], $form['to_on']] || throw new MfsException('form_used', [], 'form_key', 'mfs_entries');

                return $found;
            }

            $float = RateBook::float($business, $form['float_id']);
            $form['from_on'] <= $form['to_on'] && $form['to_on'] <= $form['came_on'] || throw RateBook::refuse('days', 'to_on');
            $account = $form['account_id'] ?: (string) $float->account_id;
            MoneyAccounts::query($business)->whereKey($account)->exists() || throw RateBook::refuse('account', 'account_id');
            self::mustBeOpen($business, $form['came_on'], 'came_on');
            $form['again'] || ! $mine()->standing()->where('float_id', $float->getKey())->where('from_on', '<=', $form['to_on'])->where('to_on', '>=', $form['from_on'])->exists() || throw RateBook::refuse('again', 'again');
            // Came with the transactions of these days already: the same money is not written twice unseen.
            $form['again'] || ! DB::table('mfs_entries')->where('business_id', $business->getKey())->where('float_id', $float->getKey())->whereNull('undone_at')->whereBetween('day', [$form['from_on'], $form['to_on']])->whereRaw('commission_paisa > coalesce(taken_paisa, amount_paisa) - amount_paisa')->exists() || throw RateBook::refuse('at_once_too', 'again');

            $line = fn (string $id, string $side) => ['line_kind' => VoucherLine::ACCOUNT, 'account_id' => $id, 'side' => $side, 'amount_paisa' => $form['amount_paisa']];
            $voucher = Vouchers::create($business, 'mfs_commission', ['voucher_date' => $form['came_on'], 'meta' => ['mfs_from' => $form['from_on'], 'mfs_to' => $form['to_on']]], [$line($account, 'debit'), $line((string) SystemAccounts::ensure($business, '4994')->getKey(), 'credit')], $userId);
            $row = new MfsCommission;
            $row->forceFill(['business_id' => $business->getKey(), 'float_id' => $float->getKey(), 'account_id' => $account, 'voucher_id' => $voucher->getKey(), 'amount_paisa' => $form['amount_paisa'], 'from_on' => $form['from_on'], 'to_on' => $form['to_on'], 'came_on' => $form['came_on'], 'form_key' => $form['key'], 'created_by' => $userId])->save();

            return $row->setRelation('float', $float)->setRelation('voucher', $voucher);
        });
    }

    /** @throws VoucherException */
    public static function undo(MfsCommission $row, string $reason, string $userId): void
    {
        Vouchers::reverse($row->voucher()->firstOrFail(), $reason, $userId);
    }

    /** A day that is matched takes nothing new. @throws MfsException day_closed */
    public static function mustBeOpen(Business $business, string $day, string $field): void
    {
        Days::closedFrom($business, $day) && throw new MfsException('day_closed', ['day' => Display::date(Carbon::parse($day))], $field, 'mfs_entries');
    }
}
