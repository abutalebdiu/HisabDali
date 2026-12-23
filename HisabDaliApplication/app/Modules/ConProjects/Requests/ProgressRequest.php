<?php

namespace App\Modules\ConProjects\Requests;

use App\Http\Requests\FormRequest;
use App\Support\FieldRules;

/** M45.01 How much of the work is done. The form of one project among many: errors go to its own bag. Added by hand (batch 28). */
class ProgressRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Checked in the controller: whoever may change projects, or looks after this site.
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->errorBag = 'p'.str_replace('-', '', (string) $this->route('conProject')?->getKey());
        parent::prepareForValidation();
    }

    protected function numericFields(): array
    {
        return ['percent'];
    }

    protected function textFields(): array
    {
        return ['note', 'reason'];
    }

    public function rules(): array
    {
        return [
            'form_key' => ['nullable', 'uuid'],
            'percent' => ['required', ...FieldRules::count(0, 100)],
            'on_day' => ['required', ...FieldRules::businessDate()],
            'note' => ['nullable', ...FieldRules::shortText(250)],
            'reason' => ['nullable', ...FieldRules::shortText(250)],
        ];
    }

    public function attributes(): array
    {
        return (array) __('con_projects.progress.fields');
    }
}
