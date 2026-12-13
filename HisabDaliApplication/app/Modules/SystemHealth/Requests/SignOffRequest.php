<?php

namespace App\Modules\SystemHealth\Requests;

use App\Http\Requests\FormRequest;
use App\Support\FieldRules;

/**
 * M26.02 Super admin sign-off of a passed DR drill or incident restore,
 * with step-up: a fresh authenticator code (Bangla digits accepted).
 * Added by hand.
 */
class SignOffRequest extends FormRequest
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
        return ['note'];
    }

    public function rules(): array
    {
        return [
            'code' => ['required', 'string', 'max:20'],
            'note' => ['nullable', ...FieldRules::shortText(500)],
        ];
    }

    public function attributes(): array
    {
        return ['code' => __('system_health.restore.code'), 'note' => __('system_health.alerts.note')];
    }
}
