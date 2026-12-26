<?php

namespace App\Modules\FatCosts\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Cashbook\Support\MoneyAccounts;
use App\Modules\IncomeExpense\Support\CategoryVouchers;
use App\Modules\Ledger\Support\Money;
use App\Modules\FatCosts\Support\FatCostSettings;
use App\Support\BanglaInput;
use App\Support\FieldRules;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Validation\Validator;

/** M59.02 One wage or bill shared over the animals by the days they were there; the way of PoultryProfit. Added by hand (batch 36). */
class LabourRequest extends FormRequest
{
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
        return ['note'];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();

        foreach (['from', 'to', 'done_on'] as $day) {
            $this->merge([$day => is_string($this->input($day)) ? trim((string) BanglaInput::digits($this->input($day))) : $this->input($day)]);
        }
    }

    public function rules(): array
    {
        return [
            'form_key' => ['required', 'uuid'],
            'account_id' => ['required', ...FieldRules::oneOf(array_keys(CategoryVouchers::categoryOptions('expense')))],
            'amount' => ['required', ...FieldRules::money()],
            'from' => ['required', ...FieldRules::businessDate()],
            'to' => ['required', ...FieldRules::businessDate(), 'after_or_equal:from'],
            'done_on' => ['required', ...FieldRules::businessDate()],
            'payment_account_id' => ['required', ...FieldRules::oneOf(array_keys(MoneyAccounts::options()))],
            'note' => ['nullable', ...FieldRules::shortText(150)],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator) {
            if ($validator->errors()->isEmpty() && self::tooLong((string) $this->input('from'), (string) $this->input('to'))) {
                $validator->errors()->add('to', __('fat_costs.errors.long'));
            }
        }];
    }

    /** The first step comes as an address: what is not right there leaves the shares away. @return array{amount: string, amount_paisa: int, from: string, to: string, account_id: ?string}|null */
    public static function read(Request $request): ?array
    {
        $text = fn (string $key) => is_string($request->query($key)) ? trim(str_replace(',', '', (string) BanglaInput::digits($request->query($key)))) : '';
        $day = fn (string $d) => preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $d, $m) === 1 && checkdate((int) $m[2], (int) $m[3], (int) $m[1]) && $d >= '2000-01-01' && $d <= FatCostSettings::today();
        [$amount, $from, $to] = [$text('amount'), $text('from'), $text('to')];

        if (preg_match('/^\d{1,9}(\.\d{1,2})?$/', $amount) !== 1 || (float) $amount <= 0 || ! $day($from) || ! $day($to) || $from > $to || self::tooLong($from, $to)) {
            return null;
        }

        return ['amount' => $amount, 'amount_paisa' => Money::toPaisa($amount), 'from' => $from, 'to' => $to, 'account_id' => $text('account_id') ?: null];
    }

    /** @return array<string, mixed> as LabourShares::write() takes it */
    public function details(): array
    {
        $v = $this->validated();

        return ['form_key' => strtolower((string) $v['form_key']), 'amount_paisa' => Money::toPaisa((string) $v['amount']), 'note' => ($v['note'] ?? '') ?: null] + array_intersect_key($v, array_flip(['account_id', 'from', 'to', 'done_on', 'payment_account_id']));
    }

    public function attributes(): array
    {
        return (array) __('fat_costs.fields');
    }

    private static function tooLong(string $from, string $to): bool
    {
        return CarbonImmutable::parse($from)->diffInDays(CarbonImmutable::parse($to)) > (int) FatCostSettings::get('share_days_max');
    }
}
