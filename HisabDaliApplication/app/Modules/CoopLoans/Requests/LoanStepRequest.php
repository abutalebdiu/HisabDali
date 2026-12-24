<?php

namespace App\Modules\CoopLoans\Requests;

use App\Http\Requests\FormRequest;
use App\Support\FieldRules;

/** M49.03 A decision on a request: the day, the words of the committee or the reason, and the total the person saw. Added by hand (batch 30). */
class LoanStepRequest extends FormRequest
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
            'day' => [$this->routeIs('*.withdraw') ? 'nullable' : 'required', ...FieldRules::businessDate()],
            'words' => ['required', ...FieldRules::shortText(500), 'min:3'],
            'total' => [$this->routeIs('*.approve') ? 'required' : 'nullable', 'integer', 'min:1'],
        ];
    }

    public function attributes(): array
    {
        return ['words' => __('coop_loans.fields.'.($this->routeIs('*.approve') ? 'words' : 'why')), 'day' => __('coop_loans.fields.day')];
    }
}
