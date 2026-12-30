<?php

namespace App\Modules\ServicePlans\Support\Types;

/** YM · service_plan_pay (service_plan_pay.v1): money for a contract: Dr money / Cr 1100 the customer. Added by hand (batch 48). */
final class ServicePlanPayType extends ContractType
{
    public function key(): string
    {
        return 'service_plan_pay';
    }

    protected function accounts(): array
    {
        return [self::DUE => 'credit'];
    }

    protected function moneySide(): ?string
    {
        return 'debit';
    }

    protected function dueSide(): ?string
    {
        return null;
    }
}
