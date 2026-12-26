<?php

namespace App\Modules\SiteDeliveries\Requests;

use App\Modules\BuildGoods\Support\BuildSettings;
use App\Modules\Sales\Support\SalesBook;
use App\Modules\SiteDeliveries\Models\SiteDelivery;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;
use App\Support\BanglaInput;
use App\Support\FieldRules;
use Illuminate\Validation\Rule;

/** M64.03 What the forms of a delivery share: vehicle, driver and hire. Added by hand (batch 38). */
trait VehicleRules
{
    /** @return array<string, list<mixed>> */
    protected function vehicleRules(): array
    {
        return [
            'day' => ['required', ...FieldRules::planDate(), 'before_or_equal:'.now('Asia/Dhaka')->addDays((int) BuildSettings::get('plan_days'))->toDateString()],
            'vehicle' => ['nullable', ...FieldRules::oneOf(SiteDelivery::VEHICLES)], 'vehicle_number' => ['nullable', ...FieldRules::shortText(40)],
            'driver_name' => ['nullable', ...FieldRules::shortText(80)], 'driver_party_id' => ['nullable', 'uuid', $this->mine()], 'note' => ['nullable', ...FieldRules::shortText(200)],
        ];
    }

    /** @return array<string, list<mixed>> */
    protected function hireRules(bool $needed = false): array
    {
        $over = Access::allows('commerce.hardware.site.manage') ? ['nullable', 'min:3', ...FieldRules::shortText(200)] : ['exclude'];

        // Who may not write expenses writes no hire; a bill to the customer is a sale.
        if (! Access::allows('core.ledger.expense.create')) {
            return ['hire_by' => ['exclude']];
        }

        return [
            'hire_by' => [$needed ? 'required' : 'nullable', ...FieldRules::oneOf(array_values(array_diff(SiteDelivery::BEARERS, Access::allows('core.sales.sale.create') ? [] : ['bill'])))], 'hire' => ['nullable', ...FieldRules::moneyOrZero()], 'charge' => ['nullable', ...FieldRules::moneyOrZero()],
            'hire_pay' => ['nullable', ...FieldRules::oneOf(['now', 'owed'])], 'hire_account_id' => ['nullable', ...FieldRules::oneOf(array_keys(SalesBook::paymentAccounts(CurrentBusiness::get())))],
            'hire_party_id' => ['nullable', 'uuid', $this->mine()], 'hire_party_name' => Access::allows('core.party.party.create') ? ['nullable', 'min:2', ...FieldRules::shortText(100)] : ['exclude'],
            'over' => $over, 'override_reason' => ['nullable', ...FieldRules::shortText(200)],
        ];
    }

    protected function dayDigits(): void
    {
        $this->merge(['day' => is_string($this->input('day')) ? trim((string) BanglaInput::digits($this->input('day'))) : $this->input('day')]);
    }

    protected function mine(): \Illuminate\Validation\Rules\Exists
    {
        return Rule::exists('parties', 'id')->where('business_id', CurrentBusiness::id());
    }

    public function attributes(): array
    {
        $f = array_map(strval(...), (array) __('site_deliveries.fields'));

        return $f + ['lines.*' => $f['qty'], 'lines.*.what' => __('site_credits.give.fields.what'), 'lines.*.qty' => $f['qty'], 'lines.*.rate' => __('site_credits.give.fields.rate'), 'lines.*.buy' => __('site_credits.give.fields.buy'), 'over' => __('site_credits.sale.over'), 'override_reason' => __('site_credits.give.fields.override_reason')];
    }
}
