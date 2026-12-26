<?php

namespace App\Modules\MilkBills\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Ledger\Support\Money;
use App\Modules\MilkCustomers\Support\MilkSettings;
use App\Support\FieldRules;
use Illuminate\Support\Str;

/** M58.05 Bills of the chosen customers for some days; "seen" is the sum the page showed for each. Added by hand (batch 36). */
class MakeBillsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['less.*'];
    }

    protected function textFields(): array
    {
        return ['less_note.*'];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();

        foreach (['less', 'less_note', 'seen'] as $list) {
            is_array($this->input($list)) && $this->merge([$list => array_filter($this->input($list), fn ($k) => Str::isUuid((string) $k), ARRAY_FILTER_USE_KEY)]);
        }
    }

    public function rules(): array
    {
        $most = 'max:'.MilkSettings::get('customers_max');

        return [
            'form_key' => ['required', 'uuid'],
            'from' => ['required', ...FieldRules::businessDate()],
            'to' => ['required', ...FieldRules::businessDate(), 'after_or_equal:from'],
            'customers' => ['required', 'array', 'min:1', $most],
            'customers.*' => ['required', 'uuid'],
            'seen' => ['nullable', 'array', $most],
            'seen.*' => ['nullable', 'integer', 'min:0'],
            'less' => ['nullable', 'array', $most],
            'less.*' => ['nullable', ...FieldRules::moneyOrZero()],
            'less_note' => ['nullable', 'array', $most],
            'less_note.*' => ['nullable', ...FieldRules::shortText(100)],
        ];
    }

    /** @return array<string, array{seen: int, less: int, note: ?string}> as MilkBills::make() takes it */
    public function rows(): array
    {
        $v = $this->validated();
        $out = [];

        foreach ($v['customers'] as $id) {
            $out[$id] = ['seen' => (int) ($v['seen'][$id] ?? 0), 'less' => blank($v['less'][$id] ?? null) ? 0 : Money::toPaisa((string) $v['less'][$id]), 'note' => ($v['less_note'][$id] ?? '') ?: null];
        }

        return $out;
    }

    public function messages(): array
    {
        return ['customers.required' => __('milk_bills.choose_one'), 'customers.min' => __('milk_bills.choose_one')];
    }

    public function attributes(): array
    {
        $f = array_map(strval(...), (array) __('milk_bills.fields'));

        return $f + ['less.*' => $f['less'], 'less_note.*' => $f['less_note']];
    }
}
