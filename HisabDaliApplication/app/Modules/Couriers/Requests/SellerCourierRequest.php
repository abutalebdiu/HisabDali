<?php

namespace App\Modules\Couriers\Requests;

use App\Http\Requests\FormRequest;

/** M19.04 A seller's own account with a courier. A key left empty stays as it was. Added by hand (batch 17). */
class SellerCourierRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();
        $this->merge(array_map(fn ($k) => $this->boolean($k), ['enabled' => 'enabled', 'sandbox' => 'sandbox', 'auto_finish' => 'auto_finish']));
    }

    public function rules(): array
    {
        return [
            'enabled' => ['required', 'boolean'], 'sandbox' => ['required', 'boolean'], 'auto_finish' => ['required', 'boolean'],
            'keys' => ['nullable', 'array'], 'keys.*' => ['nullable', 'string', 'max:500'],
        ];
    }

    /** @return array{enabled: bool, sandbox: bool, auto_finish: bool} */
    public function switches(): array
    {
        return array_map(boolval(...), $this->safe()->only(['enabled', 'sandbox', 'auto_finish']));
    }

    /** @return array<string, ?string> */
    public function typed(): array
    {
        return array_map(fn ($v) => filled($v) ? trim((string) $v) : null, (array) $this->validated('keys'));
    }

    public function attributes(): array
    {
        return ['keys.*' => __('parcel.account.keys_title')];
    }
}
