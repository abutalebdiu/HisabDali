<?php

namespace App\Modules\ServicePlans\Support\Types;

use App\Modules\Sales\Support\SalesSettings;

/** YV · service_plan_visit (service_plan_visit.v1): a visit was done: Dr 2160 / Cr income of services, its share of the price. Added by hand (batch 48). */
final class ServicePlanVisitType extends ContractType
{
    public function key(): string
    {
        return 'service_plan_visit';
    }

    protected function accounts(): array
    {
        return [self::OWED => 'debit'] + array_fill_keys(self::income(), 'credit');
    }

    protected function moneySide(): ?string
    {
        return null;
    }

    protected function dueSide(): ?string
    {
        return null;
    }

    /** The lines on the debit side are the sum of the voucher. */
    public function subtotalMode(): string
    {
        return 'debit_side';
    }

    /** The accounts income of services can stand on, whatever the chart of the business (SalesSettings::incomeAccount). @return list<string> */
    private static function income(): array
    {
        return array_values(array_unique(array_filter(array_column([...array_values((array) SalesSettings::get('income_accounts')), ...array_values((array) SalesSettings::get('income_accounts_by_type'))], 'service'))));
    }
}
