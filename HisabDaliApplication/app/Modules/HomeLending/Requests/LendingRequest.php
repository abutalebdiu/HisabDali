<?php

namespace App\Modules\HomeLending\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\HomeLending\Support\Lending;
use App\Modules\Ledger\Support\Money;
use App\Support\FieldRules;

/** M52.04 New money lent or borrowed. Added by hand (batch 32). */
class LendingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['amount', 'parts'];
    }

    protected function mobileFields(): array
    {
        return ['new_mobile'];
    }

    protected function textFields(): array
    {
        return ['new_name', 'words'];
    }

    public function rules(): array
    {
        $back = $this->input('back');

        return [
            'side' => ['required', ...FieldRules::oneOf([Lending::LENT, Lending::BORROWED])],
            'party_id' => ['nullable', 'required_without:new_name', 'uuid'],
            'new_name' => ['nullable', ...FieldRules::personName()],
            'new_mobile' => ['nullable', ...FieldRules::mobile()],
            'amount' => ['required', ...FieldRules::money()],
            'day' => ['required', ...FieldRules::businessDate()],
            'opening' => ['nullable', 'boolean'],
            'account_id' => ['nullable', 'uuid'],
            'back' => ['required', ...FieldRules::oneOf(['none', 'once', 'parts'])],
            'return_on' => $back === 'once' ? ['required', ...FieldRules::planDate(), 'before_or_equal:2099-12-31'] : ['exclude'],
            'parts' => $back === 'parts' ? ['required', ...FieldRules::count(2, (int) config('hisabdali.home_lending.parts_max', 36))] : ['exclude'],
            'every' => $back === 'parts' ? ['required', ...FieldRules::oneOf(['weekly', 'monthly'])] : ['exclude'],
            'first_on' => $back === 'parts' ? ['required', ...FieldRules::planDate(), 'before_or_equal:2099-12-31'] : ['exclude'],
            'words' => ['nullable', ...FieldRules::shortText(300)],
            'form_key' => ['required', 'uuid'],
        ];
    }

    public function attributes(): array
    {
        return (array) __('home_lending.fields');
    }

    public function messages(): array
    {
        return ['party_id.required_without' => __('home_lending.errors.person')];
    }

    /** @return array<string, mixed> */
    public function values(): array
    {
        $v = $this->validated();

        // Somebody picked from the list counts more than what still stands in the boxes for a new person.
        return ['opening' => $this->boolean('opening'), 'amount_paisa' => Money::toPaisa((string) $v['amount'])] + $v;
    }
}
