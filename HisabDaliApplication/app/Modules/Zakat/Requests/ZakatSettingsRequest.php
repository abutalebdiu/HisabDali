<?php

namespace App\Modules\Zakat\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Zakat\Support\ZakatSettings;
use App\Support\FieldRules;

/** M13.19 Who confirmed the method and when (both or neither), the admin's words, and the starting choices. Added by hand (batch 26). */
class ZakatSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function textFields(): array
    {
        return ['scholar', 'words'];
    }

    public function rules(): array
    {
        $rules = [
            'scholar' => ['nullable', 'required_with:checked_on', ...FieldRules::shortText(150)],
            'checked_on' => ['nullable', 'required_with:scholar', ...FieldRules::businessDate()],
            'words' => ['nullable', ...FieldRules::longText(600)],
        ];

        foreach (ZakatSettings::CHOICES as $key => $allowed) {
            $rules[$key] = ['required', ...FieldRules::oneOf($allowed)];
        }

        return $rules;
    }

    /** @return array<string, ?string> */
    public function values(): array
    {
        return $this->validated() + ['scholar' => null, 'checked_on' => null, 'words' => null];
    }

    public function attributes(): array
    {
        return (array) __('zakat.admin.fields') + array_map(fn (array $c) => $c['label'], (array) __('zakat.choices'));
    }
}
