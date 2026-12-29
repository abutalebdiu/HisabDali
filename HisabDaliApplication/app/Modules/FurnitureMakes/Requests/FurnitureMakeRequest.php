<?php

namespace App\Modules\FurnitureMakes\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\FurnitureGoods\Requests\WoodMeasureRequest;
use App\Modules\FurnitureGoods\Support\FurnitureSettings;
use App\Modules\FurnitureMakes\Models\FurnitureMake;
use App\Support\BanglaInput;
use App\Support\FieldRules;
use Illuminate\Validation\Validator;

/** M71.02, M71.04 A sawing, furniture for the showroom or goods used on an order: rows of goods with a quantity, or with measures for wood. Added by hand (batch 42). */
class FurnitureMakeRequest extends FormRequest
{
    private const ROWS = ['out', 'in', 'left'];

    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['qty', 'out.*.qty', 'in.*.qty', 'left.*.qty', 'left.*.taka'];
    }

    protected function textFields(): array
    {
        return ['note'];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();
        is_string($this->input('day')) && $this->merge(['day' => trim((string) BanglaInput::digits($this->input('day')))]);

        foreach (self::ROWS as $k) {
            // The number of the row stays, so that a message stands at its own row; empty rows go.
            is_array($rows = $this->input($k)) && $this->merge([$k => array_filter($rows, fn ($r) => ! is_array($r) || self::written($r))]);
        }
    }

    public function rules(): array
    {
        $qty = ['nullable', ...FieldRules::quantity(), 'max:'.FurnitureSettings::get('qty_max')];
        $rules = [
            'form_key' => ['required', 'uuid'],
            'kind' => ['required', ...FieldRules::oneOf(FurnitureMake::KINDS)],
            'day' => ['required', ...FieldRules::businessDate()],
            'store_id' => ['nullable', 'string', 'uuid'],
            'operation_id' => ['nullable', 'required_if:kind,use', 'string', 'uuid'],
            'item_id' => ['nullable', 'required_if:kind,show', 'string', 'uuid'],
            'qty' => ['nullable', 'required_if:kind,show', ...$qty],
            'more_ok' => ['nullable', 'in:1'],
            'note' => ['nullable', WoodMeasureRequest::NUMBER, ...FieldRules::shortText(200)],
        ];

        foreach (self::ROWS as $k) {
            $rules += [$k => ['nullable', 'array', 'max:'.FurnitureSettings::get('make_max')], $k.'.*' => ['array'], $k.'.*.item_id' => ['nullable', 'string', 'uuid'], $k.'.*.qty' => $qty, $k.'.*.m' => ['nullable', 'array'], $k.'.*.m.*' => ['nullable', 'string', 'max:30']];
        }

        return $rules + ['left.*.taka' => ['nullable', ...FieldRules::moneyOrZero()]];
    }

    public function after(): array
    {
        return [function (Validator $v) {
            foreach (self::ROWS as $k) {
                foreach ((array) $this->input($k) as $i => $r) {
                    is_array($r) && blank($r['item_id'] ?? null) && $v->errors()->add($k.'.'.$i.'.item_id', __('furniture_makes.errors.row_item'));
                }
            }
        }];
    }

    public function messages(): array
    {
        return ['note.not_regex' => __('furniture_goods.errors.number_in_words'), 'operation_id.required_if' => __('furniture_makes.errors.no_order'), 'item_id.required_if' => __('furniture_makes.errors.not_made')];
    }

    public function attributes(): array
    {
        $f = array_map(strval(...), (array) __('furniture_makes.fields'));
        $out = $f;

        foreach (self::ROWS as $k) {
            $out += [$k.'.*.item_id' => $f['row_item'], $k.'.*.qty' => $f['row_qty'], $k.'.*.taka' => $f['row_taka'], $k.'.*.m.*' => $f['row_m']];
        }

        return $out;
    }

    /** @param array<string, mixed> $r */
    private static function written(array $r): bool
    {
        $m = is_array($r['m'] ?? null) ? $r['m'] : [];

        return filled($r['item_id'] ?? null) || filled($r['qty'] ?? null) || filled($r['taka'] ?? null) || array_filter($m, fn ($v) => filled($v)) !== [];
    }
}
