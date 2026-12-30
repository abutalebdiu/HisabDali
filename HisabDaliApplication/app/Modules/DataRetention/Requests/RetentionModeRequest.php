<?php

namespace App\Modules\DataRetention\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\DataRetention\Support\RetentionMode;
use App\Support\FieldRules;

/** M26.06 Switching the deleting on or back to counting only: a reason and a fresh authenticator code. Added by hand (batch 49). */
class RetentionModeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['code'];
    }

    protected function textFields(): array
    {
        return ['reason'];
    }

    public function rules(): array
    {
        return [
            'mode' => ['required', ...FieldRules::oneOf([RetentionMode::REAL, RetentionMode::REHEARSAL])],
            'run' => ['nullable', 'required_if:mode,'.RetentionMode::REAL, 'uuid'],
            'seen' => ['exclude_unless:mode,'.RetentionMode::REAL, 'accepted'],
            'reason' => ['required', ...FieldRules::shortText(250), 'min:10'],
            'code' => ['required', 'string', 'max:20'],
        ];
    }

    public function attributes(): array
    {
        return ['reason' => __('data_retention.fields.reason'), 'code' => __('system_health.restore.code')];
    }

    public function messages(): array
    {
        return ['seen.accepted' => __('retention_plan.seen_needed')];
    }
}
