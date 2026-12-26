<?php

namespace App\Modules\SiteDeliveries\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\BuildGoods\Support\BuildSettings;
use App\Modules\Sales\Support\SalesBook;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;
use App\Support\FieldRules;

/** M64.03 Straight from the company to the site: what was bought, for whom, what both paid, and the vehicle. Added by hand (batch 38). */
class StraightRequest extends FormRequest
{
    use VehicleRules;

    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['lines.*.qty', 'lines.*.rate', 'lines.*.buy', 'paid', 'bought_paid', 'hire', 'charge'];
    }

    protected function textFields(): array
    {
        return ['supplier_name', 'memo_no', 'vehicle_number', 'driver_name', 'note', 'hire_party_name', 'over', 'override_reason'];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();
        $this->dayDigits();
        $lines = is_array($this->input('lines')) ? array_filter($this->input('lines'), 'is_array') : [];
        $this->merge(['lines' => array_filter($lines, fn (array $l) => filled($l['what'] ?? null) || filled($l['qty'] ?? null))]);
    }

    public function rules(): array
    {
        $accounts = FieldRules::oneOf(array_keys(SalesBook::paymentAccounts(CurrentBusiness::get())));

        return ['day' => ['required', ...FieldRules::businessDate()]] + $this->vehicleRules() + $this->hireRules() + [
            'form_key' => ['required', 'uuid'], 'site_id' => ['required', 'uuid'],
            'supplier_id' => ['nullable', 'required_without:supplier_name', 'uuid', $this->mine()], 'supplier_name' => Access::allows('core.party.party.create') ? ['nullable', 'min:2', ...FieldRules::shortText(100)] : ['exclude'], 'memo_no' => ['nullable', ...FieldRules::shortText(40)],
            'lines' => ['required', 'array', 'max:'.(int) BuildSettings::get('lines')], 'lines.*.what' => ['required', 'string', 'max:80', 'regex:/^[0-9a-f-]{36}:[0-9a-f-]{36}$/'], 'lines.*.qty' => ['required', ...FieldRules::quantity()],
            'lines.*.rate' => ['nullable', ...FieldRules::money()], 'lines.*.buy' => ['nullable', ...FieldRules::money()],
            'bought_pay' => ['required', ...FieldRules::oneOf(['full', 'part', 'none'])], 'bought_paid' => ['nullable', ...FieldRules::money()], 'bought_account_id' => ['nullable', ...$accounts],
            'paid' => ['nullable', ...FieldRules::moneyOrZero()], 'payment_account_id' => ['nullable', ...$accounts],
        ];
    }

    public function messages(): array
    {
        return ['lines.required' => __('build_goods.errors.lines'), 'lines.*.what.required' => __('build_goods.errors.goods'), 'lines.*.what.regex' => __('build_goods.errors.goods'), 'lines.*.qty.required' => __('site_credits.errors.qty'), 'supplier_id.required_without' => __('site_deliveries.errors.supplier')];
    }
}
