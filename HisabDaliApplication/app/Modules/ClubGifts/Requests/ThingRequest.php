<?php

namespace App\Modules\ClubGifts\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\MosqueDonations\Requests\AsksWho;
use App\Support\FieldRules;

/** M51.02 A gift that is not money. Added by hand (batch 31). */
class ThingRequest extends FormRequest
{
    use AsksWho;

    public function authorize(): bool
    {
        return true;
    }

    protected function mobileFields(): array
    {
        return ['mobile'];
    }

    protected function textFields(): array
    {
        return ['name', 'village', 'what', 'how_much', 'worth_words', 'note', 'approval_no'];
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
            'operation_id' => ['nullable', 'uuid'],
            'hide_name' => ['nullable', 'boolean'],
            'approval_no' => ['nullable', ...FieldRules::shortText(80)],
            'approval_on' => ['nullable', ...FieldRules::businessDate()],
            'form_key' => ['required', 'uuid'],
        ];
    }

    public function attributes(): array
    {
        return (array) __('club_foreign.fields') + (array) __('club_gifts.fields');
    }
}
