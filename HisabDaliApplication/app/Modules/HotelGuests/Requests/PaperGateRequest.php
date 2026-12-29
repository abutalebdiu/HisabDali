<?php

namespace App\Modules\HotelGuests\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\HotelGuests\Support\GuestSettings;
use App\Support\FieldRules;

/** M69.03 The opinion an admin writes down before identity papers of hotel guests may be kept; what may not be missing is asked again by PaperGates. Added by hand (batch 41). */
class PaperGateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['keep_days'];
    }

    protected function textFields(): array
    {
        return ['lawyer', 'words'];
    }

    public function rules(): array
    {
        return [
            'lawyer' => ['required', ...FieldRules::shortText(150), 'min:3'],
            'opinion_on' => ['required', ...FieldRules::businessDate()],
            'words' => ['required', ...FieldRules::longText(2000), 'min:10'],
            'keep_days' => ['required', ...FieldRules::count(0, (int) GuestSettings::get('keep_days_max'))],
            'pictures' => ['nullable', 'boolean'],
        ];
    }

    public function attributes(): array
    {
        return (array) __('hotel_papers.fields');
    }
}
