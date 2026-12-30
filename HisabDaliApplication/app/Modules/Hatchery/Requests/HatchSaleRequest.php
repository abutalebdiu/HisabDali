<?php

namespace App\Modules\Hatchery\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Hatchery\Models\HatchSaleLine;
use App\Modules\Hatchery\Support\HatchSettings;
use App\Support\Access\CurrentBusiness;
use App\Support\FieldRules;
use Illuminate\Validation\Rule;

/** M85.05 Spawn and fry sold: several rows to one buyer. Empty rows are dropped before the rules; the number of a row stays. Added by hand (batch 47). */
class HatchSaleRequest extends FormRequest
{
    use ReadsHatch;

    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['lines.*.qty', 'lines.*.rate', 'lines.*.free', 'paid', 'carriage'];
    }

    protected function textFields(): array
    {
        return ['party_name', 'note'];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();
        $this->readDays(['day']);
        $this->merge(['lines' => array_filter((array) $this->input('lines', []), fn ($row) => is_array($row) && array_filter(['qty', 'rate'], fn (string $k) => filled($row[$k] ?? null)) !== [])]);
    }

    public function rules(): array
    {
        return [
            'form_key' => ['required', 'uuid'],
            'day' => ['required', ...FieldRules::businessDate()],
            'lines' => ['required', 'array', 'max:'.(int) HatchSettings::get('sale_rows_max')],
            'lines.*.lot_id' => ['required', 'uuid', Rule::exists('hatch_lots', 'id')->where('business_id', CurrentBusiness::id())],
            'lines.*.qty' => ['required', ...FieldRules::quantity(), 'max:'.(int) HatchSettings::get('gram_max')],
            'lines.*.unit' => ['required', ...FieldRules::oneOf(array_merge(...array_map(array_keys(...), array_values(HatchSaleLine::UNITS))))],
            'lines.*.rate' => ['required', ...FieldRules::money(), 'max:9999999.99'],
            'lines.*.free' => ['nullable', ...FieldRules::count(0, (int) HatchSettings::get('piece_max'))],
            'carriage' => ['nullable', ...FieldRules::moneyOrZero()],
            'note' => ['nullable', ...FieldRules::shortText(300)],
        ] + $this->moneyRules(['now', 'part', 'due']);
    }

    /** @return array<string, mixed> as HatchSales::write() takes it */
    public function details(): array
    {
        $v = $this->validated();

        return [
            'form_key' => $this->key($v), 'day' => $v['day'], 'carriage_paisa' => $this->paisa($v['carriage'] ?? null), 'note' => $v['note'] ?? null,
            'lines' => array_map(fn (array $r) => ['lot_id' => strtolower((string) $r['lot_id']), 'qty' => (string) $r['qty'], 'unit' => $r['unit'], 'rate_paisa' => $this->paisa($r['rate']), 'free' => (int) ($r['free'] ?? 0)], $v['lines']),
        ] + $this->paying($v);
    }

    public function messages(): array
    {
        return ['lines.required' => __('hatchery.errors.lines')];
    }
}
