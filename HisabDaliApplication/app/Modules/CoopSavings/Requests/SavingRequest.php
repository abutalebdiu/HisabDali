<?php

namespace App\Modules\CoopSavings\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Cashbook\Support\MoneyAccounts;
use App\Modules\CoopMembers\Support\CoopSettings;
use App\Modules\CoopSavings\Support\Fines;
use App\Modules\CoopSavings\Support\Savings;
use App\Modules\CoopSavings\Support\SheetList;
use App\Modules\Ledger\Support\Money;
use App\Modules\Vouchers\Support\VoucherSettings;
use App\Support\FieldRules;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** M49.02 The forms of savings; the route says which one it is. Added by hand (batch 30). */
class SavingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['rows.*.main', 'rows.*.second', 'rows.*.fine', 'counted', 'sum', 'opening', 'usual', 'fine_paisa', 'fine_after', 'fine_most_paisa', 'back_approve_paisa'];
    }

    protected function textFields(): array
    {
        return ['rows.*.why', 'note', 'name', 'why', 'reason', 'words'];
    }

    public function rules(): array
    {
        [$min, $max] = VoucherSettings::range('reason');
        $sum = [...FieldRules::money(), 'max:'.CoopSettings::get('money_max')];
        $any = ['nullable', ...FieldRules::moneyOrZero(), 'max:'.CoopSettings::get('money_max')];
        $day = ['required', ...FieldRules::businessDate()];
        $key = ['required', 'uuid'];
        $account = ['required', 'uuid', Rule::in(array_map(strval(...), array_keys(MoneyAccounts::options())))];
        $series = ['required', Rule::in(Savings::SERIES)];
        $freq = ['required', Rule::in(Savings::FREQS)];
        $rows = ['rows' => ['required', 'array', 'max:'.SheetList::PAGE], 'rows.*' => ['array'], 'rows.*.main' => $any, 'rows.*.second' => $any];

        return match ($this->form()) {
            'store' => $rows + ['rows.*.fine' => $any, 'rows.*.full' => ['nullable', 'boolean'], 'rows.*.ask' => ['nullable', 'integer', 'min:0'], 'rows.*.why' => ['nullable', ...FieldRules::shortText(120)],
                'account_id' => $account, 'day' => $day, 'counted' => $any, 'counted_yes' => ['nullable', 'boolean'], 'note' => ['nullable', ...FieldRules::shortText(150)], 'group' => ['nullable', 'string', 'max:60'], 'one' => ['nullable', 'uuid'], 'form_key' => $key],
            'old.store' => $rows + ['day' => $day, 'form_key' => $key],
            'rates.store' => ['pick' => ['required', 'array', 'max:900'], 'pick.*' => ['uuid'], 'sum' => ['required', ...$sum], 'freq' => $freq, 'from' => ['required', ...FieldRules::planDate()], 'usual' => ['nullable', 'boolean']],
            'member.rate' => ['series' => $series, 'sum' => ['required', ...$sum], 'freq' => $freq, 'from' => ['required', ...FieldRules::planDate()], 'opening' => $any, 'name' => ['nullable', ...FieldRules::shortText(60)]],
            'member.stop' => ['series' => $series, 'last_day' => ['required', ...FieldRules::planDate()]],
            'member.let_off' => ['series' => $series, 'day' => ['required', ...FieldRules::planDate()], 'why' => ['nullable', 'required_unless:back,1', ...FieldRules::shortText(120)], 'back' => ['nullable', 'boolean']],
            'holiday.store' => ['from' => ['required', ...FieldRules::planDate()], 'until' => ['required', ...FieldRules::planDate(), 'after_or_equal:from'], 'group' => ['nullable', 'uuid'], 'why' => ['nullable', 'required_unless:back,1', ...FieldRules::shortText(120)], 'back' => ['nullable', 'boolean']],
            'back.store' => ['series' => $series, 'sum' => ['required', ...$sum], 'day' => $day, 'account_id' => $account, 'note' => ['nullable', ...FieldRules::shortText(150)], 'yes' => ['nullable', 'boolean'], 'form_key' => $key],
            'backs.refuse' => ['words' => ['nullable', ...FieldRules::shortText(200)]],
            'dues.sms' => ['pick' => ['required', 'array', 'max:'.CoopSettings::get('sms_max')], 'pick.*' => ['uuid'], 'yes' => ['nullable', 'boolean']],
            'settings.update' => ['fine_kind' => ['nullable', Rule::in(Fines::KINDS)], 'fine_paisa' => ['nullable', 'required_with:fine_kind', ...$sum], 'fine_after' => ['nullable', ...FieldRules::count(0, 365)], 'fine_most_paisa' => ['nullable', ...$sum], 'fine_reason' => ['nullable', 'boolean'],
                'back_approve_paisa' => $any, 'remind_sms' => ['nullable', 'boolean']],
            default => ['reason' => ['required', 'string', 'min:'.$min, 'max:'.$max]],
        };
    }

    /** panel.coop_savings.rates.store is the form "rates.store". */
    public function form(): string
    {
        return str_replace('panel.coop_savings.', '', (string) $this->route()?->getName());
    }

    public function attributes(): array
    {
        $f = (array) __('coop_savings.fields');

        return $f + ['rows.*.main' => $f['sum'], 'rows.*.second' => $f['sum'], 'rows.*.fine' => $f['fine'], 'rows.*.why' => $f['why'], 'rows' => $f['rows']];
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

    /**
     * What was written for each member. An empty sum means nobody came: the
     * proposed fine beside it is then not taken; 0 in the sum takes the fine alone.
     *
     * @return array<string, array{main: ?int, second: ?int, fine: ?int, why: ?string}> party id => paisa
     */
    public function rows(): array
    {
        $out = [];

        foreach ((array) $this->validated('rows', []) as $id => $r) {
            $of = fn (string $f): ?int => blank($r[$f] ?? null) ? null : Money::toPaisa((string) $r[$f]);
            $main = $of('main') ?? (empty($r['full']) ? null : (int) ($r['ask'] ?? 0));
            $second = $of('second');

            if (Str::isUuid((string) $id) && ($main !== null || $second !== null)) {
                $out[strtolower((string) $id)] = ['main' => $main, 'second' => $second, 'fine' => $of('fine'), 'why' => $r['why'] ?? null];
            }
        }

        return $out;
    }
}
