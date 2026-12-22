<?php

namespace App\Modules\CodRemits\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Cashbook\Support\MoneyAccounts;
use App\Modules\CodRemits\Support\CodRemitSettings;
use App\Support\Display;
use App\Support\FieldRules;

/** M18.07 A new handing over: whose, when, into which account, and the orders ticked or the courier's own file. Added by hand (batch 16). */
class RemitNewRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function textFields(): array
    {
        return ['holder_name', 'reference'];
    }

    public function rules(): array
    {
        return [
            // An agent's money comes in at /panel/agent_money, with their fees (M19.07, batch 17).
            'carrier_kind' => ['required', ...FieldRules::oneOf(array_values(array_diff(CodRemitSettings::KINDS, ['agent'])))],
            'holder_name' => ['nullable', ...FieldRules::shortText(100)],
            'remitted_on' => ['required', ...FieldRules::businessDate()],
            'account_id' => ['required', ...FieldRules::oneOf(array_map(strval(...), array_keys(MoneyAccounts::options())))],
            'reference' => ['nullable', ...FieldRules::shortText(60)],
            'file' => ['nullable', 'file', 'extensions:csv,xlsx', 'max:'.(int) CodRemitSettings::get('max_kb')],
            'orders' => ['nullable', 'array', 'max:'.(int) CodRemitSettings::get('max_lines')],
            'orders.*' => ['uuid'],
        ];
    }

    public function messages(): array
    {
        return ['file.extensions' => __('imports.errors.bad_type'), 'file.max' => __('imports.errors.too_large', ['max' => Display::number((int) CodRemitSettings::get('max_kb'))])];
    }

    /** @return array<string, mixed> as CodRemits::create() takes it */
    public function remit(): array
    {
        return array_intersect_key($this->validated(), array_flip(['carrier_kind', 'holder_name', 'remitted_on', 'account_id', 'reference'])) + ['holder_name' => null, 'reference' => null];
    }

    public function attributes(): array
    {
        return (array) __('cod_remit.fields');
    }
}
