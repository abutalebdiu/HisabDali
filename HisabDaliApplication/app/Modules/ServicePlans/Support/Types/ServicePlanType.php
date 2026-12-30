<?php

namespace App\Modules\ServicePlans\Support\Types;

/** YC · service_plan (service_plan.v1): a yearly contract begins: Dr 1100 the customer / Cr 2160, owed in visits. Not income yet. Added by hand (batch 48). */
final class ServicePlanType extends ContractType
{
    public function key(): string
    {
        return 'service_plan';
    }

    protected function accounts(): array
    {
        return [self::OWED => 'credit'];
    }

    protected function moneySide(): ?string
    {
        return null;
    }

    protected function dueSide(): ?string
    {
        return 'debit';
    }
}
