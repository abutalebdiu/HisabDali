<?php

namespace App\Modules\ClubPeople\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Ledger\Support\Money;
use App\Modules\RegularDues\Support\DuePlans;
use App\Support\FieldRules;
use Illuminate\Validation\Rule;

/** M51.01 The usual subscription and admission fee; empty = nothing is proposed. Added by hand (batch 31). */
class UsualRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['due', 'fee'];
    }

    public function rules(): array
    {
        return ['due' => ['nullable', ...FieldRules::money()], 'due_freq' => ['required', Rule::in(DuePlans::FREQS)], 'fee' => ['nullable', ...FieldRules::money()]];
    }

    public function attributes(): array
    {
        return (array) __('club_people.fields');
    }

    /** @return array<string, mixed> */
    public function values(): array
    {
        $paisa = fn (string $k) => blank($this->validated($k)) ? null : Money::toPaisa((string) $this->validated($k));

        return ['due_paisa' => $paisa('due'), 'due_freq' => (string) $this->validated('due_freq'), 'fee_paisa' => $paisa('fee')];
    }
}
