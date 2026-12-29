<?php

namespace App\Modules\BakerWages\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\BakerWages\Support\WageSettings;
use App\Modules\Cashbook\Support\MoneyAccounts;
use App\Modules\Ledger\Support\Money;
use App\Modules\Vouchers\Support\VoucherSettings;
use App\Support\FieldRules;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** M67.05 The forms of the wages of makers; the route says which one it is. Added by hand (batch 40). */
class BakerWageRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Who may do this is checked on the route (permission middleware).
        return true;
    }

    protected function numericFields(): array
    {
        return ['to', 'day', 'since', 'rows.*.add', 'rows.*.less', 'pay.*.amount', 'people.*.share'];
    }

    protected function mobileFields(): array
    {
        return ['mobile'];
    }

    protected function textFields(): array
    {
        return ['name', 'note', 'reason', 'rows.*.add_words', 'rows.*.less_words'];
    }

    public function rules(): array
    {
        [$min, $max] = VoucherSettings::range('reason');
        $sum = ['nullable', ...FieldRules::moneyOrZero(), 'max:'.WageSettings::get('max_sum')];
        $many = 'max:'.WageSettings::get('people_max');

        return match ($this->form()) {
            'add' => ['name' => ['required', ...FieldRules::personName()], 'mobile' => ['nullable', ...FieldRules::mobile()], 'same_person' => ['nullable', 'boolean']],
            'here' => ['on' => ['required', 'boolean']],
            'since' => ['since' => ['nullable', ...FieldRules::businessDate()]],
            'give' => ['party_id' => ['required', 'uuid'], 'batches' => ['required', 'array', 'max:'.WageSettings::get('batches_on_page')], 'batches.*' => ['uuid']],
            'divide' => ['people' => ['required', 'array', 'max:'.WageSettings::get('makers_max')], 'people.*.id' => ['nullable', 'uuid', 'distinct'], 'people.*.share' => ['nullable', 'integer', 'min:1', 'max:'.WageSettings::get('share_max')]],
            'reckon.store' => ['to' => ['required', ...FieldRules::businessDate()], 'form_key' => ['required', 'uuid'], 'rows' => ['required', 'array', $many], 'rows.*.on' => ['nullable', 'boolean'], 'rows.*.seen' => ['nullable', 'integer', 'min:0'],
                'rows.*.add' => $sum, 'rows.*.less' => $sum, 'rows.*.add_words' => ['nullable', ...FieldRules::shortText(80)], 'rows.*.less_words' => ['nullable', ...FieldRules::shortText(80)]],
            'pay.store' => ['pay' => ['required', 'array', $many], 'pay.*.on' => ['nullable', 'boolean'], 'pay.*.amount' => $sum, 'account_id' => ['required', 'uuid', Rule::in(array_map(strval(...), array_keys(MoneyAccounts::options())))],
                'day' => ['required', ...FieldRules::businessDate()], 'ahead' => ['nullable', 'boolean'], 'note' => ['nullable', ...FieldRules::shortText(120)], 'form_key' => ['required', 'uuid']],
            default => ['reason' => ['required', 'string', 'min:'.$min, 'max:'.$max]],
        };
    }

    /** panel.baker_wages.pay.store is the form "pay.store". */
    public function form(): string
    {
        return str_replace('panel.baker_wages.', '', (string) $this->route()?->getName());
    }

    public function attributes(): array
    {
        $f = (array) __('baker_wages.fields');

        return $f + ['pay.*.amount' => $f['amount'], 'rows.*.add' => $f['add'], 'rows.*.less' => $f['less'], 'rows.*.add_words' => $f['words'], 'rows.*.less_words' => $f['words'], 'people.*.id' => $f['party_id'], 'people.*.share' => $f['share']];
    }

    public function key(): string
    {
        return strtolower((string) $this->validated('form_key'));
    }

    /** Who made a batch, with a share each (1 when none was written). @return array<string, int> party id => share */
    public function makers(): array
    {
        return collect((array) $this->validated('people'))->filter(fn ($p) => filled($p['id'] ?? null))->mapWithKeys(fn (array $p) => [strtolower((string) $p['id']) => (int) ($p['share'] ?? 1) ?: 1])->all();
    }

    /** Ticked makers with a sum. @return array<string, int> party id => paisa */
    public function sums(): array
    {
        return collect((array) $this->validated('pay', []))->filter(fn ($p, $id) => Str::isUuid((string) $id) && ! empty($p['on']) && filled($p['amount'] ?? null))->mapWithKeys(fn (array $p, string $id) => [strtolower($id) => Money::toPaisa((string) $p['amount'])])->all();
    }

    /** Ticked makers of a reckoning. @return array<string, array{seen: int, add: int, add_words: ?string, less: int, less_words: ?string}> */
    public function wages(): array
    {
        $paisa = fn (mixed $v) => blank($v) ? 0 : Money::toPaisa((string) $v);

        return collect((array) $this->validated('rows', []))->filter(fn ($r, $id) => Str::isUuid((string) $id) && ! empty($r['on']))
            ->mapWithKeys(fn (array $r, string $id) => [strtolower($id) => ['seen' => (int) ($r['seen'] ?? 0), 'add' => $paisa($r['add'] ?? null), 'add_words' => $r['add_words'] ?? null, 'less' => $paisa($r['less'] ?? null), 'less_words' => $r['less_words'] ?? null]])->all();
    }
}
