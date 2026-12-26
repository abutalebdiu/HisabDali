<?php

namespace App\Modules\DairyMilk\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\DairyCows\Support\DairySettings;
use App\Modules\DairyMilk\Support\MilkFigures;
use App\Modules\DairyMilk\Support\Milkings;
use App\Support\BanglaInput;
use App\Support\FieldRules;
use Illuminate\Support\Str;

/** M58.02 The litres of one time of a day, a field for each cow, and where the milk went. "was" is what the page showed. Added by hand (batch 35). */
class MilkSheetRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['milk.*', 'was.*', 'went.calf', 'went.home', 'went.spoiled', 'went_was.*'];
    }

    protected function textFields(): array
    {
        return ['note', 'note_was'];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();
        is_string($this->input('day')) && $this->merge(['day' => trim((string) BanglaInput::digits($this->input('day')))]);

        // Only fields of cows: a key that is no id is not read.
        foreach (['milk', 'was'] as $list) {
            is_array($this->input($list)) && $this->merge([$list => array_filter($this->input($list), fn ($k) => Str::isUuid((string) $k), ARRAY_FILTER_USE_KEY)]);
        }
    }

    public function rules(): array
    {
        $day = ['nullable', 'numeric', 'decimal:0,2', 'min:0', 'max:'.(int) DairySettings::get('day_max')];

        return [
            'day' => ['required', ...FieldRules::businessDate()],
            'time' => ['required', ...FieldRules::oneOf(MilkFigures::TIMES)],
            'milk' => ['nullable', 'array', 'max:'.(int) DairySettings::get('cows_max')],
            'milk.*' => ['nullable', 'numeric', 'decimal:0,2', 'min:0', 'max:'.(int) DairySettings::get('litre_max')],
            'was' => ['nullable', 'array', 'max:'.(int) DairySettings::get('cows_max')],
            'was.*' => ['nullable', 'numeric'],
            'went' => ['nullable', 'array:'.implode(',', Milkings::WENT)],
            'went.*' => $day,
            'went_was' => ['nullable', 'array:'.implode(',', Milkings::WENT)],
            'went_was.*' => ['nullable', 'numeric'],
            'note' => ['nullable', ...FieldRules::shortText(200)],
            'note_was' => ['nullable', ...FieldRules::shortText(200)],
        ];
    }

    /** @return array<string, ?float> */
    public function litres(string $list): array
    {
        return array_map(fn (mixed $v) => blank($v) ? null : (float) $v, (array) ($this->validated($list) ?? []));
    }

    /** @return array<string, mixed> only what the page had */
    public function went(string $list, string $note): array
    {
        $v = $this->validated();
        $out = array_map(fn (mixed $x) => blank($x) ? 0.0 : (float) $x, (array) ($v[$list] ?? []));

        return $this->has('note') ? $out + ['note' => $v[$note] ?? null] : $out;
    }

    public function attributes(): array
    {
        $f = (array) __('dairy_milk.fields');

        return $f + ['milk.*' => $f['milk'], 'went.calf' => $f['calf'], 'went.home' => $f['home'], 'went.spoiled' => $f['spoiled'], 'note_was' => $f['note']];
    }
}
