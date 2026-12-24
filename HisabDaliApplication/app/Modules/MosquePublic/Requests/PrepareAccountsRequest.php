<?php

namespace App\Modules\MosquePublic\Requests;

use App\Http\Requests\FormRequest;
use App\Support\FieldRules;

/** M48.06 The draft of a month: words of the committee, donors or not, sums beside them or not. Added by hand (batch 30). */
class PrepareAccountsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function textFields(): array
    {
        return ['words'];
    }

    public function rules(): array
    {
        return [
            'words' => ['nullable', ...FieldRules::longText(600)],
            'show_donors' => ['nullable', 'boolean'],
            'show_sums' => ['nullable', 'boolean'],
        ];
    }

    public function attributes(): array
    {
        return (array) __('mosque_public.fields');
    }
}
