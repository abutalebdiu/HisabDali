<?php

namespace App\Modules\BakeOrders\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Sales\Support\SalesBook;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;
use App\Support\FieldRules;
use Illuminate\Validation\Rule;

/** M67.03 A step of an order: goods handed over, money taken, called off, money settled. Which fields there are is said by the route. Added by hand (batch 40). */
class BakeMoveRequest extends FormRequest
{
    use Tidies;

    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['lines.*', 'paid', 'back', 'keep'];
    }

    protected function textFields(): array
    {
        return ['word', 'override_reason'];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();
        $this->merge($this->days('day') + ['lines' => array_filter(is_array($this->input('lines')) ? $this->input('lines') : [], fn (mixed $n) => is_array($n) || (is_numeric($n) ? (float) $n !== 0.0 : filled($n)))]);
    }

    public function rules(): array
    {
        $step = (string) str($this->route()?->getName())->afterLast('.');
        $money = ['nullable', ...FieldRules::moneyOrZero()];

        return ['form_key' => ['required', 'uuid'], 'account_id' => ['nullable', Rule::in(array_keys(SalesBook::paymentAccounts(CurrentBusiness::get())))]] + match ($step) {
            'hand' => ['day' => ['required', ...FieldRules::businessDate()], 'lines' => ['required', 'array'], 'lines.*' => [...FieldRules::quantity()], 'paid' => Access::allows('core.sales.collection.create') ? $money : ['exclude'], 'override_reason' => ['nullable', ...FieldRules::shortText(200)]],
            'money' => ['day' => ['required', ...FieldRules::businessDate()], 'paid' => ['required', ...FieldRules::money()]],
            'off' => ['word' => ['required', 'min:3', ...FieldRules::shortText(200)], 'back' => $money, 'keep' => $money],
            default => ['back' => $money, 'keep' => $money],
        };
    }

    public function messages(): array
    {
        return ['lines.required' => __('bake_orders.errors.none')];
    }
}
