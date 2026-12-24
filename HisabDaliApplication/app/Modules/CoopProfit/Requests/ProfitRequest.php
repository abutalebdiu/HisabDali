<?php

namespace App\Modules\CoopProfit\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Cashbook\Support\MoneyAccounts;
use App\Modules\CoopProfit\Support\Payouts;
use App\Modules\CoopProfit\Support\ProfitPlan;
use App\Modules\CoopProfit\Support\ProfitSettings;
use App\Modules\Ledger\Support\Money;
use App\Modules\Vouchers\Support\VoucherSettings;
use App\Support\FieldRules;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** M49.05 The forms of sharing the profit; the route says which one it is. Added by hand (batch 31). */
class ProfitRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return [...array_keys(ProfitPlan::ACCOUNTS), 'losses', 'shares_percent', 'sum', 'sums.*'];
    }

    protected function textFields(): array
    {
        return ['other_name', 'why', 'words', 'note', 'reason'];
    }

    public function rules(): array
    {
        [$min, $max] = VoucherSettings::range('reason');
        $any = ['nullable', ...FieldRules::moneyOrZero()];
        $day = ['required', ...FieldRules::businessDate()];
        $note = ['nullable', ...FieldRules::shortText(150)];
        $accounts = array_map(strval(...), array_keys(MoneyAccounts::options()));

        return match ($this->form()) {
            'keep.store' => array_merge(...array_map(fn (string $p) => [$p => $any, $p.'_how' => ['nullable', Rule::in(['percent', 'sum'])]], array_keys(ProfitPlan::ACCOUNTS))) + ['other_name' => ['nullable', ...FieldRules::shortText(80)], 'losses' => $any],
            'way.store' => ['way' => ['required', Rule::in(ProfitPlan::WAYS)], 'shares_by' => ['nullable', Rule::in(['months', 'end'])], 'shares_percent' => ['nullable', 'required_if:way,both', ...FieldRules::percent(), 'min:0.01', 'max:99.99']],
            'change' => ['party_id' => ['required', 'uuid'], 'do' => ['required', Rule::in(['sum', 'out', 'back'])], 'sum' => ['nullable', 'required_if:do,sum', ...FieldRules::moneyOrZero()], 'why' => ['nullable', 'required_unless:do,back', 'min:3', ...FieldRules::shortText(200)]],
            'book' => ['day' => $day, 'meeting_id' => ['nullable', 'uuid'], 'words' => ['nullable', ...FieldRules::shortText(300)], 'seal' => ['required', 'string', 'size:40']],
            'pay.store' => ['pick' => ['required', 'array', 'max:'.ProfitSettings::get('per_page')], 'pick.*' => ['uuid'], 'sums' => ['required', 'array', 'max:'.ProfitSettings::get('per_page')], 'sums.*' => $any, 'to' => ['required', Rule::in([Payouts::SAVINGS, ...$accounts])], 'day' => $day, 'note' => $note, 'form_key' => ['required', 'uuid']],
            'fund' => ['sum' => ['required', ...FieldRules::money()], 'to' => ['required', Rule::in($accounts)], 'day' => $day, 'note' => $note, 'form_key' => ['required', 'uuid']],
            default => ['reason' => ['required', 'string', 'min:'.$min, 'max:'.$max]],
        };
    }

    /** panel.coop_profit.keep.store is the form "keep.store". */
    public function form(): string
    {
        return str_replace('panel.coop_profit.', '', (string) $this->route()?->getName());
    }

    public function attributes(): array
    {
        return (array) __('coop_profit.fields') + (array) __('coop_profit.parts') + ['sums.*' => __('coop_profit.fields.sum'), 'pick' => __('coop_profit.fields.pick')];
    }

    /** What is kept back, as ProfitShares::keep() takes it. @return array<string, array{how: string, value: int}> */
    public function rule(): array
    {
        $out = [];

        foreach ([...array_keys(ProfitPlan::ACCOUNTS), 'losses'] as $part) {
            if (filled($this->validated($part))) {
                // Hundredths of a percent, or paisa.
                $out[$part] = ['how' => $part !== 'losses' && $this->validated($part.'_how') === 'percent' ? 'percent' : 'sum', 'value' => Money::toPaisa((string) $this->validated($part))];
            }
        }

        return $out;
    }

    /** Those ticked, with their sums. @return array<string, int> party id => paisa */
    public function sums(): array
    {
        $sums = (array) $this->validated('sums', []);

        return collect((array) $this->validated('pick', []))->map(fn ($id) => strtolower((string) $id))->filter(fn (string $id) => Str::isUuid($id) && filled($sums[$id] ?? null))
            ->mapWithKeys(fn (string $id) => [$id => Money::toPaisa((string) $sums[$id])])->all();
    }

    /** @return array{to: string, day: string, key: string, note: ?string} */
    public function paying(): array
    {
        return ['to' => (string) $this->validated('to'), 'day' => (string) $this->validated('day'), 'key' => strtolower((string) $this->validated('form_key')), 'note' => $this->validated('note')];
    }
}
