<?php

namespace App\Modules\Weather\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Weather\Support\WeatherSettings;
use App\Support\FieldRules;
use Illuminate\Validation\Validator;

/** M28.01 How often the service is asked, and the limits of the advice and the warnings. Added by hand (batch 25). */
class WeatherSettingsRequest extends FormRequest
{
    /** The second is never less than the first. */
    private const ORDER = [['rain_care', 'rain_no'], ['rain_mm', 'wash_mm'], ['wind_care', 'wind_no']];

    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return array_keys(WeatherSettings::RANGES);
    }

    public function rules(): array
    {
        return array_map(fn (array $range) => ['required', ...FieldRules::count(...$range)], WeatherSettings::RANGES);
    }

    public function after(): array
    {
        return [function (Validator $v): void {
            foreach (self::ORDER as [$less, $more]) {
                if ($v->errors()->hasAny([$less, $more]) === false && (int) $this->input($more) < (int) $this->input($less)) {
                    $v->errors()->add($more, __('weather_admin.settings.order', ['other' => __('weather_admin.settings.fields.'.$less)]));
                }
            }
        }];
    }

    /** @return array<string, int> */
    public function values(): array
    {
        return array_map(intval(...), $this->validated());
    }

    public function attributes(): array
    {
        return (array) __('weather_admin.settings.fields');
    }
}
