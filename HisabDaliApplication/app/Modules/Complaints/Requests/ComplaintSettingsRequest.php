<?php

namespace App\Modules\Complaints\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Complaints\Support\ComplaintSettings;
use App\Support\FieldRules;
use Illuminate\Validation\Validator;

/** M20.01 The time limits of complaints. Added by hand (batch 15). */
class ComplaintSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return array_keys(ComplaintSettings::RANGES);
    }

    public function rules(): array
    {
        return array_map(fn (array $range) => ['required', ...FieldRules::count(...$range)], ComplaintSettings::RANGES);
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            // The seller's time is a part of the whole, or HisabDali would never see it before it is late.
            if ($validator->errors()->isEmpty() && (int) $this->input('seller_hours') > (int) $this->input('due_hours')) {
                $validator->errors()->add('seller_hours', __('complaint.errors.seller_hours'));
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
        return __('complaint.settings.fields');
    }
}
