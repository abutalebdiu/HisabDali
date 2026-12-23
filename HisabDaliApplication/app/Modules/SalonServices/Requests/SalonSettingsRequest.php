<?php

namespace App\Modules\SalonServices\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\SalonServices\Support\SalonSettings;
use App\Support\BanglaInput;
use App\Support\Display;
use App\Support\FieldRules;
use Carbon\CarbonImmutable;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/** M42.01 Opening hours, closed days and the rules of booking of a salon. Added by hand (batch 26). */
class SalonSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Checked on the route (permission middleware).
        return true;
    }

    protected function numericFields(): array
    {
        return ['slot_minutes', 'ahead_days', 'grace_minutes', 'chairs'];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();
        $this->merge(['hours' => array_map(fn ($row) => is_array($row) ? array_map(fn ($v) => is_string($v) ? substr((string) BanglaInput::digits(trim($v)), 0, 5) : $v, $row) : $row, (array) $this->input('hours', []))]);
    }

    public function rules(): array
    {
        $today = CarbonImmutable::now('Asia/Dhaka');

        return [
            'hours' => ['required', 'array', 'max:7'],
            'hours.*' => ['array:open,from,to'],
            'hours.*.open' => ['nullable', 'boolean'],
            'hours.*.from' => ['nullable', 'date_format:H:i'],
            'hours.*.to' => ['nullable', 'date_format:H:i'],
            'closed' => ['nullable', 'array', 'max:400'],
            'closed.*' => ['date_format:Y-m-d'],
            'closed_from' => ['nullable', 'required_with:closed_to', 'date_format:Y-m-d', 'after_or_equal:'.$today->toDateString(), 'before_or_equal:'.$today->addDays(400)->toDateString()],
            'closed_to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:closed_from', 'before_or_equal:'.$today->addDays(400)->toDateString()],
            'slot_minutes' => ['required', 'integer', Rule::in((array) SalonSettings::get('slot_choices'))],
            'ahead_days' => ['required', ...FieldRules::count(...SalonSettings::get('ahead_range'))],
            'grace_minutes' => ['required', ...FieldRules::count(...SalonSettings::get('grace_range'))],
            'chairs' => ['required', ...FieldRules::count(...SalonSettings::get('chairs_range'))],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator) {
            foreach (range(0, 6) as $day) {
                $row = (array) $this->input('hours.'.$day, []);

                if (! empty($row['open']) && (blank($row['from'] ?? null) || blank($row['to'] ?? null) || $row['from'] >= $row['to'])) {
                    $validator->errors()->add('hours.'.$day.'.from', __('salon_services.errors.hours_order', ['day' => __('salon_services.weekdays.'.$day)]));
                }
            }

            if ($validator->errors()->isEmpty() && count($this->closed()) > ($most = (int) SalonSettings::get('closed_max'))) {
                $validator->errors()->add('closed_from', __('salon_services.errors.closed_many', ['n' => Display::number($most)]));
            }
        }];
    }

    /** As SalonSettings::save() takes it. @return array<string, mixed> */
    public function values(): array
    {
        $data = $this->validated();
        $hours = array_map(fn (int $day) => [
            'off' => empty($data['hours'][$day]['open']), 'from' => ($data['hours'][$day]['from'] ?? null) ?: '10:00', 'to' => ($data['hours'][$day]['to'] ?? null) ?: '20:00',
        ], range(0, 6));

        return ['hours' => $hours, 'closed' => $this->closed()] + array_map(intval(...), array_intersect_key($data, array_flip(['slot_minutes', 'ahead_days', 'grace_minutes', 'chairs'])));
    }

    /** The days still ticked and the new ones; days gone by fall away. @return list<string> */
    private function closed(): array
    {
        $days = (array) $this->input('closed', []);

        if (filled($from = $this->input('closed_from'))) {
            for ($day = CarbonImmutable::parse($from), $last = CarbonImmutable::parse($this->input('closed_to') ?: $from); $day->lte($last); $day = $day->addDay()) {
                $days[] = $day->toDateString();
            }
        }

        $today = CarbonImmutable::now('Asia/Dhaka')->toDateString();
        $days = array_values(array_unique(array_filter($days, fn ($d) => is_string($d) && $d >= $today)));
        sort($days);

        return $days;
    }

    public function attributes(): array
    {
        return (array) __('salon_services.fields') + ['hours.*.from' => __('salon_services.fields.from'), 'hours.*.to' => __('salon_services.fields.to')];
    }
}
