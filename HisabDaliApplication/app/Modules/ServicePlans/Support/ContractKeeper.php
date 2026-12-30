<?php

namespace App\Modules\ServicePlans\Support;

use App\Models\Voucher;
use App\Modules\ServicePlans\Models\ContractPayment;
use App\Modules\ServicePlans\Models\ServiceContract;
use App\Modules\Vouchers\Support\VoucherException;
use App\Modules\Vouchers\Support\VoucherKeeper;

/**
 * M81.16 Vouchers of yearly contracts that are reversed, from whatever page:
 * a payment is undone on the contract too, and an early end is open again to
 * be settled. An end where nothing went back is not: nobody could settle it
 * again. The beginning, a visit and the end of the whole term follow the
 * contract and are not taken out alone. Added by hand (batch 48).
 */
final class ContractKeeper implements VoucherKeeper
{
    public static function beforeReverse(Voucher $voucher): void
    {
        if (in_array($voucher->voucher_type, ['service_plan', 'service_plan_visit'], true)) {
            self::refuse();
        }

        if (in_array($voucher->voucher_type, ['service_plan_pay', 'service_plan_end'], true) && ($c = self::contract($voucher)) !== null) {
            // What went back was worked out from what was paid, so the end goes first.
            if ($voucher->voucher_type === 'service_plan_end' ? $c->state !== ServiceContract::CANCELLED || (int) $c->back_paisa < 1 : $c->backIsSettled()) {
                self::refuse();
            }
        }
    }

    public static function afterReverse(Voucher $voucher): void
    {
        if ($voucher->voucher_type === 'service_plan_pay') {
            ContractPayment::query()->where('voucher_id', $voucher->getKey())->whereNull('undone_at')->update(['undone_at' => now(), 'undone_by' => auth()->id(), 'undone_why' => mb_substr((string) $voucher->reversal_reason, 0, 200), 'updated_at' => now()]);
            ($c = self::contract($voucher)) === null || ContractMoney::again($c);
        } elseif ($voucher->voucher_type === 'service_plan_end') {
            self::contract($voucher)?->forceFill(['end_voucher_id' => null, 'settled_at' => null, 'settled_by' => null, 'back_method' => null])->save();
        }
    }

    private static function contract(Voucher $voucher): ?ServiceContract
    {
        return ServiceContract::query()->whereKey(((array) $voucher->meta)['service_contract']['id'] ?? null)->where('business_id', $voucher->business_id)->lockForUpdate()->first();
    }

    private static function refuse(): never
    {
        throw new VoucherException('service_contract', __('service_contracts.errors.voucher'), ['field' => 'reason']);
    }
}
