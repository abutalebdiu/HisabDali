<?php

namespace App\Modules\TravelPackages\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\TravelPackages\Support\TravelSettings;
use App\Support\FieldRules;

/** M44.01 Registrations of the agency, and from when papers are warned about. Added by hand (batch 27). */
class TravelSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Checked on the route (permission middleware).
        return true;
    }

    protected function numericFields(): array
    {
        return array_keys((array) TravelSettings::get('ranges'));
    }

    protected function textFields(): array
    {
        return array_map(fn (string $k) => $k.'_no', TravelSettings::LICENCES);
    }

    public function rules(): array
    {
        $rules = [];

        foreach (TravelSettings::LICENCES as $key) {
            $rules[$key.'_no'] = ['nullable', ...FieldRules::shortText(60)];
            $rules[$key.'_until'] = ['nullable', 'date_format:Y-m-d', 'after_or_equal:2000-01-01', 'before_or_equal:2100-12-31'];
        }

        foreach ((array) TravelSettings::get('ranges') as $key => $range) {
            $rules[$key] = ['required', ...FieldRules::count(...$range)];
        }

        return $rules;
    }

    /** As TravelSettings::save() takes it. @return array<string, mixed> */
    public function values(): array
    {
        $data = $this->validated();

        return array_replace($data, array_map(fn ($k) => (int) $data[$k], array_combine($keys = array_keys((array) TravelSettings::get('ranges')), $keys)));
    }

    public function attributes(): array
    {
        return (array) __('travel_packages.settings.fields');
    }
}
