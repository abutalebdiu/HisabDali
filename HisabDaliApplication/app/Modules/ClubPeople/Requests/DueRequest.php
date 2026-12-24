<?php

namespace App\Modules\ClubPeople\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Ledger\Support\Money;
use App\Modules\RegularDues\Support\DuePlans;
use App\Support\FieldRules;
use Illuminate\Validation\Rule;

/** M51.01 A subscription: sum, monthly or yearly, from when; for the ticked members, or for the one of the page. Added by hand (batch 31). */
class DueRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['amount'];
    }

    public function rules(): array
    {
        return [
            'members' => $this->route('party') === null ? ['required', 'array', 'max:500'] : ['exclude'],
            'members.*' => $this->route('party') === null ? ['uuid'] : ['exclude'],
            'amount' => ['required', ...FieldRules::money()],
            'freq' => ['required', Rule::in(DuePlans::FREQS)],
            'from' => ['required', ...FieldRules::planDate()],
        ];
    }

    public function messages(): array
    {
        return ['members.required' => __('club_people.errors.nobody')];
    }

    public function attributes(): array
    {
        return (array) __('club_people.fields');
    }

    public function paisa(): int
    {
        return Money::toPaisa((string) $this->validated('amount'));
    }
}
