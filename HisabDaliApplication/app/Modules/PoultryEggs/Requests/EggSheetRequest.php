<?php

namespace App\Modules\PoultryEggs\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\PoultryEggs\Support\EggSettings;
use App\Modules\PoultryEggs\Support\EggSheet;
use App\Support\BanglaInput;
use App\Support\FieldRules;
use Illuminate\Support\Str;

/** M57.04 The sheet of eggs of one day: trays and loose pieces, broken, small. Added by hand (batch 35). */
class EggSheetRequest extends FormRequest
{
    private const NUMBERS = ['trays', 'loose', 'broken', 'small'];

    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return array_map(fn (string $n) => 'rows.*.*.'.$n, self::NUMBERS);
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();
        $this->merge([
            'day' => is_string($this->input('day')) ? trim((string) BanglaInput::digits($this->input('day'))) : $this->input('day'),
            'rows' => array_filter((array) $this->input('rows', []), fn ($row, $id) => is_array($row) && Str::isUuid((string) $id), ARRAY_FILTER_USE_BOTH),
        ]);
    }

    public function rules(): array
    {
        $most = (int) EggSettings::get('trays_max');
        $rules = ['day' => ['required', ...FieldRules::businessDate()], 'rows' => ['required', 'array', 'max:60'], 'rows.*' => ['array:'.implode(',', EggSheet::TIMES)], 'rows.*.*' => ['array'], 'rows.*.*.seen' => ['nullable', 'uuid']];

        foreach (self::NUMBERS as $n) {
            $rules['rows.*.*.'.$n] = ['nullable', ...FieldRules::count(0, $n === 'trays' ? $most : $most * 30)];
        }

        return $rules;
    }

    /** @return array<string, array<string, array{good: ?int, broken: int, small: int, seen: string}>> as EggSheet::save() takes it */
    public function rows(): array
    {
        $tray = EggSettings::tray();

        return array_map(fn (array $times) => array_map(fn (array $r) => [
            'good' => blank($r['trays'] ?? null) && blank($r['loose'] ?? null) ? null : (int) ($r['trays'] ?? 0) * $tray + (int) ($r['loose'] ?? 0),
            'broken' => (int) ($r['broken'] ?? 0), 'small' => (int) ($r['small'] ?? 0), 'seen' => strtolower((string) ($r['seen'] ?? '')),
        ], $times), (array) $this->validated('rows'));
    }

    public function attributes(): array
    {
        $f = (array) __('poultry_eggs.fields');

        return ['day' => $f['day'], 'rows' => $f['rows']] + array_combine($this->numericFields(), array_map(fn (string $n) => $f[$n], self::NUMBERS));
    }
}
