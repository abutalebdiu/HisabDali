<?php

namespace App\Modules\QrCodes\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\QrCodes\Support\QrSettings;
use App\Modules\QrCodes\Support\QrSheet;
use App\Support\Display;
use App\Support\FieldRules;
use Illuminate\Validation\Validator;

/** M35.01 Stickers on a page, by the admin. Added by hand (batch 18). */
class QrSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return array_keys(QrSettings::RANGES);
    }

    public function rules(): array
    {
        return array_map(fn (array $range) => ['required', ...FieldRules::count(...$range)], QrSettings::RANGES);
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            foreach (['small', 'medium', 'large'] as $size) {
                if (! QrSheet::readable($size, $this->values())) {
                    $validator->errors()->add($size.'_rows', __('qr_codes.errors.too_small', ['side' => Display::number((int) QrSettings::get('min_side'))]));
                }
            }
        }];
    }

    /** @return array<string, int> */
    public function values(): array
    {
        return array_map(intval(...), array_intersect_key($this->all(), QrSettings::RANGES));
    }

    public function attributes(): array
    {
        return (array) __('qr_codes.settings.fields');
    }
}
