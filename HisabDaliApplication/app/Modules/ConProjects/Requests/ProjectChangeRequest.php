<?php

namespace App\Modules\ConProjects\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Ledger\Support\Money;
use App\Support\FieldRules;

/** M45.01 Extra work, or work taken out. Added by hand (batch 28). */
class ProjectChangeRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Checked on the route (permission middleware).
        return true;
    }

    protected function numericFields(): array
    {
        return ['extra_amount'];
    }

    protected function textFields(): array
    {
        return ['extra_what', 'extra_paper'];
    }

    public function rules(): array
    {
        return [
            'form_key' => ['nullable', 'uuid'],
            'extra_way' => ['required', 'in:more,less'],
            'extra_day' => ['required', ...FieldRules::businessDate()],
            'extra_what' => ['required', 'min:2', ...FieldRules::shortText(250)],
            'extra_amount' => ['required', ...FieldRules::money()],
            'extra_paper' => ['nullable', ...FieldRules::shortText(80)],
        ];
    }

    /** As Projects::addChange() takes it. @return array<string, mixed> */
    public function details(): array
    {
        $data = $this->validated();

        return ['form_key' => $data['form_key'] ?? null, 'on_day' => $data['extra_day'], 'what' => $data['extra_what'], 'paper_no' => $data['extra_paper'] ?? null, 'amount_paisa' => ($data['extra_way'] === 'less' ? -1 : 1) * Money::toPaisa((string) $data['extra_amount'])];
    }

    public function attributes(): array
    {
        return (array) __('con_projects.extra.fields');
    }
}
