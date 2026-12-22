<?php

namespace App\Modules\YearClose\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\YearClose\Support\YearCloseSettings;

/** M13.20 Closing a year: the ticked warnings, the profit the page showed, and a note. Added by hand (batch 21). */
class YearCloseRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function textFields(): array
    {
        return ['note'];
    }

    public function rules(): array
    {
        return [
            'seen' => ['nullable', 'array', 'max:30'],
            'seen.*' => ['string', 'max:30'],
            'profit' => ['required', 'integer'],
            'sure' => ['accepted'],
            'note' => ['nullable', 'string', 'max:'.(int) YearCloseSettings::get('note_max')],
        ];
    }

    public function attributes(): array
    {
        return ['sure' => __('year_close.fields.sure'), 'note' => __('year_close.fields.note')];
    }

    public function messages(): array
    {
        return ['sure.accepted' => __('year_close.errors.sure')];
    }
}
