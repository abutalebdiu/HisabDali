<?php

namespace App\Modules\DairyCows\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Cashbook\Support\MoneyAccounts;
use App\Modules\Ledger\Support\Money;
use App\Modules\LivestockBooks\Requests\TradeRequest;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;
use App\Support\BanglaInput;
use App\Support\FieldRules;
use Illuminate\Validation\Rule;

/** M58.01 A cow leaves the farm: sold, died, given away, slaughtered for the own house. Added by hand (batch 35). */
class LeaveRequest extends FormRequest
{
    public const HOWS = ['sold', 'died', 'given', 'eaten'];

    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['price', 'paid', 'kg', 'worth', 'transport'];
    }

    protected function textFields(): array
    {
        return ['party_name', 'cause', 'wait_reason', 'notes'];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();
        is_string($this->input('done_on')) && $this->merge(['done_on' => trim((string) BanglaInput::digits($this->input('done_on')))]);
    }

    public function rules(): array
    {
        $how = $this->input('how');
        $sold = $how === 'sold';

        return [
            'form_key' => ['required', 'uuid'],
            'how' => ['required', ...FieldRules::oneOf(self::HOWS)],
            'done_on' => ['required', ...FieldRules::businessDate()],
            'price' => $sold ? ['required', ...FieldRules::money()] : ['exclude'],
            'pay' => $sold ? ['required', ...FieldRules::oneOf(['now', 'part', 'due'])] : ['exclude'],
            'paid' => $sold && $this->input('pay') === 'part' ? ['required', ...FieldRules::money()] : ['exclude'],
            'payment_account_id' => $sold ? ['nullable', ...FieldRules::oneOf(array_keys(MoneyAccounts::options()))] : ['exclude'],
            'party_id' => in_array($how, ['sold', 'given'], true) ? ['nullable', 'uuid', Rule::exists('parties', 'id')->where('business_id', CurrentBusiness::id())] : ['exclude'],
            'party_name' => in_array($how, ['sold', 'given'], true) && Access::allows(TradeRequest::PARTY_KEY) ? ['nullable', 'min:2', ...FieldRules::shortText(100)] : ['exclude'],
            'transport' => $sold ? ['nullable', ...FieldRules::moneyOrZero()] : ['exclude'],
            'kg' => $how === 'died' ? ['exclude'] : ['nullable', 'numeric', 'decimal:0,2', 'min:1', 'max:3000'],
            'worth' => $how === 'eaten' ? ['nullable', ...FieldRules::money()] : ['exclude'],
            'cause' => $how === 'died' ? ['nullable', ...FieldRules::shortText(200)] : ['exclude'],
            'wait_ok' => ['nullable', 'boolean'],
            'wait_reason' => ['nullable', ...FieldRules::shortText(200)],
            'notes' => ['nullable', ...FieldRules::shortText(300)],
        ];
    }

    /** @return array<string, mixed> as Trades::write() takes it */
    public function trade(): array
    {
        $v = $this->validated();
        $paisa = fn (mixed $taka) => blank($taka) ? 0 : Money::toPaisa((string) $taka);

        return [
            'form_key' => strtolower((string) $v['form_key']), 'kind' => ['sold' => 'sale', 'given' => 'give', 'eaten' => 'home'][$v['how']] ?? null, 'what' => 'heads', 'done_on' => $v['done_on'],
            'lines' => [['heads' => 1, 'qty' => $v['kg'] ?? null, 'amount_paisa' => $paisa($v['price'] ?? $v['worth'] ?? null)]],
            'pay' => $v['pay'] ?? 'now', 'paid_paisa' => $paisa($v['paid'] ?? null), 'payment_account_id' => ($v['payment_account_id'] ?? '') ?: null, 'party_id' => ($v['party_id'] ?? '') ?: null, 'party_name' => $v['party_name'] ?? null,
            'transport_paisa' => $paisa($v['transport'] ?? null), 'wait_ok' => (bool) ($v['wait_ok'] ?? false), 'wait_reason' => ($v['wait_reason'] ?? '') ?: null, 'note' => ($v['notes'] ?? '') ?: null,
        ];
    }

    public function attributes(): array
    {
        return ['paid' => __('dairy_cows.fields.took'), 'payment_account_id' => __('dairy_cows.fields.payment_account_id_in')] + (array) __('dairy_cows.fields');
    }
}
