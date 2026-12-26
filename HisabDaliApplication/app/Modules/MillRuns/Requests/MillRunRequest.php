<?php

namespace App\Modules\MillRuns\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Ledger\Support\Money;
use App\Modules\MillRuns\Models\MillRun;
use App\Modules\MillRuns\Support\MillSettings;
use App\Support\Access\CurrentBusiness;
use App\Support\FieldRules;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/** M61.01 Paddy dried or milled: what went in, what came out, and for bran, broken rice and husk the price of a kilo. Added by hand (batch 37). */
class MillRunRequest extends FormRequest
{
    use WeighsMill;

    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['in_maunds', 'in_kilos', 'out_maunds', 'out_kilos', 'beside.*.qty', 'beside.*.price', 'days', 'moisture_from', 'moisture_to'];
    }

    protected function textFields(): array
    {
        return ['note'];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();
        $this->readDay();
    }

    public function rules(): array
    {
        $b = CurrentBusiness::id();
        $kind = $this->input('kind') === MillRun::DRY ? MillRun::DRY : MillRun::MILL;
        $good = Rule::exists('mill_goods', 'item_id')->where('business_id', $b);
        $moisture = ['nullable', 'numeric', 'decimal:0,1', 'min:0.1', 'max:'.(int) MillSettings::get('moisture_max')];
        $kg = ['numeric', 'decimal:0,3', 'min:0', 'max:'.(int) MillSettings::get('kg_max')];

        return [
            'form_key' => ['required', 'uuid'],
            'run_id' => ['nullable', 'uuid'],
            'kind' => ['required', ...FieldRules::oneOf(MillRun::KINDS)],
            'day' => ['required', ...FieldRules::businessDate()],
            'item_id' => ['required', 'uuid', $good],
            'store_id' => ['nullable', 'uuid', Rule::exists('stock_locations', 'id')->where('business_id', $b)],
            'out_item_id' => ['required', 'uuid', $good],
            'beside' => ['nullable', 'array', 'max:'.(int) MillSettings::get('beside_max')],
            'beside.*' => ['array'],
            'beside.*.item_id' => ['required', 'uuid', $good],
            'beside.*.qty' => ['nullable', ...$kg],
            'beside.*.price' => ['nullable', ...FieldRules::moneyOrZero(), 'max:9999999.99'],
            'days' => $kind === MillRun::DRY ? ['nullable', ...FieldRules::count(0, (int) MillSettings::get('days_max'))] : ['exclude'],
            'moisture_from' => $kind === MillRun::DRY ? [...$moisture, 'required_with:moisture_to'] : ['exclude'],
            'moisture_to' => $kind === MillRun::DRY ? [...$moisture, 'required_with:moisture_from'] : ['exclude'],
            'way' => ['nullable', ...FieldRules::oneOf(MillRun::WAYS[$kind])],
            'note' => ['nullable', ...FieldRules::shortText(200)],
        ] + $this->weightRules('in_') + $this->weightRules('out_');
    }

    public function after(): array
    {
        return [function (Validator $v) {
            foreach (['in_', 'out_'] as $at) {
                ! $v->errors()->hasAny([$at.'maunds', $at.'kilos']) && $this->noWeight($at) && $v->errors()->add($at.'kilos', __('mill_runs.errors.weight'));
            }

            if (! $v->errors()->hasAny(['moisture_from', 'moisture_to']) && $this->filled('moisture_from') && (float) $this->input('moisture_to') > (float) $this->input('moisture_from')) {
                $v->errors()->add('moisture_to', __('mill_runs.errors.moisture'));
            }
        }];
    }

    /** As Runs::write() takes it; one maund is $maund thousandths of a kilo. @return array<string, mixed> */
    public function details(int $maund): array
    {
        $v = $this->validated();

        return [
            'form_key' => strtolower((string) $v['form_key']), 'run_id' => ($v['run_id'] ?? '') ?: null, 'kind' => $v['kind'], 'day' => $v['day'], 'item_id' => $v['item_id'], 'store_id' => ($v['store_id'] ?? '') ?: null, 'qty' => $this->weight('in_', $maund), 'out_item_id' => $v['out_item_id'], 'out_qty' => $this->weight('out_', $maund),
            'beside' => array_map(fn (array $r) => ['item_id' => $r['item_id'], 'qty' => self::milli($r['qty'] ?? null), 'price_paisa' => blank($r['price'] ?? null) ? 0 : Money::toPaisa((string) $r['price'])], (array) ($v['beside'] ?? [])),
            'days' => ($v['days'] ?? null) === null ? null : (int) $v['days'], 'moisture_from' => $v['moisture_from'] ?? null, 'moisture_to' => $v['moisture_to'] ?? null, 'way' => ($v['way'] ?? '') ?: null, 'note' => $v['note'] ?? null,
        ];
    }

    public function attributes(): array
    {
        return array_filter((array) __('mill_runs.fields'), is_string(...)) + ['out_item_id' => __('mill_runs.fields.out_item_id.'.($this->input('kind') === MillRun::DRY ? 'dry' : 'mill')), 'beside.*.qty' => __('mill_runs.fields.beside_qty'), 'beside.*.price' => __('mill_runs.fields.beside_price'), 'beside.*.item_id' => __('mill_runs.fields.item_id')];
    }
}
