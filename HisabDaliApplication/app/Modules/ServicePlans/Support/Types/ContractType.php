<?php

namespace App\Modules\ServicePlans\Support\Types;

use App\Modules\SalonPackages\Support\Types\SalonPlanType;

/**
 * M81.16 The vouchers of yearly contracts go the way of packages paid ahead
 * (SalonPlanType): the price is owed in visits (2160) from the day the
 * contract begins, and what is not paid yet stands on 1100 of the customer.
 * [To confirm with the accountant.] Added by hand (batch 48).
 */
abstract class ContractType extends SalonPlanType
{
    public function auditPrefix(): string
    {
        return 'commerce.service.'.$this->key();
    }
}
