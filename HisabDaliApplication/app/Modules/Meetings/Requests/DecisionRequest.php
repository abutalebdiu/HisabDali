<?php

namespace App\Modules\Meetings\Requests;

use App\Http\Requests\FormRequest;
use App\Support\FieldRules;

/** M49.06 A decision: words, votes as numbers, who does it and until when. Added by hand (batch 31). */
class DecisionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['votes_for', 'votes_against', 'votes_none'];
    }

    protected function textFields(): array
    {
        return ['words', 'who_words'];
    }

    public function rules(): array
    {
        $votes = ['nullable', ...FieldRules::count(0, 1000000)];

        return [
            'words' => ['required', ...FieldRules::longText(2000), 'min:3'],
            'vote' => ['required', ...FieldRules::oneOf(['all', 'count'])],
            'votes_for' => $votes, 'votes_against' => $votes, 'votes_none' => $votes,
            'party_id' => ['nullable', 'uuid'],
            'who_words' => ['nullable', ...FieldRules::shortText(100)],
            'until_on' => ['nullable', ...FieldRules::planDate(), 'before_or_equal:2099-12-31'],
            'nothing' => ['nullable', 'boolean'],
            'form_key' => $this->isMethod('POST') ? ['nullable', 'uuid'] : ['exclude'],
        ];
    }

    public function attributes(): array
    {
        return (array) __('meetings.fields');
    }
}
