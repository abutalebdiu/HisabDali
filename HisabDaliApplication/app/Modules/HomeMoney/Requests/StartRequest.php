<?php

namespace App\Modules\HomeMoney\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Ledger\Support\Money;
use App\Support\FieldRules;
use Illuminate\Validation\Validator;

/** M52.05 What was in each account on a day: sums[account]; an empty box is left alone. Added by hand (batch 32). */
class StartRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['sums.*'];
    }

    public function rules(): array
    {
        return ['day' => ['required', ...FieldRules::businessDate()], 'sums' => ['required', 'array', 'max:60'], 'sums.*' => ['nullable', ...FieldRules::moneyOrZero()]];
    }

    public function after(): array
    {
        return [fn (Validator $v) => $v->errors()->isEmpty() && $this->sums() === [] ? $v->errors()->add('sums', __('home_money.errors.nothing_typed')) : null];
    }

    /** @return array<string, int> account => paisa */
    public function sums(): array
    {
        return array_map(fn ($taka) => Money::toPaisa(number_format((float) $taka, 2, '.', '')), array_filter((array) $this->input('sums'), fn ($taka) => ! blank($taka)));
    }

    public function attributes(): array
    {
        return ['day' => __('home_accounts.fields.day'), 'sums' => __('home_accounts.fields.amount'), 'sums.*' => __('home_accounts.fields.amount')];
    }
}
