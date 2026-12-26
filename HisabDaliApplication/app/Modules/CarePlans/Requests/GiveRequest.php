<?php

namespace App\Modules\CarePlans\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\CarePlans\Models\CarePlanStep;
use App\Modules\CarePlans\Support\CareSettings;
use App\Modules\Livestock\Support\LivestockSettings;
use App\Modules\Livestock\Support\Records;
use App\Support\BanglaInput;
use App\Support\FieldRules;

/** M57.03 "It was given": to whom, what, what it cost, and how long nothing may be sold. Added by hand (batch 35). */
class GiveRequest extends FormRequest
{
    use CostFields;

    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['qty', 'cost', 'wait.*', 'every'];
    }

    protected function textFields(): array
    {
        return ['name', 'seen', 'dose', 'by_whom', 'note'];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();
        is_string($this->input('done_on')) && $this->merge(['done_on' => trim((string) BanglaInput::digits($this->input('done_on')))]);
        // Nothing but a word is written for other work, so it has no cost here.
        $this->input('kind') === 'other' && $this->merge(['source' => 'none']);
    }

    public function rules(): array
    {
        return [
            'form_key' => ['required', 'uuid'],
            'tasks' => ['nullable', 'array', 'max:'.(int) LivestockSettings::get('group_max')],
            'tasks.*' => ['uuid'],
            'units' => ['nullable', 'array', 'max:'.(int) LivestockSettings::get('group_max')],
            'units.*' => ['uuid'],
            'of' => ['nullable', 'string', 'max:40'],
            'kind' => ['required', ...FieldRules::oneOf(CarePlanStep::KINDS)],
            'name' => ['required', ...FieldRules::shortText(120)],
            'done_on' => ['required', ...FieldRules::businessDate()],
            'seen' => ['nullable', ...FieldRules::shortText(300)],
            'dose' => ['nullable', ...FieldRules::shortText(120)],
            'by_whom' => ['nullable', ...FieldRules::shortText(100)],
            'note' => ['nullable', ...FieldRules::longText(300)],
            'wait' => ['nullable', 'array:'.implode(',', Records::WAIT)],
            'wait.*' => ['nullable', ...FieldRules::count(0, (int) LivestockSettings::get('wait_max_days'))],
            'every' => ['nullable', ...FieldRules::count(1, (int) CareSettings::get('due_max_days'))],
            'every_unit' => ['nullable', ...FieldRules::oneOf(['day', 'month'])],
        ] + $this->costRules();
    }

    /** @return array<string, mixed> as CareTasks::give() takes it */
    public function details(): array
    {
        $v = $this->costData($this->validated());
        unset($v['tasks'], $v['units'], $v['of']);

        return $v;
    }

    public function attributes(): array
    {
        return $this->costWords() + ['name' => __('care_plans.step.name'), 'kind' => __('care_plans.step.kind'), 'every' => __('care_plans.step.every'), 'wait.*' => __('livestock.fields.wait'), 'units' => __('care_plans.to_whom'), 'tasks' => __('care_plans.to_whom')];
    }
}
