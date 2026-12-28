<?php

namespace App\Modules\MfsRecharges\Support;

use App\Models\Business;
use App\Models\VoucherLine;
use App\Modules\Cashbook\Support\MoneyAccounts;
use App\Modules\Ledger\Support\SystemAccounts;
use App\Modules\MfsCommissions\Support\Received;
use App\Modules\MfsFloats\Models\MfsFloat;
use App\Modules\MfsFloats\Support\Drawer;
use App\Modules\MfsFloats\Support\MfsException;
use App\Modules\MfsRecharges\Models\RechargeLoad;
use App\Modules\Vouchers\Support\VoucherException;
use App\Modules\Vouchers\Support\Vouchers;
use Illuminate\Support\Facades\DB;

/**
 * M65.04 The only writer of recharge_loads: recharge balance is bought.
 *
 *     recharge_load: Dr recharge balance (what came) / Cr cash, bank or float
 *     (what was paid) / Cr 4994 (what came on top)
 *
 * Who brought it is not kept. Added by hand (batch 39).
 */
final class Loads
{
    /**
     * @param  array{float_id: string, account_id: string, paid_paisa: int, got_paisa: int, day: string, key: string}  $form
     *
     * @throws MfsException load_float, load_account, load_less, day_closed|\App\Modules\Vouchers\Support\VoucherException|\App\Modules\Ledger\Support\PostingException
     */
    public static function write(Business $business, array $form, string $userId): RechargeLoad
    {
        return DB::transaction(function () use ($business, $form, $userId) {
            Drawer::of($business, lock: true); // what every writer of these books locks first

            if ($found = RechargeLoad::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('form_key', $form['key'])->first()) {
                // The same form with another sum in it (the back button) must not vanish.
                [(string) $found->float_id, (int) $found->paid_paisa, (int) $found->got_paisa] === [$form['float_id'], $form['paid_paisa'], $form['got_paisa']] || throw new MfsException('form_used', [], 'form_key', 'mfs_entries');

                return $found;
            }

            $float = MfsFloat::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->find($form['float_id']);
            $float !== null && $float->isOpen() && $float->isRecharge() || throw self::refuse('load_float', 'float_id');
            (string) $float->account_id !== $form['account_id'] && MoneyAccounts::query($business)->whereKey($form['account_id'])->exists() || throw self::refuse('load_account', 'account_id');
            $top = $form['got_paisa'] - $form['paid_paisa'];
            $top >= 0 || throw self::refuse('load_less', 'got');
            Received::mustBeOpen($business, $form['day'], 'day');

            $line = fn (string $id, string $side, int $sum) => ['line_kind' => VoucherLine::ACCOUNT, 'account_id' => $id, 'side' => $side, 'amount_paisa' => $sum];
            $lines = [$line((string) $float->account_id, 'debit', $form['got_paisa']), $line($form['account_id'], 'credit', $form['paid_paisa'])];
            $top > 0 && $lines[] = $line((string) SystemAccounts::ensure($business, '4994')->getKey(), 'credit', $top);
            $voucher = Vouchers::create($business, 'recharge_load', ['voucher_date' => $form['day']], $lines, $userId);
            $row = new RechargeLoad;
            $row->forceFill(['business_id' => $business->getKey(), 'float_id' => $float->getKey(), 'account_id' => $form['account_id'], 'voucher_id' => $voucher->getKey(), 'paid_paisa' => $form['paid_paisa'], 'got_paisa' => $form['got_paisa'], 'day' => $form['day'], 'form_key' => $form['key'], 'created_by' => $userId])->save();

            return $row->setRelation('float', $float)->setRelation('voucher', $voucher);
        });
    }

    /** @throws VoucherException */
    public static function undo(RechargeLoad $load, string $reason, string $userId): void
    {
        Vouchers::reverse($load->voucher()->firstOrFail(), $reason, $userId);
    }

    public static function refuse(string $reason, string $field = 'form', array $values = []): MfsException
    {
        return new MfsException($reason, $values, $field, 'mfs_recharges');
    }
}
