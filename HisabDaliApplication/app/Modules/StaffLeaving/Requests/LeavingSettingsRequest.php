<?php

namespace App\Modules\StaffLeaving\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\HrLeave\Models\HrLeaveKind;
use App\Modules\Payroll\Models\PayItem;
use App\Modules\StaffLeaving\Support\LeavingRules;
use App\Modules\StaffLeaving\Support\LeavingSettings;
use App\Modules\StaffMoney\Requests\Concerns\TakaAndMonths;
use App\Support\FieldRules;

/** M79.11 The rules of a business for people who leave. Added by hand (batch 26). */
class LeavingSettingsRequest extends FormRequest
{
    use TakaAndMonths;

    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['days.*.*.*'];
    }

    protected function textFields(): array
    {
        return ['confirmed_by'];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();
        $this->digitsIn(['confirmed_on']);
        $this->merge(['two_people' => $this->boolean('two_people'), 'leave_kinds' => array_values(array_filter((array) $this->input('leave_kinds'))), 'wage_allowances' => array_values(array_filter((array) $this->input('wage_allowances')))]);
    }

    public function rules(): array
    {
        return [
            'leave_kinds' => ['array'], 'leave_kinds.*' => [...FieldRules::oneOf(array_map('strval', HrLeaveKind::query()->pluck('id')->all()))],
            'leave_by' => ['required', ...FieldRules::oneOf(['gross', 'wage'])],
            'wage_allowances' => ['array'], 'wage_allowances.*' => [...FieldRules::oneOf(array_keys(self::allowances()))],
            'days' => ['array'], 'days.*.*.*' => ['nullable', ...FieldRules::count(0, (int) LeavingSettings::get('days_max'))],
            'two_people' => ['boolean'],
            'confirmed_by' => ['nullable', 'required_with:confirmed_on', ...FieldRules::shortText(100)],
            'confirmed_on' => ['nullable', 'required_with:confirmed_by', ...FieldRules::businessDate()],
        ];
    }

    /** Allowances a pay can have: key => name. @return array<string, string> */
    public static function allowances(): array
    {
        return ['house' => (string) __('payroll.items.allowance_house'), 'medical' => (string) __('payroll.items.allowance_medical')]
            + PayItem::query()->where('kind', 'allowance')->orderBy('name')->pluck('name', 'id')->mapWithKeys(fn ($name, $id) => [(string) $id => (string) $name])->all();
    }

    /** @return array<string, mixed> */
    public function values(): array
    {
        $days = array_map(fn ($parts) => array_map(fn ($list) => array_map(fn ($v) => blank($v) ? null : (int) $v, (array) $list), (array) $parts), (array) $this->validated('days', []));

        return [
            'leave_kinds' => array_values((array) $this->validated('leave_kinds', [])), 'leave_by' => (string) $this->validated('leave_by'), 'wage_allowances' => array_values((array) $this->validated('wage_allowances', [])),
            'two_people' => (int) $this->validated('two_people'), 'own_days' => LeavingRules::different($days), 'confirmed_by' => $this->validated('confirmed_by') ?: null, 'confirmed_on' => $this->validated('confirmed_on') ?: null,
        ];
    }

    public function attributes(): array
    {
        return (array) __('staff_leaving.settings.fields') + ['days.*.*.*' => __('staff_leaving.settings.days')];
    }
}
