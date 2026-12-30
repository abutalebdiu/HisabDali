<?php

namespace App\Modules\WorkWages\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Cashbook\Support\MoneyAccounts;
use App\Modules\Ledger\Support\Money;
use App\Modules\Vouchers\Support\VoucherSettings;
use App\Modules\WorkWages\Models\WorkEntry;
use App\Modules\WorkWages\Support\Shared;
use App\Modules\WorkWages\Support\Trades;
use App\Modules\WorkWages\Support\WageSettings;
use App\Support\FieldRules;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** M70.03, M71.03, M72.03 The forms of the wages of a trade; the route says which one it is. Added by hand (batch 42). */
class WorkWageRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Who may do this is checked on the route (permission middleware).
        return true;
    }

    protected function numericFields(): array
    {
        return ['to', 'day', 'since', 'work_day', 'qty', 'sum', 'amount', 'rows.*.add', 'rows.*.less', 'pay.*.amount', 'people.*.share'];
    }

    protected function mobileFields(): array
    {
        return ['mobile'];
    }

    protected function textFields(): array
    {
        return ['name', 'note', 'reason', 'step', 'work_words', 'people.*.step', 'rows.*.add_words', 'rows.*.less_words'];
    }

    public function rules(): array
    {
        [$min, $max] = VoucherSettings::range('reason');
        $taka = [...FieldRules::moneyOrZero(), 'max:'.WageSettings::get('max_sum')];
        $sum = ['nullable', ...$taka];
        $many = 'max:'.WageSettings::get('people_max');

        return match ($this->form()) {
            'add' => ['name' => ['required', ...FieldRules::personName()], 'mobile' => ['nullable', ...FieldRules::mobile()], 'same_person' => ['nullable', 'boolean']],
            'here' => ['on' => ['required', 'boolean']],
            'since' => ['since' => ['nullable', ...FieldRules::businessDate()]],
            'work.store' => ['form_key' => ['required', 'uuid'], 'party_id' => ['required', 'string', 'uuid'], 'work_day' => ['required', ...FieldRules::businessDate()], 'kind' => ['required', Rule::in(Trades::hasPieces((string) ($this->route()?->defaults['trade'] ?? '')) ? [WorkEntry::PIECE, WorkEntry::JOB] : [WorkEntry::JOB])], 'item_id' => ['nullable', 'string', 'uuid'],
                'step' => ['nullable', ...FieldRules::shortText(40)], 'work_words' => ['nullable', ...FieldRules::shortText(120)], 'qty' => ['nullable', 'required_if:kind,'.WorkEntry::PIECE, 'numeric', 'decimal:0,3', 'gt:0', 'max:'.WageSettings::get('qty_max')], 'sum' => $sum, 'operation_id' => ['nullable', 'string', 'uuid']],
            'work.agree' => ['amount' => ['required', ...$taka, 'gt:0']],
            'attendance.order' => ['work_day' => ['required', ...FieldRules::businessDate()], 'orders' => ['required', 'array', 'max:500'], 'orders.*' => ['nullable', 'string', 'uuid']],
            'makers.save' => Shared::rules(),
            'reckon.store' => ['to' => ['required', ...FieldRules::businessDate()], 'form_key' => ['required', 'uuid'], 'rows' => ['required', 'array', $many], 'rows.*' => ['array'], 'rows.*.on' => ['nullable', 'boolean'], 'rows.*.seen' => ['nullable', 'integer', 'min:0'],
                'rows.*.add' => $sum, 'rows.*.less' => $sum, 'rows.*.add_words' => ['nullable', ...FieldRules::shortText(80)], 'rows.*.less_words' => ['nullable', ...FieldRules::shortText(80)]],
            'pay.store' => ['pay' => ['required', 'array', $many], 'pay.*' => ['array'], 'pay.*.on' => ['nullable', 'boolean'], 'pay.*.amount' => $sum, 'account_id' => ['required', 'uuid', Rule::in(array_map(strval(...), array_keys(MoneyAccounts::options())))],
                'day' => ['required', ...FieldRules::businessDate()], 'ahead' => ['nullable', 'boolean'], 'note' => ['nullable', ...FieldRules::shortText(120)], 'form_key' => ['required', 'uuid']],
            default => ['reason' => ['required', 'string', 'min:'.$min, 'max:'.$max]],
        };
    }

    /** panel.factory_wages.pay.store is the form "pay.store". */
    public function form(): string
    {
        return (string) preg_replace('/^panel\.[a-z]+_wages\./', '', (string) $this->route()?->getName());
    }

    public function messages(): array
    {
        return ['qty.required_if' => __('work_wages.errors.qty')];
    }

    public function attributes(): array
    {
        $f = (array) __('work_wages.fields');

        return $f + ['pay.*.amount' => $f['amount'], 'rows.*.add' => $f['add'], 'rows.*.less' => $f['less'], 'rows.*.add_words' => $f['words'], 'rows.*.less_words' => $f['words'], 'people.*.id' => $f['party_id'], 'people.*.share' => $f['share'], 'people.*.step' => $f['step'], 'orders.*' => $f['order']];
    }

    public function key(): string
    {
        return strtolower((string) $this->validated('form_key'));
    }

    /** Ticked people with a sum. @return array<string, int> party id => paisa */
    public function sums(): array
    {
        return collect((array) $this->validated('pay', []))->filter(fn ($p, $id) => Str::isUuid((string) $id) && ! empty($p['on']) && filled($p['amount'] ?? null))->mapWithKeys(fn (array $p, string $id) => [strtolower($id) => Money::toPaisa((string) $p['amount'])])->all();
    }

    /** Ticked people of a reckoning. @return array<string, array{seen: int, add: int, add_words: ?string, less: int, less_words: ?string}> */
    public function wages(): array
    {
        $paisa = fn (mixed $v) => blank($v) ? 0 : Money::toPaisa((string) $v);

        return collect((array) $this->validated('rows', []))->filter(fn ($r, $id) => Str::isUuid((string) $id) && ! empty($r['on']))
            ->mapWithKeys(fn (array $r, string $id) => [strtolower($id) => ['seen' => (int) ($r['seen'] ?? 0), 'add' => $paisa($r['add'] ?? null), 'add_words' => $r['add_words'] ?? null, 'less' => $paisa($r['less'] ?? null), 'less_words' => $r['less_words'] ?? null]])->all();
    }
}
