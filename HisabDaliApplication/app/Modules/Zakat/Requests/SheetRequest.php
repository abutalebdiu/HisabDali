<?php

namespace App\Modules\Zakat\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Ledger\Support\Money;
use App\Modules\Zakat\Support\Weights;
use App\Modules\Zakat\Support\ZakatSettings;
use App\Support\FieldRules;
use Illuminate\Support\Carbon;

/**
 * M13.19 The one form of a sheet: day, choices, prices, weights, every line
 * and new ones; "do" is the button (save or finish). Lines nobody knows are
 * ignored by Support\Sheets, and a changed sum without a reason is refused
 * there. Added by hand (batch 26).
 */
class SheetRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['prices.*.taka', 'prices.*.carat', 'metals.*.*.*', 'lines.*.taka', 'new.*.taka'];
    }

    protected function textFields(): array
    {
        return ['lines.*.why', 'lines.*.name', 'new.*.name'];
    }

    public function rules(): array
    {
        $rules = [
            'do' => ['nullable', ...FieldRules::oneOf(['save', 'finish'])],
            'on_day' => ['required', ...FieldRules::businessDate(), 'after_or_equal:'.Carbon::parse(ZakatSettings::today())->subDays((int) ZakatSettings::get('back_days'))->toDateString()],
            'choices' => ['nullable', 'array'],
            'prices' => ['nullable', 'array'],
            'prices.*' => ['array'],
            'prices.*.taka' => ['nullable', 'numeric', 'decimal:0,2', 'min:0', 'max:99999999.99'],
            'prices.*.carat' => ['nullable', ...FieldRules::count(1, 24)],
            'metals' => ['nullable', 'array'],
            'metals.*' => ['array', 'max:'.ZakatSettings::get('gold_rows')],
            'metals.*.*' => ['array'],
            'metals.*.*.carat' => ['nullable', ...FieldRules::count(1, 24)],
            'lines' => ['nullable', 'array', 'max:500'],
            'lines.*' => ['array'],
            'lines.*.taka' => ['nullable', ...FieldRules::moneyOrZero()],
            'lines.*.why' => ['nullable', ...FieldRules::shortText(200)],
            'lines.*.name' => ['nullable', ...FieldRules::shortText(100)],
            'new' => ['nullable', 'array', 'max:10'],
            'new.*' => ['array'],
            'new.*.side' => ['required', ...FieldRules::oneOf(['asset', 'debt'])],
            'new.*.name' => ['nullable', 'required_with:new.*.taka', ...FieldRules::shortText(100)],
            'new.*.taka' => ['nullable', 'required_with:new.*.name', ...FieldRules::moneyOrZero()],
        ];

        foreach (ZakatSettings::CHOICES as $key => $allowed) {
            $rules['choices.'.$key] = ['nullable', ...FieldRules::oneOf($allowed)];
        }

        foreach (array_keys(Weights::UNITS) as $unit) {
            $rules['metals.*.*.'.$unit] = ['nullable', 'numeric', 'decimal:0,3', 'min:0', 'max:999999'];
        }

        return $rules;
    }

    public function finish(): bool
    {
        return $this->validated('do') === 'finish';
    }

    /** @return array<string, mixed> as Support\Sheets::save() takes it */
    public function content(): array
    {
        $data = $this->validated();
        $paisa = fn (mixed $taka): ?int => blank($taka) ? null : Money::toPaisa(number_format((float) $taka, 2, '.', ''));
        $carat = fn (array $row): ?int => blank($row['carat'] ?? null) ? null : (int) $row['carat'];
        $price = fn (string $metal): array => ['paisa' => $paisa($data['prices'][$metal]['taka'] ?? null), 'carat' => $carat($data['prices'][$metal] ?? [])];
        $rows = fn (string $metal): array => array_values(array_map(fn (array $r) => array_map(fn ($v) => blank($v) ? null : (string) $v, array_intersect_key($r, Weights::UNITS)) + ['carat' => $carat($r)], $data['metals'][$metal] ?? []));

        return [
            'on_day' => $data['on_day'],
            'choices' => array_filter($data['choices'] ?? []),
            'prices' => ['gold' => $price('gold'), 'silver' => $price('silver')],
            'metals' => ['gold' => $rows('gold'), 'silver' => $rows('silver')],
            'lines' => array_map(fn (array $l) => ['paisa' => $paisa($l['taka'] ?? null), 'used' => $l['used'], 'why' => $l['why'] ?? null, 'name' => $l['name'] ?? null], $this->ticked($data['lines'] ?? [])),
            'new' => array_values(array_map(fn (array $n) => ['side' => $n['side'], 'name' => $n['name'], 'paisa' => (int) $paisa($n['taka'])], array_filter($data['new'] ?? [], fn (array $n) => filled($n['name'] ?? null)))),
        ];
    }

    /** An unticked box sends nothing, so it is read here and not among the checked values. */
    private function ticked(array $lines): array
    {
        foreach ($lines as $id => $line) {
            $lines[$id]['used'] = filter_var(((array) $this->input('lines'))[$id]['used'] ?? false, FILTER_VALIDATE_BOOL);
        }

        return $lines;
    }

    public function attributes(): array
    {
        $fields = (array) __('zakat.fields');
        $out = ['on_day' => $fields['on_day'], 'prices.*.taka' => $fields['price'], 'prices.*.carat' => $fields['carat'], 'metals.*.*.carat' => $fields['carat'], 'lines.*.taka' => $fields['taka'],
            'lines.*.why' => $fields['why'], 'lines.*.name' => $fields['name'], 'new.*.name' => $fields['name'], 'new.*.taka' => $fields['taka']];

        foreach (array_keys(Weights::UNITS) as $unit) {
            $out['metals.*.*.'.$unit] = __('zakat.units.'.$unit);
        }

        return $out;
    }

    public function messages(): array
    {
        return ['new.*.name.required_with' => __('zakat.errors.new_name'), 'new.*.taka.required_with' => __('zakat.errors.new_taka')];
    }
}
