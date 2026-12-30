<?php

namespace App\Modules\ServicePlans\Support\Types;

/** YE · service_plan_end (service_plan_end.v1): a contract is over with visits that were not done: Dr 2160 with all that is left / Cr money given back, Cr 1100 what was not paid, Cr 4957 what stays with the provider. Added by hand (batch 48). */
final class ServicePlanEndType extends ContractType
{
    public function key(): string
    {
        return 'service_plan_end';
    }

    protected function accounts(): array
    {
        return [self::OWED => 'debit', self::KEPT => 'credit'];
    }

    protected function moneySide(): ?string
    {
        return 'credit';
    }

    protected function dueSide(): ?string
    {
        return 'credit';
    }

    /** The lines on the debit side are the sum of the voucher. */
    public function subtotalMode(): string
    {
        return 'debit_side';
    }
}
