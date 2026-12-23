<?php

namespace App\Modules\SalonServices\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\SalonServices\Support\SalonSettings;
use App\Modules\SalonServices\Support\Staff;
use App\Support\Access\CurrentBusiness;
use App\Support\BanglaInput;
use App\Support\FieldRules;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/** M42.01 Somebody of the staff: what they do and when. Added by hand (batch 26). */
class SalonStaffRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Checked on the route (permission middleware).
        return true;
    }

    protected function numericFields(): array
    {
        return ['sort'];
    }

    protected function mobileFields(): array
    {
        return ['mobile'];
    }

    protected function textFields(): array
    {
        return ['name'];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();
        $this->merge(['hours' => array_map(fn ($row) => is_array($row) ? array_map(fn ($v) => is_string($v) ? substr((string) BanglaInput::digits(trim($v)), 0, 5) : $v, $row) : $row, (array) $this->input('hours', []))]);
    }

    public function rules(): array
    {
        $logins = array_map('strval', array_keys(Staff::freeLogins(CurrentBusiness::get(), $this->route('salon_staff')?->membership_id)));

        return [
            'name' => ['required', ...FieldRules::personName()],
            'mobile' => ['nullable', ...FieldRules::mobile()],
            'same_person' => ['nullable', 'boolean'],
            'colour' => ['required', ...FieldRules::oneOf((array) SalonSettings::get('colours'))],
            'sort' => ['nullable', ...FieldRules::count(0, 9999)],
            'membership_id' => ['nullable', 'uuid', Rule::in($logins)],
            'all_services' => ['nullable', 'boolean'],
            'services' => ['nullable', 'array', 'max:500'],
            'services.*' => ['uuid'],
            'own_hours' => ['nullable', 'boolean'],
            'hours' => ['array', 'max:7'],
            'hours.*' => ['array:off,from,to,break_from,break_to'],
            'hours.*.off' => ['nullable', 'boolean'],
            ...array_fill_keys(['hours.*.from', 'hours.*.to', 'hours.*.break_from', 'hours.*.break_to'], ['nullable', 'date_format:H:i']),
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator) {
            if (! $this->boolean('all_services') && (array) $this->input('services', []) === []) {
                $validator->errors()->add('services', __('salon_services.errors.services'));
            }

            if (! $this->boolean('own_hours') || $validator->errors()->has('hours.*')) {
                return;
            }

            foreach (range(0, 6) as $day) {
                $row = (array) $this->input('hours.'.$day, []);
                [$from, $to, $rest, $back] = [$row['from'] ?? null, $row['to'] ?? null, $row['break_from'] ?? null, $row['break_to'] ?? null];

                if (! empty($row['off'])) {
                    continue;
                }

                if (blank($from) || blank($to) || $from >= $to) {
                    $validator->errors()->add('hours.'.$day.'.from', __('salon_services.errors.hours_order', ['day' => __('salon_services.weekdays.'.$day)]));
                } elseif (filled($rest) !== filled($back) || (filled($rest) && ! ($from < $rest && $rest < $back && $back < $to))) {
                    $validator->errors()->add('hours.'.$day.'.break_from', __('salon_services.errors.break_order', ['day' => __('salon_services.weekdays.'.$day)]));
                }
            }
        }];
    }

    /** As Staff::create() and change() take it. @return array<string, mixed> */
    public function details(): array
    {
        $data = $this->validated();
        $hours = null;

        if ($data['own_hours'] ?? false) {
            foreach (range(0, 6) as $day) {
                $row = (array) ($data['hours'][$day] ?? []);
                $off = (bool) ($row['off'] ?? false);
                $hours[] = ['off' => $off, 'from' => ($row['from'] ?? null) ?: '10:00', 'to' => ($row['to'] ?? null) ?: '20:00', 'break_from' => $off ? null : (($row['break_from'] ?? null) ?: null), 'break_to' => $off ? null : (($row['break_to'] ?? null) ?: null)];
            }
        }

        return ['name' => $data['name'], 'mobile' => $data['mobile'] ?? null, 'colour' => $data['colour'], 'membership_id' => $data['membership_id'] ?? null,
            'all_services' => (bool) ($data['all_services'] ?? false), 'services' => $data['services'] ?? [], 'hours' => $hours]
            + (isset($data['sort']) ? ['sort' => (int) $data['sort']] : []);
    }

    public function attributes(): array
    {
        return (array) __('salon_services.fields') + collect(['from', 'to', 'break_from', 'break_to'])->mapWithKeys(fn ($f) => ['hours.*.'.$f => __('salon_services.fields.'.$f)])->all();
    }
}
