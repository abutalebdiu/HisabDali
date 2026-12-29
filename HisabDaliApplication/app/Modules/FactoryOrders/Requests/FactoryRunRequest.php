<?php

namespace App\Modules\FactoryOrders\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\FactoryBoms\Requests\FactoryBomRequest;
use App\Modules\FactoryGoods\Support\FactorySettings;
use App\Modules\FactoryOrders\Models\FactoryRun;
use App\Modules\Ledger\Support\Money;
use App\Modules\Stock\Support\Num;
use App\Support\BanglaInput;
use App\Support\FieldRules;

/**
 * M70.02 "কত তৈরি হলো": good and spoilt pieces, what was really used (rows,
 * only when the form showed them) and what is left over. Added by hand (batch
 * 41).
 */
class FactoryRunRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['good', 'spoilt', 'lines.*.qty', 'leftover.qty', 'leftover.taka', 'people.*.share'];
    }

    protected function textFields(): array
    {
        return ['note', 'people.*.step'];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();
        $filled = fn (mixed $v) => is_array($v) || (is_numeric($v) ? (float) $v !== 0.0 : filled($v));
        $left = is_array($this->input('leftover')) ? $this->input('leftover') : [];
        $this->merge([
            // The number of the row stays, so that a message stands at its own row.
            'lines' => array_filter((array) $this->input('lines', []), fn ($l) => is_array($l) && filled($l['item_id'] ?? null) && $filled($l['qty'] ?? null)),
            'leftover' => array_filter($left, fn ($v) => filled($v)) === [] ? null : $left,
            'good' => blank($this->input('good')) ? '0' : $this->input('good'),
            'day' => is_string($this->input('day')) ? trim((string) BanglaInput::digits($this->input('day'))) : $this->input('day'),
        ]);
    }

    public function rules(): array
    {
        $most = 'max:'.FactorySettings::get('qty_max');

        return [
            'form_key' => ['required', 'uuid'],
            'day' => ['required', ...FieldRules::businessDate()],
            // Nothing good came out: zero is an answer too. That there is something at all is asked by FactoryRuns.
            'good' => ['required', 'numeric', 'decimal:0,3', 'min:0', $most],
            'spoilt' => ['nullable', 'numeric', 'decimal:0,3', 'min:0', $most],
            'spoilt_reason' => ['nullable', ...FieldRules::oneOf(FactoryRun::REASONS)],
            'store_out_id' => ['nullable', 'string', 'uuid'],
            'store_in_id' => ['nullable', 'string', 'uuid'],
            'leftover' => ['nullable', 'array'],
            'leftover.item_id' => ['nullable', 'required_with:leftover', 'string', 'uuid'],
            'leftover.qty' => ['nullable', 'required_with:leftover', ...FieldRules::quantity(), 'gt:0', $most],
            'leftover.taka' => ['nullable', 'required_with:leftover', ...FieldRules::moneyOrZero(), 'gt:0'],
            'note' => ['nullable', ...FieldRules::shortText(200)],
            'lined' => ['nullable', 'in:1'],
            'look' => ['nullable', 'in:1'],
            // M70.03 (batch 42): who made it.
            ...\App\Modules\WorkWages\Support\Shared::rules(),
        ] + FactoryBomRequest::lineRules('lines', (int) FactorySettings::get('bom_max') + (int) FactorySettings::get('free_rows'));
    }

    /** As FactoryRuns::write takes it. @return array<string, mixed> */
    public function written(): array
    {
        $d = $this->validated();
        $left = $d['leftover'] ?? null;

        return [
            'good' => Num::parse((string) $d['good'], Num::QTY), 'spoilt' => Num::parse((string) ($d['spoilt'] ?? '0'), Num::QTY), 'lines' => isset($d['lined']) ? (array) ($d['lines'] ?? []) : null,
            'leftover' => $left === null ? null : ['item_id' => $left['item_id'], 'qty' => Num::parse((string) $left['qty'], Num::QTY), 'paisa' => Money::toPaisa((string) $left['taka'])],
        ] + $d;
    }

    /** What the same page needs to know to show the materials. @return array<string, mixed> */
    public function forLook(): array
    {
        $d = $this->validated();
        $d['people'] = array_values(array_filter((array) ($d['people'] ?? []), fn ($p) => filled($p['id'] ?? null))) ?: null;

        return array_filter(['look' => 1] + array_intersect_key($d, array_flip(['people', 'day', 'good', 'spoilt', 'spoilt_reason', 'store_out_id', 'store_in_id', 'leftover', 'note'])), fn ($v) => $v !== null && $v !== '');
    }

    public function attributes(): array
    {
        $f = array_map(strval(...), (array) __('factory_orders.fields'));
        $l = array_map(strval(...), (array) __('factory_boms.fields'));

        return $f + ['lines.*.item_id' => $l['line_item'], 'lines.*.qty' => $l['line_qty'], 'lines.*.unit_id' => $l['line_unit'], 'leftover.item_id' => $f['left_item'], 'leftover.qty' => $f['left_qty'], 'leftover.taka' => $f['left_taka'], 'people.*.id' => __('work_wages.fields.party_id'), 'people.*.step' => __('work_wages.fields.step'), 'people.*.share' => __('work_wages.fields.share')];
    }
}
