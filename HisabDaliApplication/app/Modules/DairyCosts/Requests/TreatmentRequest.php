<?php

namespace App\Modules\DairyCosts\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\CarePlans\Requests\CostFields;
use App\Modules\CarePlans\Support\CareSettings;
use App\Modules\Livestock\Support\LivestockSettings;
use App\Modules\Livestock\Support\Records;
use App\Support\BanglaInput;
use App\Support\FieldRules;
use Carbon\CarbonImmutable;

/** M58.04 A cow is ill: what was seen, who came, what was given, and what comes next. Added by hand (batch 35). */
class TreatmentRequest extends FormRequest
{
    use CostFields;

    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['qty', 'cost', 'wait.*', 'more_days'];
    }

    protected function textFields(): array
    {
        return ['name', 'seen', 'dose', 'by_whom', 'note'];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();

        foreach (['done_on', 'visit_on'] as $day) {
            is_string($this->input($day)) && $this->merge([$day => trim((string) BanglaInput::digits($this->input($day)))]);
        }
    }

    public function rules(): array
    {
        return [
            'form_key' => ['required', 'uuid'],
            'cow' => ['required', 'uuid'],
            'done_on' => ['required', ...FieldRules::businessDate()],
            'seen' => ['nullable', 'required_without:name', ...FieldRules::shortText(300)],
            'name' => ['nullable', 'required_with:more_days', ...FieldRules::shortText(120)],
            'dose' => ['nullable', ...FieldRules::shortText(120)],
            'by_whom' => ['nullable', ...FieldRules::shortText(100)],
            'note' => ['nullable', ...FieldRules::longText(500)],
            'wait' => ['nullable', 'array:'.implode(',', Records::WAIT)],
            'wait.*' => ['nullable', ...FieldRules::count(0, (int) LivestockSettings::get('wait_max_days'))],
            'more_days' => ['nullable', ...FieldRules::count(1, (int) CareSettings::get('course_max'))],
            'visit_on' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:'.CareSettings::today(), 'after:done_on', 'before_or_equal:'.CarbonImmutable::parse(CareSettings::today())->addDays((int) CareSettings::get('due_max_days'))->toDateString()],
        ] + $this->costRules();
    }

    /** @return array<string, mixed> as Records::write() takes it */
    public function details(): array
    {
        $v = $this->costData($this->validated());
        unset($v['cow'], $v['more_days'], $v['visit_on']);

        return $v;
    }

    public function attributes(): array
    {
        return $this->costWords() + ['cow' => __('dairy_costs.health.cow'), 'name' => __('livestock.fields.medicine'), 'wait.*' => __('livestock.fields.wait'), 'more_days' => __('dairy_costs.health.more_days'), 'visit_on' => __('dairy_costs.health.visit_on')];
    }
}
