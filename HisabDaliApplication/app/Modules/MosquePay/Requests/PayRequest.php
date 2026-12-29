<?php

namespace App\Modules\MosquePay\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Cashbook\Support\MoneyAccounts;
use App\Modules\Ledger\Support\Money;
use App\Modules\MosquePay\Support\PayHouses;
use App\Modules\MosquePay\Support\PaySettings;
use App\Modules\Vouchers\Support\VoucherSettings;
use App\Support\FieldRules;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** M48.03 The forms of the pay; the route says which one it is. Added by hand (batch 30). */
class PayRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['monthly', 'pay_day', 'from', 'rate_from', 'until', 'back', 'day', 'month', 'pay.*.amount', 'rows.*.add', 'rows.*.less'];
    }

    protected function mobileFields(): array
    {
        return ['mobile'];
    }

    protected function textFields(): array
    {
        return ['name', 'post_words', 'note', 'reason', 'reference', 'rows.*.add_words', 'rows.*.less_words'];
    }

    public function rules(): array
    {
        [$min, $max] = VoucherSettings::range('reason');
        $sum = ['nullable', ...FieldRules::moneyOrZero(), 'max:'.PaySettings::get('max_month')];
        $day = ['required', ...FieldRules::businessDate()];
        $key = ['required', 'uuid'];
        $person = ['name' => ['required', ...FieldRules::personName()], 'mobile' => ['nullable', ...FieldRules::mobile()], 'post' => ['required', Rule::in(array_keys(PayHouses::posts()))], 'post_words' => ['nullable', ...FieldRules::shortText(60)],
            'from' => ['required', 'date_format:Y-m-d', 'after_or_equal:1950-01-01', 'before_or_equal:'.now('Asia/Dhaka')->addYear()->toDateString()], 'pay_day' => ['nullable', ...FieldRules::count(1, 31)], 'note' => ['nullable', ...FieldRules::shortText(200)]]
            // Batch 45 (M76.04): at which of several chambers; no such field anywhere else.
            + (PayHouses::places() === [] ? [] : ['place' => ['nullable', 'uuid', Rule::in(array_keys(PayHouses::places()))]]);

        return match ($this->form()) {
            'person.store' => $person + ['same' => ['nullable', 'boolean'], 'monthly' => $sum, 'rate_from' => ['nullable', ...FieldRules::planDate()]],
            'person.update' => $person,
            'person.rate' => ['monthly' => ['required', ...FieldRules::money(), 'max:'.PaySettings::get('max_month')], 'rate_from' => ['required', ...FieldRules::planDate()]],
            'person.leave' => ['until' => ['required', ...FieldRules::planDate()]],
            'person.back' => ['back' => ['required', ...FieldRules::planDate()]],
            'sheet.store' => ['month' => ['required', 'date_format:Y-m'], 'day' => $day, 'form_key' => $key, 'rows' => ['required', 'array', 'max:'.PaySettings::get('pay_max')], 'rows.*.on' => ['nullable', 'boolean'], 'rows.*.seen' => ['nullable', 'integer', 'min:0'],
                'rows.*.add' => $sum, 'rows.*.add_words' => ['nullable', ...FieldRules::shortText(80)], 'rows.*.less' => $sum, 'rows.*.less_words' => ['nullable', ...FieldRules::shortText(80)]],
            'pay.store' => ['pay' => ['required', 'array', 'max:'.PaySettings::get('pay_max')], 'pay.*.on' => ['nullable', 'boolean'], 'pay.*.amount' => ['nullable', ...FieldRules::moneyOrZero()],
                'account_id' => ['required', 'uuid', Rule::in(array_map(strval(...), array_keys(MoneyAccounts::options())))], 'fund_id' => ['nullable', 'uuid'], 'zakat_yes' => ['nullable', 'boolean'], 'day' => $day,
                'reference' => ['nullable', ...FieldRules::shortText(60)], 'note' => ['nullable', ...FieldRules::shortText(120)], 'form_key' => $key],
            default => ['reason' => ['required', 'string', 'min:'.$min, 'max:'.$max]],
        };
    }

    /** panel.mosque_pay.pay.store is the form "pay.store". */
    public function form(): string
    {
        return str_replace(array_map(fn (string $h) => 'panel.'.PayHouses::get($h)['route'].'.', PayHouses::keys()), '', (string) $this->route()?->getName());
    }

    public function attributes(): array
    {
        return collect((array) __('mosque_pay.fields'))->map(fn ($words, string $key) => PayHouses::say('fields.'.$key))->all() + ['pay.*.amount' => __('mosque_pay.fields.amount'), 'rows.*.add' => __('mosque_pay.fields.add'), 'rows.*.less' => __('mosque_pay.fields.less'), 'rows.*.add_words' => __('mosque_pay.fields.add_words'), 'rows.*.less_words' => __('mosque_pay.fields.less_words')];
    }

    /** A sum of the form in paisa; null when it is empty. */
    public function paisa(string $field): ?int
    {
        return blank($this->validated($field)) ? null : Money::toPaisa((string) $this->validated($field));
    }

    public function key(): string
    {
        return strtolower((string) $this->validated('form_key'));
    }

    /** Ticked people with a sum. @return array<string, int> staff id => paisa */
    public function sums(): array
    {
        return collect((array) $this->validated('pay', []))->filter(fn ($p, $id) => Str::isUuid((string) $id) && ! empty($p['on']) && filled($p['amount'] ?? null))
            ->mapWithKeys(fn (array $p, string $id) => [strtolower($id) => Money::toPaisa((string) $p['amount'])])->all();
    }

    /** Ticked rows of the sheet of a month. @return array<string, array{seen: int, add: int, add_words: ?string, less: int, less_words: ?string}> */
    public function wages(): array
    {
        $paisa = fn (mixed $v) => blank($v) ? 0 : Money::toPaisa((string) $v);

        return collect((array) $this->validated('rows', []))->filter(fn ($r, $id) => Str::isUuid((string) $id) && ! empty($r['on']))
            ->mapWithKeys(fn (array $r, string $id) => [strtolower($id) => ['seen' => (int) ($r['seen'] ?? 0), 'add' => $paisa($r['add'] ?? null), 'add_words' => $r['add_words'] ?? null, 'less' => $paisa($r['less'] ?? null), 'less_words' => $r['less_words'] ?? null]])->all();
    }
}
