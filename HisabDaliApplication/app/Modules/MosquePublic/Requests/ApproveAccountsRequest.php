<?php

namespace App\Modules\MosquePublic\Requests;

use App\Http\Requests\FormRequest;
use App\Support\FieldRules;

/** M48.06 The word of the committee: the day, the posts, and a yes when the approver prepared it. Added by hand (batch 30). */
class ApproveAccountsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function textFields(): array
    {
        return ['post_words'];
    }

    public function rules(): array
    {
        return [
            'decided_on' => ['required', ...FieldRules::businessDate()],
            'posts' => ['nullable', 'array', 'max:50'],
            'posts.*' => ['string', 'max:60'],
            'post_words' => ['nullable', ...FieldRules::shortText(150)],
            'seen' => ['required', 'string', 'size:64'],
            'self' => ['nullable', 'boolean'],
        ];
    }

    public function attributes(): array
    {
        return (array) __('mosque_public.fields');
    }
}
