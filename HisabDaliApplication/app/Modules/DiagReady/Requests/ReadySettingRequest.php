<?php

namespace App\Modules\DiagReady\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\DiagReady\Support\ReadySettings;
use App\Support\FieldRules;
use Illuminate\Validation\Rule;

/** M77.05 The switches of the SMS "your papers are ready". Added by hand (batch 45). */
class ReadySettingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // permission on the route
    }

    protected function numericFields(): array
    {
        return ['again'];
    }

    protected function textFields(): array
    {
        return ['sms_name', 'hours'];
    }

    public function rules(): array
    {
        return [
            'sms_name' => ['nullable', ...FieldRules::shortText((int) ReadySettings::get('sms_name_max'))], 'hours' => ['nullable', ...FieldRules::shortText((int) ReadySettings::get('hours_max'))],
            'sms' => ['nullable', 'boolean'], 'owed' => ['nullable', 'boolean'], 'again' => ['required', Rule::in(ReadySettings::AGAIN)],
        ];
    }

    /** @return array<string, mixed> */
    public function values(): array
    {
        $text = fn (string $k) => blank($this->validated($k)) ? null : (string) $this->validated($k);

        return ['sms_name' => $text('sms_name'), 'hours' => $text('hours'), 'sms' => $this->boolean('sms'), 'owed' => $this->boolean('owed'), 'again' => (int) $this->validated('again')];
    }

    public function attributes(): array
    {
        return array_map(strval(...), (array) __('diag_ready.fields'));
    }
}
