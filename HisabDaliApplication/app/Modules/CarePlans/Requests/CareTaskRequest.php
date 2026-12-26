<?php

namespace App\Modules\CarePlans\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\CarePlans\Models\CarePlanStep;
use App\Modules\CarePlans\Support\CareSettings;
use App\Modules\Livestock\Support\LivestockSettings;
use App\Support\BanglaInput;
use App\Support\FieldRules;
use Carbon\CarbonImmutable;

/** M57.03 A day added by hand, or a course of so many days. Added by hand (batch 35). */
class CareTaskRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['days', 'every', 'remind_days'];
    }

    protected function textFields(): array
    {
        return ['name', 'how', 'note'];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();
        is_string($this->input('due_on')) && $this->merge(['due_on' => trim((string) BanglaInput::digits($this->input('due_on')))]);
    }

    public function rules(): array
    {
        $today = CarbonImmutable::parse(CareSettings::today());

        return [
            'form_key' => ['required', 'uuid'],
            'of' => ['nullable', 'string', 'max:40'],
            'units' => ['nullable', 'array', 'max:'.(int) LivestockSettings::get('group_max')],
            'units.*' => ['uuid'],
            'kind' => ['required', ...FieldRules::oneOf(CarePlanStep::KINDS)],
            'name' => ['required', ...FieldRules::shortText(120)],
            'how' => ['nullable', ...FieldRules::shortText(120)],
            'note' => ['nullable', ...FieldRules::shortText(300)],
            'due_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.$today->toDateString(), 'before_or_equal:'.$today->addDays((int) CareSettings::get('due_max_days'))->toDateString()],
            'days' => ['nullable', ...FieldRules::count(1, (int) CareSettings::get('course_max'))],
            'every' => ['nullable', ...FieldRules::count(1, (int) CareSettings::get('due_max_days'))],
            'every_unit' => ['nullable', ...FieldRules::oneOf(['day', 'month'])],
            'remind_days' => ['nullable', ...FieldRules::count(0, (int) CareSettings::get('remind_days_max'))],
        ];
    }

    /** @return array<string, mixed> */
    public function details(): array
    {
        $v = $this->validated();
        $v['every_unit'] = ($v['every_unit'] ?? null) ?: 'day';
        unset($v['of'], $v['units']);

        return array_filter($v, fn ($x) => $x !== null);
    }

    public function attributes(): array
    {
        return ['name' => __('care_plans.step.name'), 'kind' => __('care_plans.step.kind'), 'how' => __('care_plans.step.how'), 'note' => __('care_plans.step.note'), 'every' => __('care_plans.step.every'), 'remind_days' => __('care_plans.step.remind_days'), 'due_on' => __('care_plans.due_on'), 'days' => __('care_plans.days'), 'units' => __('care_plans.to_whom')];
    }
}
