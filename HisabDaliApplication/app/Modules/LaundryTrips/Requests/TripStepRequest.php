<?php

namespace App\Modules\LaundryTrips\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Ledger\Support\Money;
use App\Support\BanglaInput;
use App\Support\FieldRules;

/** M43.04 A press on a trip: on the way, nobody at home, again on a day, done (with the clothes, who took them and the money), called off, one step back. Added by hand (batch 27). */
class TripStepRequest extends FormRequest
{
    public const STEPS = ['start', 'not_home', 'again', 'fetched', 'brought', 'cancel', 'back'];

    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['taken'];
    }

    protected function textFields(): array
    {
        return ['person', 'reason'];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();
        $this->merge(['day' => BanglaInput::digits($this->input('day'))]);
    }

    public function rules(): array
    {
        $step = $this->route('step');

        return [
            'day' => [$step === 'again' ? 'required' : 'nullable', 'date_format:Y-m-d'], 'pieces' => [$step === 'brought' ? 'required' : 'nullable', 'array', 'max:300'], 'pieces.*' => ['uuid'],
            'person' => ['nullable', ...FieldRules::personName()], 'taken' => ['nullable', ...FieldRules::moneyOrZero()], 'reason' => ['nullable', ...FieldRules::shortText(200)], 'to' => ['nullable', 'in:show,sheet,day'],
        ];
    }

    public function taken(): int
    {
        return filled($this->validated('taken')) ? Money::toPaisa((string) $this->validated('taken')) : 0;
    }

    public function attributes(): array
    {
        return (array) __('laundry_trips.fields');
    }

    public function messages(): array
    {
        return ['pieces.required' => __('laundry_work.errors.none')];
    }
}
