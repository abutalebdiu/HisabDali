<?php

namespace App\Modules\BookWarnings\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\BookWarnings\Models\BookWarning;
use App\Support\FieldRules;

/** M36.06 The answer to a warning: right as it is, or being put right. Added by hand (batch 24). */
class SettleRequest extends FormRequest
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
        return ['state' => ['required', ...FieldRules::oneOf([BookWarning::OK, BookWarning::WRONG])], 'note' => ['nullable', ...FieldRules::shortText(200)], 'mute' => ['nullable', 'boolean']];
    }

    public function attributes(): array
    {
        return (array) __('book_warnings.fields');
    }
}
