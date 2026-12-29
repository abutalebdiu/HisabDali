<?php

namespace App\Modules\EventGears\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\EventGears\Models\EventGearCount;
use App\Modules\EventGears\Support\GearSettings;
use App\Modules\GearHires\Requests\GearHireRequest;
use App\Support\FieldRules;

/** M68.05 More or fewer of a thing. Added by hand (batch 41). */
class GearCountRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['n'];
    }

    protected function textFields(): array
    {
        return ['words'];
    }

    public function rules(): array
    {
        return ['form_key' => ['required', 'uuid'], 'n' => ['required', ...FieldRules::count(1, (int) GearSettings::get('qty_max'))], 'reason' => ['required', ...FieldRules::oneOf([...EventGearCount::MORE, ...EventGearCount::FEWER])], 'day' => ['required', 'date_format:Y-m-d'], 'words' => ['nullable', GearHireRequest::NUMBER, ...FieldRules::shortText(200)]];
    }

    public function messages(): array
    {
        return array_fill_keys(['words.not_regex'], __('event_bookings.errors.number_in_words'));
    }

    public function attributes(): array
    {
        return (array) __('event_gears.fields');
    }
}
