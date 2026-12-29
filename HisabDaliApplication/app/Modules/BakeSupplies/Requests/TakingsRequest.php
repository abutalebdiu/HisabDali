<?php

namespace App\Modules\BakeSupplies\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Sales\Support\SalesBook;
use App\Support\Access\CurrentBusiness;
use App\Support\BanglaInput;
use App\Support\FieldRules;
use Illuminate\Validation\Rule;

/** M67.04 What shops paid today, one field for each. Added by hand (batch 40). */
class TakingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['paid.*'];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();
        $this->merge(['day' => is_string($this->input('day')) ? trim((string) BanglaInput::digits($this->input('day'))) : $this->input('day'), 'paid' => is_array($this->input('paid')) ? array_filter($this->input('paid'), fn (mixed $n) => is_array($n) || (is_numeric($n) ? (float) $n !== 0.0 : filled($n))) : []]);
    }

    public function rules(): array
    {
        return ['form_key' => ['required', 'uuid'], 'day' => ['required', ...FieldRules::businessDate()], 'account_id' => ['nullable', Rule::in(array_keys(SalesBook::paymentAccounts(CurrentBusiness::get())))], 'paid' => ['required', 'array', 'max:500'], 'paid.*' => [...FieldRules::money()]];
    }

    public function messages(): array
    {
        return ['paid.required' => __('bake_supplies.errors.no_money')];
    }

    public function attributes(): array
    {
        return ['paid.*' => __('bake_supplies.fields.paid'), 'day' => __('bake_supplies.fields.day'), 'account_id' => __('bake_supplies.fields.account_id')];
    }
}
