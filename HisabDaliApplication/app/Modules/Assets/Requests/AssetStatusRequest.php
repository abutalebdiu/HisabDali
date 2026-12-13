<?php

namespace App\Modules\Assets\Requests;

use App\Http\Requests\FormRequest;
use App\Models\Asset;
use App\Support\BanglaInput;
use App\Support\FieldRules;
use Illuminate\Validation\Rule;

/**
 * M33.01 Archive, sell or retire an asset (BR-M33.01-05). The reason is
 * required for sold and retired (config hisabdali.assets.reason_required),
 * 3 to 250 characters; the date is a business date, today by default.
 * Added by hand.
 */
class AssetStatusRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function textFields(): array
    {
        return ['reason'];
    }

    protected function prepareForValidation(): void
    {
        $this->normalizeBanglaInput();

        if (is_string($this->input('on'))) {
            $this->merge(['on' => BanglaInput::digits(trim($this->input('on')))]);
        }
    }

    public function rules(): array
    {
        [$min, $max] = array_pad((array) config('hisabdali.assets.reason', [3, 250]), 2, 250);
        $needs = (array) config('hisabdali.assets.reason_required', [Asset::SOLD, Asset::RETIRED]);

        return [
            'status' => ['required', 'string', Rule::in([Asset::SOLD, Asset::RETIRED, Asset::ARCHIVED])],
            'reason' => [Rule::requiredIf(in_array($this->input('status'), $needs, true)), 'nullable', 'min:'.$min, ...FieldRules::shortText((int) $max)],
            'on' => ['nullable', ...FieldRules::businessDate()],
        ];
    }

    public function attributes(): array
    {
        return [
            'status' => __('assets.fields.status'),
            'reason' => __('assets.fields.status_reason'),
            'on' => __('assets.fields.status_on'),
        ];
    }
}
