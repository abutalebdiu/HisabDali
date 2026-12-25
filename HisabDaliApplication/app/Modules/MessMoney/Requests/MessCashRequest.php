<?php

namespace App\Modules\MessMoney\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Ledger\Support\Money;
use App\Modules\Mess\Support\MessSettings;
use App\Support\FieldRules;

/** M54.04 Money given by several members at once (sums), or one entry of one member (sum, member). Added by hand (batch 33). */
class MessCashRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // permission on the route
    }

    protected function numericFields(): array
    {
        return ['sum', 'sums.*'];
    }

    protected function textFields(): array
    {
        return ['words'];
    }

    public function many(): bool
    {
        return $this->routeIs('panel.mess_money.give.store');
    }

    public function rules(): array
    {
        $sum = [...FieldRules::money(), 'max:'.MessSettings::get('money_max')];

        return [
            ...($this->many() ? ['sums' => ['required', 'array', 'max:'.MessSettings::get('members_max')], 'sums.*' => ['nullable', ...$sum]] : ['sum' => ['required', ...$sum], 'member' => ['required', 'uuid']]),
            'account' => ['required', 'uuid'],
            'day' => ['required', ...FieldRules::businessDate()],
            'words' => ['nullable', ...FieldRules::shortText(200)],
            'form_key' => ['required', 'uuid'],
            'over' => ['nullable', 'boolean'],
        ];
    }

    /** @return array<string, int> member id => paisa */
    public function sums(): array
    {
        return array_map(fn ($s) => Money::toPaisa((string) $s), array_filter((array) $this->validated('sums'), fn ($s) => $s !== null && $s !== ''));
    }

    /** @return array<string, mixed> for MessCash */
    public function values(): array
    {
        $data = $this->validated();

        return ['account' => strtolower($data['account']), 'day' => $data['day'], 'words' => $data['words'] ?? null, 'key' => $data['form_key'], 'over' => (bool) ($data['over'] ?? false)] + ($this->many() ? [] : ['member' => $data['member'], 'paisa' => Money::toPaisa((string) $data['sum'])]);
    }

    public function messages(): array
    {
        return ['account.required' => __('mess_money.errors.place'), 'member.required' => __('mess.errors.unknown_member')];
    }

    public function attributes(): array
    {
        return (array) __('mess_money.fields') + ['sums.*' => __('mess_money.fields.sum')];
    }
}
