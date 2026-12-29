<?php

namespace App\Modules\FactoryBuyers\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Sales\Support\SalesBook;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;
use App\Support\FieldRules;
use Illuminate\Validation\Rule;

/** M70.05 A step of an order: production given, goods delivered, money taken, called off, money settled. Which fields there are is said by the route. Added by hand (batch 42). */
class BuyerMoveRequest extends FormRequest
{
    use TidiesDays;

    public function authorize(): bool
    {
        return true; // permission on the route
    }

    protected function numericFields(): array
    {
        return ['lines.*', 'paid', 'back', 'keep'];
    }

    protected function textFields(): array
    {
        return ['word', 'took_by', 'vehicle', 'more_word', 'override_reason'];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();
        $this->merge($this->days('day', 'ready_on') + ['lines' => $this->typed('lines')]);
    }

    public function rules(): array
    {
        $step = (string) str($this->route()?->getName())->afterLast('.');
        $money = ['nullable', ...FieldRules::moneyOrZero()];
        $lines = ['lines' => ['required', 'array'], 'lines.*' => [...FieldRules::quantity()]];
        $key = ['form_key' => ['required', 'uuid']];
        $account = ['account_id' => ['nullable', Rule::in(array_keys(SalesBook::paymentAccounts(CurrentBusiness::get())))]];

        return $key + match ($step) {
            'produce' => $lines + ['ready_on' => ['nullable', ...$this->ahead()]],
            'hand' => $lines + $account + ['day' => ['required', ...FieldRules::businessDate()], 'took_by' => $this->words(80), 'vehicle' => $this->words(80), 'more_word' => $this->words(200), 'paid' => Access::allows('core.sales.collection.create') ? $money : ['exclude'], 'override_reason' => ['nullable', ...FieldRules::shortText(200)]],
            'money' => $account + ['day' => ['required', ...FieldRules::businessDate()], 'paid' => ['required', ...FieldRules::money()]],
            'off' => $account + ['word' => ['required', 'min:3', ...FieldRules::shortText(200)], 'back' => $money, 'keep' => $money],
            default => $account + ['back' => $money, 'keep' => $money],
        };
    }

    public function messages(): array
    {
        return $this->orderMessages() + ['ready_on.after_or_equal' => __('factory_buyers.errors.past'), 'lines.required' => __('factory_buyers.errors.'.($this->routeIs('*.produce') ? 'none_make' : 'none'))];
    }
}
