<?php

namespace App\Modules\MfsFloats\Requests;

use App\Http\Requests\FormRequest;
use App\Support\FieldRules;

/** M65.01 The drawer of the counter: which cash account, and below what he is told. Added by hand (batch 39). */
class DrawerRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['low'];
    }

    public function rules(): array
    {
        return ['account_id' => ['required', 'uuid'], 'low' => ['nullable', ...FieldRules::moneyOrZero()]];
    }

    public function attributes(): array
    {
        return ['account_id' => __('mfs_floats.drawer_account'), 'low' => __('mfs_floats.fields.low_paisa')];
    }
}
