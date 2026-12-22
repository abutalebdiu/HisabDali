<?php

namespace App\Modules\Drivers\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Drivers\Models\VehicleDuty;
use App\Modules\Vehicles\Support\VehicleSettings;
use App\Support\BanglaInput;
use App\Support\FieldRules;
use Carbon\CarbonImmutable;
use Illuminate\Validation\Validator;

/** M37.03 Giving a driver a vehicle, or changing it from a day on. What is in the way is found by Duties. Added by hand (batch 21). */
class VehicleDutyRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function textFields(): array
    {
        return ['note'];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();
        $this->merge(collect(['starts_at', 'ends_at', 'from_on', 'to_on'])->mapWithKeys(fn ($f) => [$f => BanglaInput::digits($this->input($f))])->all());

        // "06:00:00" as some browsers send it.
        foreach (['starts_at', 'ends_at'] as $field) {
            if (is_string($this->input($field)) && preg_match('/^\d{2}:\d{2}:\d{2}$/', $this->input($field))) {
                $this->merge([$field => substr($this->input($field), 0, 5)]);
            }
        }
    }

    public function rules(): array
    {
        $last = CarbonImmutable::now('Asia/Dhaka')->addDays((int) VehicleSettings::get('ahead_days'))->toDateString();

        return [
            'asset_id' => ['required', 'uuid'],
            'driver_id' => ['required', 'uuid'],
            'shift' => ['required', ...FieldRules::oneOf(VehicleDuty::SHIFTS)],
            'starts_at' => ['nullable', 'date_format:H:i'],
            'ends_at' => ['nullable', 'date_format:H:i'],
            'weekdays' => ['nullable', 'array', 'max:7'],
            'weekdays.*' => [...FieldRules::oneOf(['0', '1', '2', '3', '4', '5', '6'])],
            'from_on' => ['required', ...FieldRules::planDate(), 'before_or_equal:'.$last],
            'to_on' => ['nullable', ...FieldRules::planDate(), 'after_or_equal:from_on'],
            'note' => ['nullable', ...FieldRules::shortText(200)],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator) {
            [$from, $to] = [$this->input('starts_at'), $this->input('ends_at')];

            if ($validator->errors()->hasAny(['starts_at', 'ends_at']) || (blank($from) && blank($to))) {
                return;
            }

            $wrong = match (true) {
                blank($from) || blank($to) => 'hours_both',
                $from === $to && $this->input('shift') !== VehicleDuty::FULL => 'hours_same',
                $this->input('shift') === VehicleDuty::DAY && $to < $from => 'day_hours',
                default => null,
            };
            $wrong === null || $validator->errors()->add('ends_at', __('vehicle_duties.errors.'.$wrong));
        }];
    }

    /** @return array<string, mixed> as Duties::give() takes it */
    public function details(): array
    {
        return collect(['asset_id', 'driver_id', 'shift', 'starts_at', 'ends_at', 'weekdays', 'from_on', 'to_on', 'note'])->mapWithKeys(fn ($f) => [$f => $this->validated($f) ?: null])->all();
    }

    public function attributes(): array
    {
        return (array) __('vehicle_duties.fields');
    }
}
