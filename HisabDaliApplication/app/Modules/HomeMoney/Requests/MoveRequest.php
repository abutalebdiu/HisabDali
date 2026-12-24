<?php

namespace App\Modules\HomeMoney\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\HomeMoney\Support\HomeBook;
use App\Modules\HomeMoney\Support\HomeMoneySettings;
use App\Modules\Ledger\Support\Money;
use App\Support\Access\CurrentBusiness;
use App\Support\FieldRules;
use Illuminate\Validation\Rule;

/** M52.05 Moving money between two own accounts; the charge is what the bank or bKash took, typed, never guessed. Added by hand (batch 32). */
class MoveRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['amount', 'charge'];
    }

    protected function textFields(): array
    {
        return ['words'];
    }

    public function rules(): array
    {
        $accounts = Rule::in(array_map(fn (array $a) => (string) $a['account']->getKey(), HomeBook::accounts(CurrentBusiness::get())));

        return [
            'from' => ['required', 'uuid', $accounts],
            'to' => ['required', 'uuid', $accounts, 'different:from'],
            'amount' => ['required', ...FieldRules::money()],
            'charge' => ['nullable', ...FieldRules::moneyOrZero()],
            'day' => ['required', ...FieldRules::businessDate()],
            'words' => ['nullable', ...FieldRules::longText((int) HomeMoneySettings::get('words_max'))],
            'form_key' => ['required', 'uuid'],
        ];
    }

    /** @return array{from: string, to: string, paisa: int, charge: int, day: string, words: ?string, form_key: string} */
    public function wanted(): array
    {
        $paisa = fn (mixed $taka) => blank($taka) ? 0 : Money::toPaisa(number_format((float) $taka, 2, '.', ''));
        $v = $this->validated();

        return ['from' => (string) $v['from'], 'to' => (string) $v['to'], 'paisa' => $paisa($v['amount']), 'charge' => $paisa($v['charge'] ?? null), 'day' => (string) $v['day'], 'words' => $v['words'] ?? null, 'form_key' => strtolower((string) $v['form_key'])];
    }

    public function messages(): array
    {
        return ['to.different' => __('home_accounts.errors.same')];
    }

    public function attributes(): array
    {
        return (array) __('home_accounts.move.fields');
    }
}
