<?php

namespace App\Modules\SchoolOrders\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\SchoolOrders\Models\BookList;
use App\Modules\SchoolOrders\Support\Goods;
use App\Modules\SchoolOrders\Support\SchoolSettings;
use App\Support\Access\CurrentBusiness;
use App\Support\BanglaInput;
use App\Support\FieldRules;
use Illuminate\Validation\Validator;

/**
 * M66.03 The order of a school: goods of its lists (item) and goods on no list
 * (good, by name). Rows without a quantity are left out. Written by hand
 * (batch 39).
 */
class SchoolOrderRequest extends FormRequest
{
    /** @var array<int|string, ?string> item id by row */
    private array $found = [];

    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['year', 'lines.*.qty', 'lines.*.rate', 'lines.*.percent', 'pupils.*'];
    }

    protected function textFields(): array
    {
        return ['note', 'lines.*.good'];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();
        $lines = is_array($this->input('lines')) ? array_filter($this->input('lines'), 'is_array') : [];
        $this->merge([
            'needed_by' => is_string($this->input('needed_by')) ? (trim((string) BanglaInput::digits($this->input('needed_by'))) ?: null) : $this->input('needed_by'),
            'lines' => array_filter($lines, fn (array $l) => is_array($l['qty'] ?? null) || (filled($l['item'] ?? null) ? (is_numeric($l['qty'] ?? null) ? (float) $l['qty'] !== 0.0 : filled($l['qty'] ?? null)) : (filled($l['good'] ?? null) || filled($l['qty'] ?? null)))),
        ]);
    }

    public function rules(): array
    {
        return [
            'form_key' => ['required', 'uuid'],
            'school_id' => ['required', 'uuid'],
            'needed_by' => ['nullable', ...FieldRules::planDate(), 'after_or_equal:'.SchoolSettings::today()],
            'year' => ['required', ...FieldRules::count(2000, 2100)],
            'note' => ['nullable', ...FieldRules::shortText(300)],
            'replaces' => ['nullable', 'uuid'],
            'pupils' => ['nullable', 'array'],
            'pupils.*' => ['nullable', ...FieldRules::count(0, (int) SchoolSettings::get('pupils_max'))],
            'lines' => ['required', 'array', 'max:400'],
            'lines.*.item' => ['nullable', 'uuid'],
            'lines.*.good' => ['nullable', 'string', 'max:250'],
            'lines.*.list' => ['nullable', 'uuid'],
            'lines.*.class_key' => ['nullable', ...FieldRules::oneOf(BookList::CLASSES)],
            'lines.*.qty' => ['required', ...FieldRules::quantity()],
            'lines.*.rate' => ['required', ...FieldRules::money()],
            'lines.*.percent' => ['nullable', ...FieldRules::percent()],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $v) {
            $names = null;

            foreach ((array) $this->input('lines') as $i => $line) {
                if (filled($line['item'] ?? null)) {
                    continue;
                }

                $names ??= Goods::names(CurrentBusiness::get());
                $this->found[$i] = is_string($line['good'] ?? null) ? Goods::match($names, $line['good']) : null;
                $this->found[$i] === null && $v->errors()->add('lines.'.$i.'.good', __('school_orders.errors.good'));
            }
        });
    }

    /** @return array<string, mixed> what SchoolOrders::make() takes */
    public function serviceData(): array
    {
        $v = $this->validated();
        $v['lines'] = array_values(array_map(fn (array $l, int|string $i) => ['item_id' => (string) (($l['item'] ?? null) ?: $this->found[$i]), 'qty' => (string) $l['qty'], 'rate' => (string) $l['rate'], 'percent' => $l['percent'] ?? null, 'list_id' => $l['list'] ?? null, 'class_key' => $l['class_key'] ?? null,
            'pupils' => filled($l['list'] ?? null) ? ($v['pupils'][$l['list']] ?? null) : null], $v['lines'], array_keys($v['lines'])));

        return $v;
    }

    public function messages(): array
    {
        return ['lines.required' => __('school_orders.errors.no_lines'), 'lines.*.rate.required' => __('school_orders.errors.rate'), 'lines.*.qty.required' => __('school_orders.errors.qty'), 'needed_by.after_or_equal' => __('school_orders.errors.past')];
    }

    public function attributes(): array
    {
        $f = array_map(strval(...), (array) __('school_orders.fields'));

        return $f + ['lines.*.good' => $f['good'], 'lines.*.qty' => $f['qty'], 'lines.*.rate' => $f['rate'], 'lines.*.percent' => $f['percent'], 'lines.*.class_key' => $f['class_key'], 'pupils.*' => $f['pupils']];
    }
}
