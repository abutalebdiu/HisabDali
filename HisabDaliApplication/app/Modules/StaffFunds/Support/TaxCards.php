<?php

namespace App\Modules\StaffFunds\Support;

use App\Models\Business;
use App\Modules\Hr\Models\Employee;
use App\Modules\Payroll\Support\Structures;
use App\Modules\StaffFunds\Models\StaffTaxCard;
use App\Support\Audit\Audit;
use Illuminate\Support\Facades\DB;

/** M79.10 The only writer of staff_tax_cards. The change log says who changed whose card and which parts, never what stands on it. Added by hand (batch 26). */
final class TaxCards
{
    /** @param array<string, mixed> $data is_on, category, dependants, tin (left out = stays), told_year, investment_paisa, before_income_paisa, before_tax_paisa */
    public static function save(Employee $employee, array $data, string $userId): StaffTaxCard
    {
        return DB::transaction(function () use ($employee, $data, $userId) {
            Business::query()->whereKey($employee->business_id)->sharedLock()->first();
            $row = Employee::query()->withoutGlobalScope('business')->whereKey($employee->getKey())->lockForUpdate()->firstOrFail();
            Structures::notOwn($row, $userId, 'category');
            $card = StaffTaxCard::query()->withoutGlobalScope('business')->where('employee_id', $row->getKey())->first() ?? (new StaffTaxCard)->forceFill(['business_id' => $row->business_id, 'employee_id' => $row->getKey()]);
            $parts = array_keys(array_filter($data, fn ($v, $k) => (string) $card->getAttribute($k) !== (string) $v, ARRAY_FILTER_USE_BOTH));
            $card->forceFill($data + ['updated_by' => $userId])->save();
            $parts === [] || Audit::record('hr.fund.tax_card', $row, summary: __('staff_funds.audit.tax_card', ['name' => $row->auditLabel()], 'bn'), meta: ['parts' => $parts], business: (string) $row->business_id);

            return $card;
        });
    }
}
