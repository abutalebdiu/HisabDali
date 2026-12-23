<?php

namespace App\Modules\CropAlerts\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\CropAlerts\Models\CropAlert;
use App\Modules\CropAlerts\Support\AlertPeople;
use App\Modules\CropAlerts\Support\AlertSettings;
use App\Support\Access\CurrentBusiness;
use App\Support\FieldRules;
use Illuminate\Validation\Validator;

/** M28.02 Which alerts come, when, and the SMS. Added by hand (batch 25). */
class AlertSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['hour', 'ahead', 'late_days', 'sms_day', 'sms_month'];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();
        $this->merge(['notice' => $this->boolean('notice'), 'sudden' => $this->boolean('sudden'), 'sms' => $this->boolean('sms')]);
    }

    public function rules(): array
    {
        return [
            'notice' => ['boolean'], 'sudden' => ['boolean'], 'sms' => ['boolean'],
            'hour' => ['required', 'integer', 'in:'.implode(',', (array) AlertSettings::get('hours'))],
            'ahead' => ['required', ...FieldRules::count(1, (int) AlertSettings::get('ahead_max'))],
            'late_days' => ['required', ...FieldRules::count(1, (int) AlertSettings::get('late_days_max'))],
            'kinds' => ['nullable', 'array'], 'kinds.*' => FieldRules::oneOf(CropAlert::KINDS),
            'sms_kinds' => ['nullable', 'array'], 'sms_kinds.*' => FieldRules::oneOf(CropAlert::KINDS),
            'sms_day' => ['required', ...FieldRules::count(1, (int) AlertSettings::get('sms_day_max'))],
            'sms_month' => ['required', ...FieldRules::count(1, (int) AlertSettings::get('sms_month_max'))],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $v) {
            if ($this->boolean('notice') && $this->input('kinds', []) === []) {
                $v->errors()->add('kinds', __('crop_alerts.errors.kinds'));
            }

            if (! $this->boolean('sms')) {
                return;
            }

            if ($this->input('sms_kinds', []) === []) {
                $v->errors()->add('sms_kinds', __('crop_alerts.errors.kinds'));
            }

            if (AlertPeople::of(CurrentBusiness::get())->isEmpty()) {
                $v->errors()->add('sms', __('crop_alerts.errors.nobody'));
            }

            // The SMS come out of the look of the evening.
            if (! $this->boolean('notice')) {
                $v->errors()->add('sms', __('crop_alerts.errors.notice_off'));
            }
        });
    }

    /** @return array<string, mixed> */
    public function values(): array
    {
        $kinds = fn (string $field) => array_values(array_intersect(CropAlert::KINDS, (array) ($this->validated($field) ?? [])));

        return array_map(fn (string $f) => (int) $this->validated($f), array_combine($n = ['notice', 'sudden', 'sms', 'hour', 'ahead', 'late_days', 'sms_day', 'sms_month'], $n)) + ['kinds' => $kinds('kinds'), 'sms_kinds' => $kinds('sms_kinds')];
    }

    public function attributes(): array
    {
        return (array) __('crop_alerts.settings.fields');
    }
}
