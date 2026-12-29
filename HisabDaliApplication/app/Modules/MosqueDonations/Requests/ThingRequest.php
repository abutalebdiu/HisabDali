<?php

namespace App\Modules\MosqueDonations\Requests;

use App\Http\Requests\FormRequest;
use App\Support\FieldRules;

/** M48.02 A gift that is not money. Added by hand (batch 30). */
class ThingRequest extends FormRequest
{
    use AsksWho;

    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['got_on'];
    }

    protected function mobileFields(): array
    {
        return ['mobile'];
    }

    protected function textFields(): array
    {
        return ['name', 'village', 'what', 'how_much', 'worth_words', 'note'];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();
        $this->tidyWho();
    }

    public function rules(): array
    {
        return $this->whoRules() + [
            'got_on' => ['required', ...FieldRules::businessDate()],
            'what' => ['required', ...FieldRules::shortText(120)],
            'how_much' => ['nullable', ...FieldRules::shortText(80)],
            'worth_words' => ['nullable', ...FieldRules::shortText(80)],
            'note' => ['nullable', ...FieldRules::shortText(200)],
            'hide_name' => ['nullable', 'boolean'],
            'form_key' => ['required', 'uuid'],
        ];
    }

    public function attributes(): array
    {
        return (array) __('mosque_donations.fields');
    }
}
