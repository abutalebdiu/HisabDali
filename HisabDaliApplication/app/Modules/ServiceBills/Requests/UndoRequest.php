<?php

namespace App\Modules\ServiceBills\Requests;

use App\Http\Requests\FormRequest;
use App\Support\FieldRules;

/** M81.09 Why money written down is taken back. Added by hand (batch 23). */
class UndoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function textFields(): array
    {
        return ['undo_why'];
    }

    public function rules(): array
    {
        return ['undo_why' => ['required', 'min:3', ...FieldRules::shortText(250)]];
    }

    public function attributes(): array
    {
        return (array) __('service_bill.fields');
    }
}
