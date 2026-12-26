<?php

namespace App\Modules\ColdOuts\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Cashbook\Support\MoneyAccounts;
use App\Modules\ColdRooms\Support\ColdSettings;
use App\Modules\Ledger\Support\Money;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;
use App\Support\BanglaInput;
use App\Support\FieldRules;
use Illuminate\Validation\Rule;

/** Validation for M61.03 sacks going out (store) and taking it back (destroy). Fields of the rent count only from who may make rent bills. Added by hand (batch 37). */
class ColdOutRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Who may open this form is checked on the route (permission middleware).
        return true;
    }

    protected function numericFields(): array
    {
        return ['sacks.*', 'discount', 'paid'];
    }

    protected function textFields(): array
    {
        return ['taken_by', 'note', 'owed_word', 'reason'];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();
        $this->merge(['out_on' => is_string($this->input('out_on')) ? trim((string) BanglaInput::digits($this->input('out_on'))) : $this->input('out_on'), 'owed_ok' => $this->boolean('owed_ok'), 'pay_all' => $this->input('pay') === 'all']);
    }

    public function rules(): array
    {
        if ($this->routeIs('*.destroy')) {
            return ['reason' => ['required', 'min:3', ...FieldRules::shortText(200)]];
        }

        $rent = Access::allows('agri.rice_mill.rent.manage');

        return [
            'form_key' => ['required', 'uuid'], 'party_id' => ['required', 'uuid', Rule::exists('parties', 'id')->where('business_id', CurrentBusiness::id())],
            'sacks' => ['required', 'array', 'max:200'], 'sacks.*' => ['nullable', ...FieldRules::count(0, (int) ColdSettings::get('sacks_max'))],
            'out_on' => ['required', ...FieldRules::businessDate(), 'after_or_equal:'.now('Asia/Dhaka')->subDays((int) ColdSettings::get('back_days'))->toDateString()], 'taken_by' => ['nullable', ...FieldRules::shortText(120)], 'note' => ['nullable', ...FieldRules::shortText(300)],
        ] + ($rent ? [
            'owed_ok' => ['boolean'], 'owed_word' => [Rule::requiredIf($this->boolean('owed_ok')), 'nullable', 'min:3', ...FieldRules::shortText(200)], 'pay_all' => ['boolean'],
            'paid' => ['nullable', ...FieldRules::moneyOrZero()], 'discount' => ['nullable', ...FieldRules::moneyOrZero()], 'payment_account_id' => ['nullable', ...FieldRules::oneOf(array_keys(MoneyAccounts::options()))],
        ] : []);
    }

    public function attributes(): array
    {
        return ['sacks.*' => __('cold_outs.fields.sacks')] + array_map(strval(...), (array) __('cold_outs.fields'));
    }

    /** @return array<string, mixed> as OutDesk takes it */
    public function details(): array
    {
        $v = $this->validated();
        $paisa = fn (string $key) => filled($v[$key] ?? null) ? Money::toPaisa((string) $v[$key]) : 0;

        return array_diff_key($v, ['paid' => 1, 'discount' => 1]) + ['paid_paisa' => $paisa('paid'), 'discount_paisa' => $paisa('discount')];
    }
}
