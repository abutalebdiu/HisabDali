<?php

namespace App\Modules\FlatCharges\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Cashbook\Support\MoneyAccounts;
use App\Modules\FlatCharges\Support\ChargeList;
use App\Modules\FlatCharges\Support\Charges;
use App\Modules\FlatCharges\Support\Rates;
use App\Modules\Flats\Support\FlatSettings;
use App\Modules\Ledger\Support\Money;
use App\Modules\Vouchers\Support\VoucherSettings;
use App\Support\FieldRules;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** M50.02 The forms of the service charge; the route says which one it is. Added by hand (batch 31). */
class ChargeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['rows.*.sum', 'rows.*.fine', 'own.*', 'sum', 'fine', 'charge', 'rate', 'reserve', 'opening', 'left', 'last_day', 'fine_sum', 'fine_most'];
    }

    protected function textFields(): array
    {
        return ['note', 'why', 'reason', 'title', 'bill_words'];
    }

    public function rules(): array
    {
        [$min, $max] = VoucherSettings::range('reason');
        $sum = [...FieldRules::money(), 'max:'.FlatSettings::get('money_max')];
        $any = ['nullable', ...FieldRules::moneyOrZero(), 'max:'.FlatSettings::get('money_max')];
        $day = ['required', ...FieldRules::businessDate()];
        $key = ['required', 'uuid'];
        $account = ['required', 'uuid', Rule::in(array_map(strval(...), array_keys(MoneyAccounts::options())))];
        $reason = ['required', 'string', 'min:'.$min, 'max:'.$max];
        $way = $this->input('way');
        $flats = ['pick' => ['required', 'array', 'max:'.FlatSettings::get('flats_max')], 'pick.*' => ['uuid'], 'way' => ['required', Rule::in(Rates::WAYS)], 'rate' => $way === Rates::SIZE ? ['required', ...$sum] : ['exclude'], 'own' => ['nullable', 'array'], 'own.*' => $way === Rates::OWN ? $any : ['exclude']];

        return match ($this->form()) {
            'take.store' => ['sum' => $any, 'fine' => $any, 'why' => ['nullable', ...FieldRules::shortText(200)], 'party_id' => ['nullable', 'uuid'], 'only' => ['nullable', Rule::in(array_keys(Charges::TYPES))], 'account_id' => $account, 'day' => $day, 'note' => ['nullable', ...FieldRules::shortText(150)], 'form_key' => $key],
            'sheet.store' => ['rows' => ['required', 'array', 'max:'.ChargeList::PAGE], 'rows.*' => ['array'], 'rows.*.sum' => $any, 'rows.*.fine' => $any, 'rows.*.full' => ['nullable', 'boolean'], 'rows.*.ask' => ['nullable', 'integer', 'min:0'], 'account_id' => $account, 'day' => $day, 'note' => ['nullable', ...FieldRules::shortText(150)], 'form_key' => $key],
            'rates.store' => $flats + ['charge' => $way === Rates::EQUAL ? ['required', ...FieldRules::moneyOrZero(), 'max:'.FlatSettings::get('money_max')] : ['exclude'], 'reserve' => $any, 'month' => ['required', 'regex:/^20\d\d-(0[1-9]|1[0-2])$/']],
            'levies.store' => $flats + ['charge' => $way === Rates::EQUAL ? ['required', ...$sum] : ['exclude'], 'title' => ['required', ...FieldRules::shortText(100)], 'day' => ['required', ...FieldRules::planDate()], 'fund_id' => ['nullable', 'uuid'], 'form_key' => $key],
            'opening' => ['opening' => ['required', ...FieldRules::moneyOrZero(), 'max:'.FlatSettings::get('money_max')]],
            'let_off' => ['plan' => ['required', 'uuid'], 'day' => ['required', ...FieldRules::planDate()], 'left' => ['required', ...FieldRules::moneyOrZero(), 'max:'.FlatSettings::get('money_max')], 'why' => ['required', 'min:3', ...FieldRules::shortText(200)]],
            'let_off.back' => ['plan' => ['required', 'uuid'], 'day' => ['required', ...FieldRules::planDate()]],
            'settings.update' => ['last_day' => ['nullable', ...FieldRules::count(1, 28)], 'bill_words' => ['nullable', ...FieldRules::shortText(200)], 'fine_sum' => ['nullable', ...$sum], 'fine_most' => ['nullable', ...$sum]],
            'levy.cancel' => ['reason' => ['required', 'string', 'min:3', 'max:200'], 'flat' => ['nullable', 'uuid']],
            default => ['reason' => $reason],
        };
    }

    /** panel.flat_charges.rates.store is the form "rates.store". */
    public function form(): string
    {
        return str_replace('panel.flat_charges.', '', (string) $this->route()?->getName());
    }

    public function attributes(): array
    {
        $f = (array) __('flat_charges.fields');

        return $f + ['rows.*.sum' => $f['sum'], 'rows.*.fine' => $f['fine'], 'own.*' => $f['sum']];
    }

    /** A sum of the form in paisa; null when it is empty. */
    public function paisa(string $field): ?int
    {
        return blank($this->validated($field) ?? null) ? null : Money::toPaisa((string) $this->validated($field));
    }

    public function key(): string
    {
        return strtolower((string) $this->validated('form_key'));
    }

    /**
     * What was written for each flat of the sheet. An empty sum means not
     * paid: the proposed fine beside it is then not taken; 0 takes the fine alone.
     *
     * @return array<string, array{sum: int, fine: ?int}> flat id => paisa
     */
    public function rows(): array
    {
        $out = [];

        foreach ((array) $this->validated('rows', []) as $id => $r) {
            $sum = blank($r['sum'] ?? null) ? (empty($r['full']) ? null : (int) ($r['ask'] ?? 0)) : Money::toPaisa((string) $r['sum']);

            if (Str::isUuid((string) $id) && $sum !== null) {
                $out[strtolower((string) $id)] = ['sum' => $sum, 'fine' => blank($r['fine'] ?? null) ? null : Money::toPaisa((string) $r['fine'])];
            }
        }

        return $out;
    }

    /** Ids of the ticked flats. @return list<string> */
    public function picked(): array
    {
        return array_values(array_map(strtolower(...), $this->validated('pick')));
    }

    /** Own sums of flats, in paisa; an empty box is not in it. @return array<string, int> */
    public function own(): array
    {
        return array_map(fn ($v) => Money::toPaisa((string) $v), array_filter((array) $this->validated('own', []), fn ($v) => ! blank($v)));
    }
}
