<?php

namespace App\Modules\Zakat\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Ledger\Support\Money;
use App\Modules\Vouchers\Controllers\TransferController;
use App\Support\FieldRules;
use Illuminate\Validation\Rule;

/** M13.19 Zakat given: how much, when, out of which money; to whom only if the person wants to write it. Added by hand (batch 26). */
class GiveRequest extends FormRequest
{
    /** The own pocket among the places money can come from. */
    public const OWN = 'own';

    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['amount'];
    }

    protected function textFields(): array
    {
        return ['whom'];
    }

    public function rules(): array
    {
        return [
            'form_key' => ['required', 'uuid'],
            'amount' => ['required', ...FieldRules::money()],
            'paid_on' => ['required', ...FieldRules::businessDate()],
            'source' => ['required', Rule::in([self::OWN, ...TransferController::paymentAccounts()->pluck('id')->map(strval(...))->all()])],
            'whom' => ['nullable', ...FieldRules::shortText(120)],
        ];
    }

    /** @return array{form_key: string, paid_on: string, paisa: int, account_id: ?string, whom: ?string} */
    public function values(): array
    {
        $data = $this->validated();

        return ['form_key' => strtolower($data['form_key']), 'paid_on' => $data['paid_on'], 'paisa' => Money::toPaisa(number_format((float) $data['amount'], 2, '.', '')),
            'account_id' => $data['source'] === self::OWN ? null : $data['source'], 'whom' => $data['whom'] ?? null];
    }

    public function attributes(): array
    {
        return (array) __('zakat.fields');
    }
}
