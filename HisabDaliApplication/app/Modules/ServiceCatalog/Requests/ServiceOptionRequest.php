<?php

namespace App\Modules\ServiceCatalog\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Ledger\Support\Money;
use App\Support\FieldRules;
use Illuminate\Validation\Rule;

/** M81.01 One option of a service; amounts are typed in taka, in Bangla or English digits. Added by hand (batch 22). */
class ServiceOptionRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Who may change services is checked on the route (permission middleware).
        return true;
    }

    protected function numericFields(): array
    {
        return ['min_price', 'max_price', 'suggest_price', 'position'];
    }

    protected function textFields(): array
    {
        return ['name_bn', 'name_en'];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();
        $this->merge(['is_active' => $this->boolean('is_active')]);
    }

    public function rules(): array
    {
        $over = fn (string ...$fields) => array_map(fn (string $f) => 'gte:'.$f, array_values(array_filter($fields, fn (string $f) => filled($this->input($f)))));

        return [
            'name_bn' => ['required', ...FieldRules::shortText(80)],
            'name_en' => ['required', ...FieldRules::shortText(80)],
            'min_price' => ['nullable', ...FieldRules::money()],
            'max_price' => ['nullable', ...FieldRules::money(), ...$over('min_price')],
            'suggest_price' => ['nullable', ...FieldRules::money(), ...$over('min_price'), Rule::when(filled($this->input('max_price')), 'lte:max_price')],
            // Empty: as its kind (M81.13, batch 24).
            'goods_list' => ['nullable', ...FieldRules::oneOf(['yes', 'no'])],
            'position' => ['required', ...FieldRules::count(0, 9999)],
            'is_active' => ['required', 'boolean'],
        ];
    }

    /** @return array<string, mixed> as the table keeps it */
    public function columns(): array
    {
        $paisa = fn (string $field) => filled($this->validated($field)) ? Money::toPaisa((string) $this->validated($field)) : null;

        return ['name_bn' => $this->validated('name_bn'), 'name_en' => $this->validated('name_en'), 'position' => (int) $this->validated('position'), 'is_active' => $this->boolean('is_active'),
            'goods_list' => blank($this->validated('goods_list')) ? null : $this->validated('goods_list') === 'yes',
            'min_paisa' => $paisa('min_price'), 'max_paisa' => $paisa('max_price'), 'suggest_paisa' => $paisa('suggest_price')];
    }

    public function messages(): array
    {
        return ['max_price.gte' => __('service_catalog.errors.max_below_min'), 'suggest_price.gte' => __('service_catalog.errors.suggest_outside'), 'suggest_price.lte' => __('service_catalog.errors.suggest_outside')];
    }

    public function attributes(): array
    {
        return __('service_catalog.option.fields');
    }
}
