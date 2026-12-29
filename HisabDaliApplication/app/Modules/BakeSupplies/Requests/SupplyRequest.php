<?php

namespace App\Modules\BakeSupplies\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\BakeSupplies\Support\SupplySettings;
use App\Support\BanglaInput;
use App\Support\Display;
use App\Support\FieldRules;

/** M67.04 One stop of the round: what was given and what came back; goods that are not usual there are picked (more). Empty and zero fields are left out. Written by hand (batch 40). */
class SupplyRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['goods.*.give', 'goods.*.back', 'more.*.give', 'more.*.back'];
    }

    protected function textFields(): array
    {
        return ['note', 'override_reason'];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();
        $typed = fn (mixed $n) => is_array($n) || (is_numeric($n) ? (float) $n !== 0.0 : filled($n));
        $list = fn (string $k) => is_array($this->input($k)) ? array_filter($this->input($k), fn ($l) => is_array($l) && ($typed($l['give'] ?? null) || $typed($l['back'] ?? null) || ($k === 'more' && filled($l['item'] ?? null)))) : [];
        $clean = fn (array $rows) => array_map(fn (array $l) => array_filter($l, fn (mixed $v, string $k) => ! in_array($k, ['give', 'back'], true) || $typed($v), ARRAY_FILTER_USE_BOTH), $rows);
        $this->merge(['day' => is_string($this->input('day')) ? trim((string) BanglaInput::digits($this->input('day'))) : $this->input('day'), 'goods' => $clean($list('goods')), 'more' => $clean($list('more'))]);
    }

    public function rules(): array
    {
        $qty = ['nullable', ...FieldRules::quantity(), 'max:'.SupplySettings::get('qty_max')];

        return [
            'form_key' => ['required', 'uuid'],
            'outlet' => ['required', 'uuid'],
            'day' => ['required', ...FieldRules::businessDate(), 'after_or_equal:'.SupplySettings::firstDay()],
            'goods' => ['nullable', 'array', 'max:300'],
            'goods.*.give' => $qty,
            'goods.*.back' => $qty,
            'goods.*.waste' => ['nullable', 'boolean'],
            'more' => ['nullable', 'array', 'max:20'],
            'more.*.item' => ['required', 'uuid', 'distinct'],
            'more.*.give' => $qty,
            'more.*.back' => $qty,
            'note' => ['nullable', ...FieldRules::shortText(200)],
            'override_reason' => ['nullable', ...FieldRules::shortText(200)],
        ];
    }

    /** @return array<string, mixed> what Supplies::save() takes */
    public function serviceData(): array
    {
        $v = $this->validated();
        $goods = (array) ($v['goods'] ?? []);

        foreach ((array) ($v['more'] ?? []) as $l) {
            // Picked although it stands in the list above: what is written there counts.
            $goods[(string) $l['item']] ??= ['give' => $l['give'] ?? null, 'back' => $l['back'] ?? null];
        }

        return ['goods' => $goods] + $v;
    }

    public function messages(): array
    {
        return ['day.after_or_equal' => __('bake_supplies.errors.day_old', ['n' => Display::number(SupplySettings::get('back_days'))]), 'more.*.item.required' => __('bake_supplies.errors.goods')];
    }

    public function attributes(): array
    {
        $f = array_map(strval(...), (array) __('bake_supplies.fields'));

        return $f + ['goods.*.give' => $f['give'], 'goods.*.back' => $f['back'], 'more.*.give' => $f['give'], 'more.*.back' => $f['back'], 'more.*.item' => $f['good']];
    }
}
