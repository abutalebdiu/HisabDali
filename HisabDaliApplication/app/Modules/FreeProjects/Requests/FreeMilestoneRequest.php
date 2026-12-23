<?php

namespace App\Modules\FreeProjects\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\FreeProjects\Support\Fx;
use App\Support\FieldRules;

/** M47.01 A milestone, in the currency of its project. Added by hand (batch 29). */
class FreeMilestoneRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Checked on the route (permission middleware).
        return true;
    }

    protected function numericFields(): array
    {
        return ['ms_price'];
    }

    protected function textFields(): array
    {
        return ['ms_name'];
    }

    public function rules(): array
    {
        return ['form_key' => ['nullable', 'uuid'], 'ms_name' => ['required', 'min:2', ...FieldRules::shortText(150)], 'ms_due' => ['nullable', ...FieldRules::planDate(), 'before_or_equal:2100-12-31'], 'ms_price' => ['required', ...FieldRules::money(), 'max:999999999']];
    }

    /** @return array<string, mixed> */
    public function details(): array
    {
        $data = $this->validated();

        return ['name' => $data['ms_name'], 'due_on' => $data['ms_due'] ?? null, 'price_minor' => Fx::minor($data['ms_price']), 'form_key' => $data['form_key'] ?? null];
    }

    public function attributes(): array
    {
        return (array) __('free_projects.milestones.fields');
    }
}
