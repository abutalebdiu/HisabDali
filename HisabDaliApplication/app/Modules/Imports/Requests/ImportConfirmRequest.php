<?php

namespace App\Modules\Imports\Requests;

use App\Http\Requests\FormRequest;

/** M26.10 Confirm: the token of the last preview (§7.10 preview_token). Added by hand. */
class ImportConfirmRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return [];
    }

    protected function textFields(): array
    {
        return [];
    }

    public function rules(): array
    {
        return ['preview_token' => ['required', 'string', 'max:64']];
    }

    public function messages(): array
    {
        return ['preview_token.required' => __('imports.errors.stale_preview')];
    }
}
