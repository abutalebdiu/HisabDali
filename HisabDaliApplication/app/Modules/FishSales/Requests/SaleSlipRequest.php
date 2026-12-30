<?php

namespace App\Modules\FishSales\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Cashbook\Support\MoneyAccounts;
use App\Modules\Ledger\Support\Money;
use App\Modules\LivestockBooks\Models\LivestockTrade;
use App\Support\BanglaInput;
use App\Support\FieldRules;

/** M85.04 The slip of an arotdar: kilos and rate of each row, his commission in percent or taka, what else he took off, what he paid. Added by hand (batch 47). */
class SaleSlipRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['rows.*.kg', 'rows.*.rate', 'total', 'commission', 'kept.*', 'paid'];
    }

    protected function textFields(): array
    {
        return ['slip_no', 'kept_note', 'note'];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();
        $this->merge([
            'sold_on' => is_string($this->input('sold_on')) ? trim((string) BanglaInput::digits($this->input('sold_on'))) : $this->input('sold_on'),
            'rows' => array_filter((array) $this->input('rows', []), 'is_array'),
            'kept' => is_array($this->input('kept')) ? $this->input('kept') : [],
        ]);
    }

    public function rules(): array
    {
        return [
            'form_key' => ['required', 'uuid'],
            'sold_on' => ['required', ...FieldRules::businessDate()],
            'slip_no' => ['nullable', ...FieldRules::shortText(40)],
            'rows' => ['required', 'array'],
            'rows.*.kg' => ['nullable', 'numeric', 'decimal:0,3', 'min:0', 'max:9999999'],
            'rows.*.rate' => ['nullable', ...FieldRules::money()],
            'rows.*.rate_by' => ['nullable', ...FieldRules::oneOf(['kg', 'maund', 'all'])],
            'total' => ['nullable', ...FieldRules::money()],
            'commission' => $this->input('commission_by') === 'pct' ? ['nullable', ...FieldRules::percent()] : ['nullable', ...FieldRules::moneyOrZero()],
            'commission_by' => ['required', ...FieldRules::oneOf(['pct', 'sum'])],
            'kept' => ['nullable', 'array:'.implode(',', LivestockTrade::KEPT)],
            'kept.*' => ['nullable', ...FieldRules::moneyOrZero()],
            'kept_note' => ['nullable', ...FieldRules::shortText(120)],
            'pay' => ['required', ...FieldRules::oneOf(['now', 'part', 'due'])],
            'paid' => $this->input('pay') === 'part' ? ['required', ...FieldRules::money()] : ['exclude'],
            'payment_account_id' => ['nullable', ...FieldRules::oneOf(array_keys(MoneyAccounts::options()))],
            'more_to_come' => ['nullable', 'boolean'],
            'more_ok' => ['nullable', 'boolean'],
            'note' => ['nullable', ...FieldRules::shortText(300)],
        ];
    }

    /** @return array<string, mixed> as Slips::write() takes it */
    public function details(): array
    {
        $v = $this->validated();
        $paisa = fn (mixed $taka) => blank($taka) ? null : Money::toPaisa((string) $taka);
        $pct = $v['commission_by'] === 'pct';

        return [
            'form_key' => strtolower((string) $v['form_key']), 'sold_on' => (string) $v['sold_on'], 'total_paisa' => $paisa($v['total'] ?? null),
            'rows' => array_map(function (array $r) use ($paisa) {
                $all = ($r['rate_by'] ?? 'kg') === 'all';

                return ['kg' => (string) (($r['kg'] ?? null) ?: '0'), 'rate_paisa' => $all ? null : $paisa($r['rate'] ?? null), 'rate_by' => $r['rate_by'] ?? 'kg', 'amount_paisa' => $all ? $paisa($r['rate'] ?? null) : null];
            }, $v['rows']),
            'commission_pct' => $pct ? ($v['commission'] ?? null) : null, 'commission_paisa' => $pct ? null : (int) $paisa($v['commission'] ?? null),
            'kept' => array_map(fn ($taka) => (int) $paisa($taka), (array) ($v['kept'] ?? [])), 'paid_paisa' => (int) $paisa($v['paid'] ?? null), 'last' => empty($v['more_to_come']),
        ] + array_intersect_key($v, array_flip(['slip_no', 'kept_note', 'pay', 'payment_account_id', 'more_ok', 'note']));
    }

    public function attributes(): array
    {
        $f = (array) __('fish_sales.fields');

        return $f + ['rows.*.kg' => $f['kg'], 'rows.*.rate' => $f['rate'], 'rows.*.rate_by' => $f['rate_by']] + collect((array) __('livestock_books.kept'))->mapWithKeys(fn (string $name, string $k) => ['kept.'.$k => $name])->all();
    }
}
