<?php

namespace App\Modules\FreeMoney\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\FreeProjects\Support\Fx;
use App\Support\FieldRules;

/** M47.03 Money taken out of a wallet, and what of it came; one form when it came already. Added by hand (batch 29). */
class WithdrawRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['amount', 'fee', 'got', 'fee_taka', 'tax'];
    }

    protected function textFields(): array
    {
        return ['reference', 'note', 'certificate_no'];
    }

    public function rules(): array
    {
        $new = $this->route('withdrawal') === null;
        $came = ! $new || $this->boolean('arrived');

        return ($new ? [
            'form_key' => ['required', 'uuid'], 'amount' => ['required', ...FieldRules::money()], 'to' => ['required', 'string', 'regex:/^(account|wallet):[0-9a-f-]{36}$/'], 'left_on' => ['required', ...FieldRules::businessDate()], 'arrived' => ['nullable', 'boolean'],
            'reference' => ['nullable', ...FieldRules::shortText(80)], 'note' => ['nullable', ...FieldRules::shortText(150)],
        ] : []) + [
            'fee' => ['nullable', ...FieldRules::moneyOrZero()], 'sure' => ['nullable', 'boolean'],
        ] + ($came ? [
            'came_on' => ['required', ...FieldRules::businessDate()], 'got' => ['nullable', ...FieldRules::moneyOrZero()], 'fee_taka' => ['nullable', ...FieldRules::moneyOrZero()], 'tax' => ['nullable', ...FieldRules::moneyOrZero()],
            'certificate_no' => ['nullable', ...FieldRules::shortText(80)], 'paper' => ['nullable', 'boolean'],
        ] : []);
    }

    public function attributes(): array
    {
        return collect(['amount', 'to', 'left_on', 'reference', 'note', 'fee', 'came_on', 'got', 'fee_taka', 'tax', 'certificate_no'])->mapWithKeys(fn (string $f) => [$f => __('free_money.fields.'.$f)])->all();
    }

    /** As Withdrawals::send() wants it. @return array<string, mixed> */
    public function details(): array
    {
        [$kind, $id] = explode(':', (string) $this->validated('to'));

        return ['minor' => (int) Fx::minor($this->validated('amount')), 'fee_minor' => (int) Fx::minor($this->validated('fee')), 'account_id' => $kind === 'account' ? $id : null, 'to_wallet_id' => $kind === 'wallet' ? $id : null,
            'arrived' => $this->boolean('arrived') ? $this->arrival($kind === 'wallet') : null] + $this->safe()->only(['form_key', 'left_on', 'reference', 'note']);
    }

    /** As Withdrawals::arrive() wants it. @return array<string, mixed> */
    public function arrival(bool $toWallet): array
    {
        return ['came_on' => (string) $this->validated('came_on'), 'sure' => $this->boolean('sure')] + ($this->exists('fee') ? ['fee_minor' => (int) Fx::minor($this->validated('fee'))] : []) + ($toWallet ? [] : [
            'got' => (int) Fx::minor($this->validated('got')), 'fee' => (int) Fx::minor($this->validated('fee_taka')), 'tax' => (int) Fx::minor($this->validated('tax')),
            'certificate_no' => $this->validated('certificate_no'), 'paper_on' => $this->boolean('paper') ? now('Asia/Dhaka')->toDateString() : null,
        ]);
    }
}
