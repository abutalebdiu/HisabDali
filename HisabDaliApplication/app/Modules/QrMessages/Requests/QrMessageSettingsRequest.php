<?php

namespace App\Modules\QrMessages\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\QrMessages\Support\QrMessageSettings;
use App\Support\FieldRules;

/** M35.04 The limits of writing from a QR page. Added by hand (batch 23). */
class QrMessageSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return array_keys(QrMessageSettings::RANGES);
    }

    public function rules(): array
    {
        return array_map(fn (array $range) => ['required', ...FieldRules::count(...$range)], QrMessageSettings::RANGES) + ['enabled' => ['nullable', 'boolean']];
    }

    /** @return array<string, mixed> */
    public function values(): array
    {
        return array_map(intval(...), $this->safe()->only(array_keys(QrMessageSettings::RANGES))) + ['enabled' => $this->boolean('enabled')];
    }

    public function attributes(): array
    {
        return (array) __('qr_messages.settings.fields');
    }
}
