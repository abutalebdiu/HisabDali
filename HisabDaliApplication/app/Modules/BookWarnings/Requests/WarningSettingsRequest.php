<?php

namespace App\Modules\BookWarnings\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\BookWarnings\Support\WarningSettings;
use App\Support\Access\CurrentBusiness;
use App\Support\FieldRules;

/** M36.06 Topics on or off, one notice a day or none, and how strict. Added by hand (batch 24). */
class WarningSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return array_fill_keys([...$this->topics(), 'notice'], ['nullable', 'boolean']) + ['level' => ['required', ...FieldRules::oneOf(WarningSettings::LEVELS)]];
    }

    /** A topic whose module is off is not on the form, so it stays as it was. @return array<string, mixed> */
    public function values(): array
    {
        $out = ['level' => $this->validated('level')];

        foreach ([...$this->topics(), 'notice'] as $key) {
            $out[$key] = (int) $this->boolean($key);
        }

        return $out;
    }

    public function attributes(): array
    {
        return (array) __('book_warnings.fields');
    }

    /** @return list<string> */
    private function topics(): array
    {
        return WarningSettings::possible(CurrentBusiness::get());
    }
}
