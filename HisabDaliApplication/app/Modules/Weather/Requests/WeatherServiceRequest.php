<?php

namespace App\Modules\Weather\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Weather\Support\Services;
use App\Support\FieldRules;

/** M28.01 Which service, its key (empty keeps the saved one) and the switch. The key is never put back into the form or the session: bootstrap/app.php, dontFlash. Added by hand (batch 25). */
class WeatherServiceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();
        $this->merge(['on' => $this->boolean('on'), 'forget' => $this->boolean('forget'), 'api_key' => is_string($this->input('api_key')) ? trim($this->input('api_key')) ?: null : $this->input('api_key')]);
    }

    public function rules(): array
    {
        return [
            'service' => ['required', ...FieldRules::oneOf(Services::choices())],
            // Letters, figures and a few signs, so that a pasted sentence or address is no key.
            'api_key' => ['nullable', 'string', 'min:8', 'max:200', 'regex:/^[A-Za-z0-9._\-]+$/'],
            'on' => ['required', 'boolean'],
            'forget' => ['required', 'boolean'],
        ];
    }

    public function attributes(): array
    {
        return ['service' => __('weather_admin.choose.service'), 'api_key' => __('weather_admin.choose.api_key')];
    }
}
