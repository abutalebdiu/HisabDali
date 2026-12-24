<?php

namespace App\Modules\FlatNotices\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Flats\Support\FlatSettings;
use App\Support\FieldRules;

/** M50.05 Who gets an SMS, with the words of a notice where they can be changed; yes = sent. Added by hand (batch 31). */
class SmsPickRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function textFields(): array
    {
        return ['text'];
    }

    public function rules(): array
    {
        return [
            'pick' => ['required', 'array', 'max:'.FlatSettings::get('sms_max')], 'pick.*' => ['uuid'], 'yes' => ['nullable', 'boolean'],
            'text' => [$this->routeIs('panel.flat_notices.sms.send') ? 'required' : 'exclude', ...FieldRules::longText(300), 'min:5'],
        ];
    }

    public function attributes(): array
    {
        return (array) __('flat_notices.fields');
    }

    /** @return list<string> */
    public function picked(): array
    {
        return array_values(array_map(strtolower(...), $this->validated('pick')));
    }
}
