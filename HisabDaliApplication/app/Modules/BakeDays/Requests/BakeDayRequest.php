<?php

namespace App\Modules\BakeDays\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\BakeDays\Models\BakeDayLine;
use App\Modules\BakeGoods\Support\BakeSettings;
use App\Modules\Stock\Support\Num;
use App\Support\BanglaInput;
use App\Support\FieldRules;
use Illuminate\Support\Str;

/** M67.02 What is left of each good at the end of a day (rows by item id). An empty box is "not counted", zero is "nothing left". Added by hand (batch 40). */
class BakeDayRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['rows.*.left'];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();
        $this->merge([
            'day' => is_string($this->input('day')) ? trim((string) BanglaInput::digits($this->input('day'))) : $this->input('day'),
            'rows' => array_filter(is_array($this->input('rows')) ? $this->input('rows') : [], fn (mixed $r, int|string $id) => Str::isUuid($id) && is_array($r) && (is_array($r['left'] ?? null) || filled($r['left'] ?? null)), ARRAY_FILTER_USE_BOTH),
        ]);
    }

    public function rules(): array
    {
        return [
            'form_key' => ['required', 'uuid'],
            'day' => ['required', ...FieldRules::businessDate()],
            'store_id' => ['nullable', 'uuid'],
            'rows' => ['required', 'array', 'max:500'],
            'rows.*.left' => ['required', ...FieldRules::quantity(), 'max:'.BakeSettings::get('qty_max')],
            'rows.*.seen' => ['required', 'string', 'regex:/^-?\d{1,14}$/'],
            'rows.*.way' => ['nullable', ...FieldRules::oneOf([BakeDayLine::WASTE, BakeDayLine::COUNT])],
            'rows.*.reason' => ['nullable', ...FieldRules::oneOf(BakeDayLine::REASONS)],
        ];
    }

    /** @return array<string, array{left: int, seen: int, way: ?string, reason: ?string}> */
    public function rows(): array
    {
        return array_map(fn (array $r) => ['left' => Num::parse((string) $r['left'], Num::QTY), 'seen' => (int) $r['seen'], 'way' => $r['way'] ?? null, 'reason' => $r['reason'] ?? null], $this->validated('rows'));
    }

    public function messages(): array
    {
        return ['rows.required' => __('bake_days.errors.nothing')];
    }

    public function attributes(): array
    {
        $f = array_map(strval(...), (array) __('bake_days.fields'));

        return $f + ['rows.*.left' => $f['left'], 'rows.*.way' => $f['way'], 'rows.*.reason' => $f['reason'], 'rows.*.seen' => $f['left']];
    }
}
