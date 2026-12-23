<?php

namespace App\Modules\PriceBoard\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\PriceBoard\Support\BoardSettings;
use App\Support\FieldRules;

/** M29.02 The settings of the price pages. Added by hand (batch 25). */
class BoardSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return array_keys(BoardSettings::RANGES);
    }

    public function rules(): array
    {
        return array_map(fn (array $r) => ['required', ...FieldRules::count(...$r)], BoardSettings::RANGES) + array_fill_keys(BoardSettings::SWITCHES, ['nullable', 'boolean']);
    }

    /** @return array<string, int> */
    public function values(): array
    {
        $out = array_map(intval(...), $this->safe(array_keys(BoardSettings::RANGES)));

        foreach (BoardSettings::SWITCHES as $key) {
            $out[$key] = (int) $this->boolean($key);
        }

        return $out;
    }

    public function attributes(): array
    {
        return (array) __('price_board.admin.fields');
    }
}
