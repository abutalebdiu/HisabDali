<?php

namespace App\Modules\ModuleRegistry\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\ModuleRegistry\Support\ModuleSettings;
use Illuminate\Contracts\Validation\Validator;

/**
 * M31.03 The settings form of one module, made from config
 * business.module_settings (FR-M31.03-06): limits from there, Bangla digits
 * taken, a key that is not a field of the module refused. Added by hand
 * (batch 49).
 */
class ModuleSettingsRequest extends FormRequest
{
    /** @return array<string, array<string, mixed>> */
    private function fields(): array
    {
        return ModuleSettings::fields((string) $this->route('code'));
    }

    protected function numericFields(): array
    {
        return ['version', ...array_map(fn (string $k) => 'settings.'.$k, array_keys(array_filter($this->fields(), fn (array $f) => $f['type'] === 'int')))];
    }

    public function rules(): array
    {
        $rules = ['version' => ['required', 'integer', 'min:1'], 'settings' => ['nullable', 'array']];

        foreach ($this->fields() as $key => $field) {
            $rules['settings.'.$key] = $field['type'] === 'bool' ? ['nullable', 'boolean'] : ['required', 'integer', 'min:'.$field['min'], 'max:'.$field['max']];
        }

        return $rules;
    }

    public function attributes(): array
    {
        return array_combine(array_map(fn (string $k) => 'settings.'.$k, array_keys($this->fields())), array_map(fn (array $f) => ModuleSettings::word($f['label']), array_values($this->fields())));
    }

    public function after(): array
    {
        return [function (Validator $validator) {
            if (array_diff_key((array) $this->input('settings', []), $this->fields()) !== []) {
                $validator->errors()->add('settings', __('business_modules.settings.unknown'));
            }
        }];
    }

    /** @return array<string, bool|int> a box that is not ticked sends nothing and means no */
    public function values(): array
    {
        $sent = (array) $this->validated('settings', []);

        return array_map(fn (string $key) => $this->fields()[$key]['type'] === 'bool' ? (bool) ($sent[$key] ?? false) : (int) $sent[$key],
            array_combine($keys = array_keys($this->fields()), $keys));
    }
}
