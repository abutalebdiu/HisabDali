<?php

namespace App\Modules\FatWeights\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\FatCattle\Requests\WeighFields;
use App\Modules\FatCattle\Support\FatSettings;
use App\Modules\FatCattle\Support\Tape;
use App\Modules\Livestock\Models\LivestockUnit;
use App\Support\Access\CurrentBusiness;
use App\Support\BanglaInput;
use App\Support\FieldRules;
use Illuminate\Support\Str;
use Illuminate\Validation\Validator;

/** M59.03 The weights of one day, a field for each animal. "was" is what the page showed. Added by hand (batch 36). */
class WeighRequest extends FormRequest
{
    use WeighFields;

    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['rows.*.kg', 'rows.*.girth', 'rows.*.length', 'was.*'];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();
        is_string($this->input('day')) && $this->merge(['day' => trim((string) BanglaInput::digits($this->input('day')))]);

        // Only fields of animals: a key that is no id is not read.
        foreach (['rows', 'was'] as $list) {
            $this->merge([$list => array_filter((array) $this->input($list, []), fn ($k) => Str::isUuid((string) $k), ARRAY_FILTER_USE_KEY)]);
        }
    }

    public function rules(): array
    {
        $most = 'max:'.(int) FatSettings::get('animals_max');

        return [
            'day' => ['required', ...FieldRules::businessDate()],
            'unit' => ['nullable', ...FieldRules::oneOf(self::UNITS)],
            'how' => ['nullable', ...FieldRules::oneOf(['scale', 'eye'])],
            'rows' => ['nullable', 'array', $most],
            'rows.*' => ['array'],
            'was' => ['nullable', 'array', $most],
            'was.*' => ['nullable', 'numeric'],
        ] + $this->weighRules('rows.*.');
    }

    public function after(): array
    {
        return [function (Validator $validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $rows = array_filter((array) $this->input('rows'), fn (array $r) => filled($r['girth'] ?? null) || filled($r['length'] ?? null));
            $kinds = $rows === [] ? [] : LivestockUnit::query()->where('business_id', CurrentBusiness::id())->whereIn('id', array_keys($rows))->pluck('kind', 'id');

            foreach ($rows as $id => $row) {
                $wrong = $this->tapeWrong($row, (string) ($kinds[$id] ?? ''));
                $wrong === null || $validator->errors()->add('rows.'.$id.'.'.$wrong[0], $wrong[1]);
            }
        }];
    }

    /** @return array<string, array{kg: ?float, how: ?string, girth: ?float, length: ?float}> */
    public function weights(): array
    {
        $v = $this->validated();

        return array_map(fn (array $r) => Tape::read($r + ['how' => $v['how'] ?? null], $this->unit()), (array) ($v['rows'] ?? []));
    }

    /** @return array<string, ?float> */
    public function was(): array
    {
        return array_map(fn (mixed $v) => blank($v) ? null : (float) $v, (array) ($this->validated('was') ?? []));
    }

    public function attributes(): array
    {
        $f = (array) __('fat_weights.fields');

        return $f + ['rows.*.kg' => $f['kg'], 'rows.*.girth' => $f['girth'], 'rows.*.length' => $f['length']];
    }
}
