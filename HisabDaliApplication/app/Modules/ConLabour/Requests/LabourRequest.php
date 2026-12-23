<?php

namespace App\Modules\ConLabour\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\ConLabour\Support\ConLabourSettings;
use App\Modules\ConLabour\Support\Rates;
use App\Modules\Labour\Support\LabourSettings;
use App\Modules\Labour\Support\WageBook;
use App\Modules\Ledger\Support\Money;
use App\Modules\Vouchers\Support\VoucherSettings;
use App\Support\FieldRules;
use Illuminate\Validation\Rule;

/** M45.03 The small forms of labour; the route says which one it is. Added by hand (batch 28). */
class LabourRequest extends FormRequest
{
    /** Numbers and days, sums among them. */
    private const NUMBERS = ['rate', 'overtime', 'overtime_rate', 'headcount', 'quantity', 'total', 'amount', 'day', 'pay.*.amount', 'pay.*.off'];

    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return self::NUMBERS;
    }

    protected function mobileFields(): array
    {
        return ['mobile'];
    }

    protected function textFields(): array
    {
        return ['name', 'note', 'work', 'what', 'unit', 'reason', 'over'];
    }

    public function rules(): array
    {
        [$min, $max] = VoucherSettings::range('reason');
        $rate = [...FieldRules::moneyOrZero(), 'max:'.LabourSettings::get('max_daily_rate')];
        $sum = [...FieldRules::moneyOrZero(), 'max:'.LabourSettings::get('max_contract_amount')];
        $day = ['required', ...FieldRules::businessDate()];
        $trade = FieldRules::oneOf([...ConLabourSettings::trades(), ...(array) LabourSettings::get('skills')]);
        $reason = ['required', 'string', 'min:'.$min, 'max:'.$max];
        $worker = ['name' => ['required', ...FieldRules::personName()], 'mobile' => ['nullable', ...FieldRules::mobile()], 'trade' => ['required', ...$trade], 'rate' => ['nullable', ...$rate], 'note' => ['nullable', ...FieldRules::shortText(200)]];

        return match ($this->form()) {
            'worker.store' => $worker + ['same' => ['nullable', 'boolean']],
            'worker.update' => $worker,
            'worker.rate' => ['kind' => ['required', Rule::in([Rates::OVERTIME, ...ConLabourSettings::trades()])], 'rate' => ['nullable', ...$rate]],
            'worker.away' => ['away' => ['required', 'boolean']],
            'row.update' => ['project_id' => ['required', 'uuid'], 'day' => $day, 'mark' => ['required', Rule::in(['full', 'half'])], 'headcount' => ['nullable', ...FieldRules::count(1, (int) ConLabourSettings::get('max_headcount'))], 'trade' => ['nullable', ...$trade],
                'rate' => ['required', ...$rate], 'overtime' => ['nullable', 'numeric', 'decimal:0,2', 'min:0', 'max:'.ConLabourSettings::get('max_overtime_hours')], 'overtime_rate' => ['nullable', ...$rate], 'work' => ['nullable', ...FieldRules::shortText(80)]],
            'job.store' => ['project_id' => ['required', 'uuid'], 'party_id' => ['required', 'uuid'], 'what' => ['required', ...FieldRules::shortText(120)], 'unit' => ['nullable', ...FieldRules::shortText(30)], 'quantity' => ['nullable', ...FieldRules::quantity()],
                'rate' => ['nullable', ...$sum], 'total' => ['nullable', ...$sum], 'day' => $day, 'note' => ['nullable', ...FieldRules::shortText(250)], 'form_key' => ['required', 'uuid']],
            'job.work' => ['day' => $day, 'quantity' => ['nullable', ...FieldRules::quantity()], 'amount' => ['nullable', ...$sum], 'yes' => ['nullable', 'boolean'], 'over' => ['nullable', ...FieldRules::shortText(250)], 'form_key' => ['required', 'uuid']],
            'job.state' => ['to' => ['required', Rule::in(['open', 'done', 'cancelled'])], 'reason' => ['nullable', ...FieldRules::shortText(250)]],
            'pay.store' => ['pay' => ['required', 'array', 'max:'.ConLabourSettings::get('pay_max')], 'pay.*.on' => ['nullable', 'boolean'], 'pay.*.amount' => ['nullable', ...FieldRules::moneyOrZero()], 'pay.*.off' => ['nullable', ...FieldRules::moneyOrZero()], 'project_id' => ['nullable', 'uuid'],
                'account_id' => ['required', 'uuid', Rule::in(array_map(strval(...), array_keys(WageBook::paymentAccounts())))], 'day' => $day, 'note' => ['nullable', ...FieldRules::shortText(120)], 'form_key' => ['required', 'uuid']],
            'worker.advance', 'worker.advance_back' => ['amount' => ['required', ...FieldRules::money(), 'max:'.LabourSettings::get('max_contract_amount')], 'account_id' => ['required', 'uuid', Rule::in(array_map(strval(...), array_keys(WageBook::paymentAccounts())))], 'day' => $day,
                'project_id' => ['nullable', 'uuid'], 'note' => ['nullable', ...FieldRules::shortText(120)], 'form_key' => ['required', 'uuid']],
            default => ['reason' => $reason],
        };
    }

    /** panel.con_labour.job.work is the form "job.work". */
    public function form(): string
    {
        return str_replace('panel.con_labour.', '', (string) $this->route()?->getName());
    }

    public function attributes(): array
    {
        return (array) __('con_labour.fields') + ['pay.*.amount' => __('con_labour.fields.amount'), 'pay.*.off' => __('con_labour.fields.off')];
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

    /** The form of an advance. @return array{amount: int, account_id: string, day: string, key: string, note: ?string} */
    public function money(): array
    {
        return ['amount' => (int) $this->paisa('amount'), 'account_id' => (string) $this->validated('account_id'), 'day' => (string) $this->validated('day'), 'key' => $this->key(), 'note' => $this->validated('note')];
    }

    /** Ticked people with something taken off their advance. @return array<string, int> party id => paisa */
    public function offs(): array
    {
        return $this->ticked('off');
    }

    /** Ticked people with a sum. @return array<string, int> party id => paisa */
    public function sums(): array
    {
        return $this->ticked('amount');
    }

    /** @return array<string, int> */
    private function ticked(string $field): array
    {
        return collect((array) $this->validated('pay', []))->filter(fn ($p, $id) => \Illuminate\Support\Str::isUuid((string) $id) && ! empty($p['on']) && filled($p[$field] ?? null))
            ->mapWithKeys(fn (array $p, string $id) => [strtolower($id) => Money::toPaisa((string) $p[$field])])->all();
    }
}
