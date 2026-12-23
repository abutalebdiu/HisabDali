<?php

namespace App\Modules\Livestock\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Livestock\Models\LivestockUnit;
use App\Modules\Livestock\Support\Heads;
use App\Modules\Livestock\Support\LivestockSettings;
use App\Support\BanglaInput;
use App\Support\FieldRules;
use Illuminate\Validation\Validator;

/** M30.02 A new batch or cycle, its changed facts, or more birds or fish for it. Of fish the number may be worked out from the weight and how many go in a kg. Added by hand (batch 25). */
class BatchRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['age_days', 'rows.*.heads', 'rows.*.kg', 'rows.*.per_kg'];
    }

    protected function textFields(): array
    {
        return ['title', 'breed', 'source', 'note', 'rows.*.name'];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();
        $day = $this->routeIs('panel.livestock.batches.add') ? 'done_on' : 'starts_on';
        is_string($this->input($day)) && $this->merge([$day => trim((string) BanglaInput::digits($this->input($day)))]);
        // Empty lines go; the number of a line stays, so that a message stands at its own line.
        $this->merge(['rows' => array_filter((array) $this->input('rows', []), fn ($r) => is_array($r) && array_filter(array_intersect_key($r, ['name' => 1, 'heads' => 1, 'kg' => 1]), 'filled') !== [])]);
    }

    public function rules(): array
    {
        $facts = [
            'title' => ['nullable', ...FieldRules::shortText(100)],
            'breed' => ['nullable', ...FieldRules::shortText(80)],
            'age_days' => ['nullable', ...FieldRules::count(0, 5000)],
            'source' => ['nullable', ...FieldRules::shortText(120)],
        ];

        if ($this->routeIs('panel.livestock.batches.update')) {
            return ['title' => ['required', ...FieldRules::shortText(100)]] + $facts;
        }

        $heads = [
            'form_key' => ['required', 'uuid'],
            'why' => ['required', ...FieldRules::oneOf(Heads::IN)],
            'note' => ['nullable', ...FieldRules::longText(300)],
            'rows' => ['required', 'array', 'max:'.(int) LivestockSettings::get('fish_rows')],
            'rows.*.name' => $this->pond() ? ['required', ...FieldRules::shortText(60)] : ['exclude'],
            'rows.*.heads' => ['nullable', ...FieldRules::count(1, (int) LivestockSettings::get('heads_max'))],
            'rows.*.kg' => ['nullable', 'numeric', 'decimal:0,3', 'gt:0', 'max:1000000'],
            'rows.*.per_kg' => $this->pond() ? ['nullable', 'numeric', 'decimal:0,2', 'gt:0', 'max:1000000'] : ['exclude'],
        ];

        return $this->routeIs('panel.livestock.batches.add') ? ['done_on' => ['required', ...FieldRules::businessDate()]] + $heads : ['starts_on' => ['required', ...FieldRules::businessDate()]] + $facts + $heads;
    }

    public function after(): array
    {
        return [function (Validator $validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            foreach ((array) $this->input('rows', []) as $i => $row) {
                if (self::heads($row) < 1) {
                    $validator->errors()->add('rows.'.$i.'.heads', __('livestock.errors.'.($this->pond() ? 'fish_heads' : 'heads')));
                }
            }
        }];
    }

    /** @return list<array{name: ?string, heads: int, kg: ?string}> */
    public function headRows(): array
    {
        return array_values(array_map(fn (array $r) => ['name' => $r['name'] ?? null, 'heads' => self::heads($r), 'kg' => ($r['kg'] ?? null) ?: null], (array) $this->validated('rows')));
    }

    public function attributes(): array
    {
        $words = (array) __('livestock.fields');

        return $words + ['rows.*.name' => $words['fish_name'], 'rows.*.heads' => $words['heads'], 'rows.*.kg' => $words['kg'], 'rows.*.per_kg' => $words['per_kg']];
    }

    private static function heads(array $row): int
    {
        if (filled($row['heads'] ?? null)) {
            return (int) $row['heads'];
        }

        return (int) min((int) LivestockSettings::get('heads_max'), round((float) ($row['kg'] ?? 0) * (float) ($row['per_kg'] ?? 0)));
    }

    private function pond(): bool
    {
        $unit = $this->route('unit') ?? $this->route('batch')?->unit;

        return $unit instanceof LivestockUnit && $unit->isPond();
    }
}
