<?php

namespace App\Modules\Committees\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\CommunityPeople\Support\People;
use App\Support\FieldRules;

/** M48.01 Somebody in a committee: picked or typed, with a post from the list or in own words. Added by hand (batch 29). */
class SeatRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['sort'];
    }

    protected function mobileFields(): array
    {
        return ['mobile'];
    }

    protected function textFields(): array
    {
        return ['name', 'post_words'];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();
        $this->merge(['name' => People::cleanName($this->input('name'))]);
    }

    public function rules(): array
    {
        $new = $this->isMethod('POST');

        return [
            'party_id' => $new ? ['nullable', 'uuid'] : ['exclude'],
            'name' => $new ? ['nullable', ...FieldRules::personName()] : ['exclude'],
            'mobile' => $new ? ['nullable', ...FieldRules::mobile()] : ['exclude'],
            'post' => ['nullable', ...FieldRules::shortText(60)],
            'post_words' => ['nullable', ...FieldRules::shortText(60)],
            'from_on' => ['nullable', ...FieldRules::businessDate()],
            'sort' => ['nullable', ...FieldRules::count(0, 9999)],
            'two' => ['nullable', 'boolean'],
            'same' => ['nullable', 'boolean'],
            'again' => ['nullable', 'boolean'],
        ];
    }

    public function attributes(): array
    {
        return (array) __('committees.fields');
    }
}
