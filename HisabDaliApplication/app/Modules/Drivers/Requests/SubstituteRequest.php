<?php

namespace App\Modules\Drivers\Requests;

use App\Http\Requests\FormRequest;
use App\Support\BanglaInput;
use App\Support\FieldRules;

/** M37.03 Who drives instead, from a day to a day. Its fields have names of their own, since the page has other forms too. Added by hand (batch 21). */
class SubstituteRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function textFields(): array
    {
        return ['sub_note'];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();
        $this->merge(['sub_from_on' => BanglaInput::digits($this->input('sub_from_on')), 'sub_to_on' => BanglaInput::digits($this->input('sub_to_on')) ?: BanglaInput::digits($this->input('sub_from_on'))]);
    }

    public function rules(): array
    {
        return [
            'sub_driver_id' => ['required', 'uuid'],
            'sub_from_on' => ['required', ...FieldRules::planDate()],
            'sub_to_on' => ['required', ...FieldRules::planDate(), 'after_or_equal:sub_from_on'],
            'sub_note' => ['nullable', ...FieldRules::shortText(200)],
        ];
    }

    public function attributes(): array
    {
        return collect((array) __('vehicle_duties.fields'))->mapWithKeys(fn ($label, $key) => ['sub_'.$key => $label])->all();
    }
}
