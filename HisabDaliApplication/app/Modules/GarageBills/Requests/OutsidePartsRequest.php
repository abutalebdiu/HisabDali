<?php

namespace App\Modules\GarageBills\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\GarageBills\Support\OutsideParts;
use App\Modules\GarageJobs\Support\Settings;
use App\Modules\Ledger\Support\Money;
use App\Support\Access\CurrentBusiness;
use App\Support\FieldRules;
use Illuminate\Validation\Rule;

/** M84.03 Parts bought at one shop for one or more jobs; an empty row is left out. Added by hand (batch 47). */
class OutsidePartsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['paid', 'rows.*.qty', 'rows.*.cost', 'rows.*.price'];
    }

    protected function mobileFields(): array
    {
        return ['shop_mobile'];
    }

    protected function textFields(): array
    {
        return ['shop_name', 'rows.*.name'];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();
        $said = fn ($r) => is_array($r) && array_filter(array_intersect_key($r, ['line_id' => 1, 'name' => 1, 'cost' => 1, 'price' => 1]), filled(...)) !== [];
        // The number of the row stays, so that a message stands at its own row.
        $this->merge(['rows' => array_filter((array) $this->input('rows', []), $said)]);
    }

    public function rules(): array
    {
        $most = 'max:'.Settings::get('price_max_taka');

        return [
            'form_key' => ['required', 'uuid'], 'day' => ['required', ...FieldRules::businessDate()], 'pay' => ['required', 'string', 'in:now,part,later'], 'paid' => ['nullable', 'required_if:pay,part', ...FieldRules::money(), $most],
            'party_id' => ['nullable', 'uuid'], 'shop_name' => ['nullable', 'min:2', ...FieldRules::shortText(100)], 'shop_mobile' => ['nullable', ...FieldRules::mobile()],
            'account_id' => ['nullable', 'uuid', Rule::exists('accounts', 'id')->where('business_id', CurrentBusiness::id())->where('is_payment_account', true)->where('status', 'active')],
            'rows' => ['required', 'array', 'max:'.OutsideParts::ROWS_MAX], 'rows.*.job_id' => ['nullable', 'required_without:rows.*.line_id', 'uuid'], 'rows.*.line_id' => ['nullable', 'uuid'], 'rows.*.name' => ['nullable', 'required_without:rows.*.line_id', ...FieldRules::shortText(120)],
            'rows.*.qty' => ['nullable', ...FieldRules::quantity()], 'rows.*.cost' => ['required', ...FieldRules::money(), $most], 'rows.*.price' => ['nullable', ...FieldRules::moneyOrZero(), $most],
        ];
    }

    public function messages(): array
    {
        return ['rows.required' => __('garage_bills.errors.no_rows'), 'rows.*.job_id.required_without' => __('garage_bills.errors.job'), 'rows.*.name.required_without' => __('garage_bills.errors.name')];
    }

    public function attributes(): array
    {
        $f = (array) __('garage_bills.fields');

        return $f + ['rows.*.job_id' => $f['job_id'], 'rows.*.line_id' => $f['line_id'], 'rows.*.name' => $f['name'], 'rows.*.qty' => $f['qty'], 'rows.*.cost' => $f['cost'], 'rows.*.price' => $f['price']];
    }

    /** As OutsideParts::buy() takes it. @return array<string, mixed> */
    public function details(): array
    {
        $v = $this->validated();
        $rows = array_map(fn (array $r) => ['job_id' => $r['job_id'] ?? null, 'line_id' => $r['line_id'] ?? null, 'name' => $r['name'] ?? null, 'qty' => filled($r['qty'] ?? null) ? (string) $r['qty'] : null, 'cost_paisa' => Money::toPaisa((string) $r['cost']), 'price_paisa' => filled($r['price'] ?? null) ? Money::toPaisa((string) $r['price']) : null], $v['rows']);

        return ['owed' => $v['pay'] === 'later', 'paid_paisa' => $v['pay'] === 'part' ? Money::toPaisa((string) $v['paid']) : null, 'rows' => $rows] + $v;
    }
}
