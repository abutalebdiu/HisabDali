<?php

namespace App\Modules\TravelCosts\Support\Types;

use App\Models\Voucher;
use App\Modules\TravelCosts\Support\Costs;
use App\Modules\TravelPackages\Models\TravelGroup;
use App\Modules\Vouchers\Support\BaseVoucherType;
use App\Modules\Vouchers\Support\VoucherException;

/** M44.05 What the vouchers of the costs of a group share: they name the operation of a group of the same business, and only the accounts of journeys. [To confirm with the accountant, G4.] Added by hand (batch 28). */
abstract class TravelCostVoucher extends BaseVoucherType
{
    public function auditPrefix(): string
    {
        return 'service.travel.'.$this->key();
    }

    /** @throws VoucherException */
    protected function groupOrFail(Voucher $voucher): void
    {
        if ($voucher->operation_id === null || ! TravelGroup::query()->withoutGlobalScope('business')->where('business_id', $voucher->business_id)->where('operation_id', $voucher->operation_id)->exists()) {
            throw new VoucherException('travel_cost_group', __('travel_costs.errors.voucher_group'));
        }
    }

    /** The code of the account, one of $allowed. @param list<string>|null $allowed @throws VoucherException */
    protected function codeOf(Voucher $voucher, ?string $accountId, ?array $allowed = null): string
    {
        $code = (string) $this->account($voucher, $accountId)->code;

        if (! in_array($code, $allowed ?? [Costs::AHEAD, ...array_values(Costs::ACCOUNTS), Costs::LOST], true)) {
            throw new VoucherException('account_not_allowed', __('vouchers.errors.account_not_allowed'));
        }

        return $code;
    }

    /** @throws VoucherException */
    protected function sums(bool $fine): void
    {
        $fine || throw new VoucherException('travel_cost_sums', __('travel_costs.errors.voucher_sums'));
    }
}
