<?php

namespace App\Modules\SackAdvances\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Ledger\Support\Money;
use App\Modules\SackAdvances\Models\SackAdvanceStep;
use App\Support\Access\CurrentBusiness;
use App\Support\BanglaInput;
use App\Support\FieldRules;
use Illuminate\Validation\Rule;

/** M61.04 One more thing that happened to an advance: money, the word of the lender, or sacks let go. Added by hand (batch 37). */
class AdvanceStepRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['amount', 'sacks.*'];
    }

    protected function textFields(): array
    {
        return ['who', 'step_note'];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();
        is_string($this->input('on_day')) && $this->merge(['on_day' => trim((string) BanglaInput::digits($this->input('on_day')))]);
    }

    public function rules(): array
    {
        $kind = $this->input('kind');
        $money = is_string($kind) && isset(SackAdvanceStep::MONEY[$kind]);
        $words = in_array($kind, ['paid_direct', 'said', 'freed'], true);

        return [
            'form_key' => ['required', 'uuid'],
            'kind' => ['required', ...FieldRules::oneOf(SackAdvanceStep::KINDS)],
            'on_day' => ['required', ...FieldRules::businessDate()],
            'amount' => $kind === 'freed' ? ['exclude'] : ['required', ...($kind === 'said' ? FieldRules::moneyOrZero() : FieldRules::money())],
            'account_id' => $money ? ['required', 'uuid', Rule::exists('accounts', 'id')->where('business_id', CurrentBusiness::id())->where('is_payment_account', true)] : ['exclude'],
            'who' => $words ? ['required', ...FieldRules::shortText(80)] : ['exclude'],
            'step_note' => ['nullable', ...FieldRules::shortText(200)],
            'sacks' => $kind === 'freed' ? ['nullable', 'array', 'max:500'] : ['exclude'],
            'sacks.*' => $kind === 'freed' ? ['nullable', 'integer', 'min:0', 'max:1000000'] : ['exclude'],
            'all' => $kind === 'freed' ? ['nullable', 'boolean'] : ['exclude'],
        ];
    }

    public function attributes(): array
    {
        return ['sacks.*' => __('sack_advances.fields.how_many')] + array_map(strval(...), (array) __('sack_advances.fields'));
    }

    /** @return array<string, mixed> as SackAdvances::step() takes it */
    public function details(): array
    {
        $v = $this->validated();

        return ['paisa' => isset($v['amount']) ? Money::toPaisa((string) $v['amount']) : 0, 'note' => $v['step_note'] ?? null] + $v;
    }
}
