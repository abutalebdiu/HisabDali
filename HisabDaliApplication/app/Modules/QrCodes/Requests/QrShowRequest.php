<?php

namespace App\Modules\QrCodes\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\QrCodes\Support\QrFields;
use App\Support\FieldRules;

/** M35.02 What a page shows: the ticked fields, for one code or for every code of a kind ("kind" in the address). Added by hand (batch 18). */
class QrShowRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $kind = (string) ($this->route('kind') ?? $this->route('code')?->kind);

        return [
            // "As for the others of this kind" on the page of one code.
            'usual' => ['nullable', 'boolean'],
            'shows' => ['nullable', 'array'],
            'shows.*' => ['required', ...FieldRules::oneOf(array_keys(QrFields::FIELDS[$kind] ?? []))],
        ];
    }

    /** @return list<string> */
    public function ticked(): array
    {
        return array_values((array) ($this->validated()['shows'] ?? []));
    }

    public function attributes(): array
    {
        return (array) __('qr_codes.fields');
    }
}
