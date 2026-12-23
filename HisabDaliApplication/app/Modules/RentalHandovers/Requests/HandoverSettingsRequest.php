<?php

namespace App\Modules\RentalHandovers\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Ledger\Support\Money;
use App\Modules\RentalHandovers\Support\HandoverSettings;
use App\Support\Display;
use App\Support\FieldRules;
use Closure;

/** M39.02 The list of things and what a late hour or an eighth of a tank means here. Added by hand (batch 24). */
class HandoverSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['grace_minutes', 'fuel_eighth'];
    }

    public function rules(): array
    {
        return [
            'things' => ['nullable', 'array'],
            'things.*' => FieldRules::oneOf(HandoverSettings::THINGS),
            'own_things' => ['nullable', 'string', 'max:2000', function (string $field, mixed $value, Closure $fail) {
                $names = $this->names((string) $value);

                if (count($names) > (int) HandoverSettings::get('own_max')) {
                    $fail(__('rental_handovers.errors.own_many', ['max' => Display::number((int) HandoverSettings::get('own_max'))]));
                } elseif (collect($names)->contains(fn (string $n) => mb_strlen($n) > (int) HandoverSettings::get('own_letters'))) {
                    $fail(__('rental_handovers.errors.own_long', ['max' => Display::number((int) HandoverSettings::get('own_letters'))]));
                }
            }],
            'grace_minutes' => ['required', ...FieldRules::count(0, (int) HandoverSettings::get('grace_max'))],
            'fuel_eighth' => ['nullable', ...FieldRules::moneyOrZero()],
        ];
    }

    /** @return array{things: list<string>, own_things: list<string>, grace_minutes: int, fuel_eighth_paisa: ?int} */
    public function values(): array
    {
        $fuel = blank($this->validated('fuel_eighth')) ? 0 : Money::toPaisa((string) $this->validated('fuel_eighth'));

        return ['things' => array_values(array_intersect(HandoverSettings::THINGS, (array) $this->validated('things'))), 'own_things' => $this->names((string) $this->validated('own_things')), 'grace_minutes' => (int) $this->validated('grace_minutes'), 'fuel_eighth_paisa' => $fuel ?: null];
    }

    public function attributes(): array
    {
        return (array) __('rental_handovers.settings.fields');
    }

    /** One name on each line, each once. @return list<string> */
    private function names(string $text): array
    {
        return collect(preg_split('/\R/u', $text) ?: [])->map(fn (string $l) => trim((string) preg_replace('/\s+/u', ' ', $l)))->filter()->unique()->values()->all();
    }
}
