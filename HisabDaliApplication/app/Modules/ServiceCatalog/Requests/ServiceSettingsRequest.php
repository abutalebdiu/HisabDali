<?php

namespace App\Modules\ServiceCatalog\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\AccountSecurity\Support\CodeSms;
use App\Modules\Ledger\Support\Money;
use App\Modules\ServiceCatalog\Models\ServiceCategory;
use App\Modules\ServiceCatalog\Models\ServiceOption;
use App\Modules\ServiceCatalog\Support\ServiceSettings;
use App\Modules\ServiceCatalog\Support\Slots;
use App\Support\BanglaInput;
use App\Support\FieldRules;
use Illuminate\Validation\Validator;

/** M81 The rules of booking a service. A limit cannot be on without a number, an SMS not without a gateway. Added by hand (batch 22). */
class ServiceSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Who may change services is checked on the route (permission middleware).
        return true;
    }

    protected function numericFields(): array
    {
        return [...array_keys(ServiceSettings::RANGES), 'visit_max'];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();

        foreach (ServiceSettings::SWITCHES as $key) {
            $this->merge([$key => $this->boolean($key)]);
        }
    }

    public function rules(): array
    {
        return array_map(fn (array $range) => ['required', ...FieldRules::count(...$range)], ServiceSettings::RANGES)
            + array_fill_keys(ServiceSettings::SWITCHES, ['required', 'boolean'])
            + ['slots' => ['required', 'string', 'max:300'], 'visit_max' => ['nullable', ...FieldRules::money()]];
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            $wrong = fn (string $field, string $word) => $validator->errors()->add($field, __('service_settings.errors.'.$word));

            if (! $validator->errors()->has('slots') && ($slots = $this->slots()) !== null) {
                $end = 0;

                foreach ($slots as $slot) {
                    [$from, $to] = array_map(intval(...), explode('-', $slot));

                    if ($from < $end) {
                        $wrong('slots', 'slots_cross');

                        break;
                    }

                    $end = $to;
                }
            } elseif (! $validator->errors()->has('slots')) {
                $wrong('slots', 'slots');
            }

            if ($this->boolean('limits_on') && ! $this->hasLimits()) {
                $wrong('limits_on', 'limits_empty');
            }

            if ($this->boolean('suggest_on') && ! ServiceOption::query()->where('is_active', true)->whereNotNull('suggest_paisa')->exists()) {
                $wrong('suggest_on', 'suggest_empty');
            }

            if ($this->boolean('visit_limit_on') && blank($this->input('visit_max')) && ! ServiceCategory::query()->whereNotNull('visit_max_paisa')->exists()) {
                $wrong('visit_limit_on', 'visit_empty');
            }

            foreach (ServiceSettings::SMS as $key) {
                if ($this->boolean($key) && ! ServiceSettings::get($key) && ! CodeSms::ready()) {
                    $wrong($key, 'no_gateway');
                }
            }
        }];
    }

    /** @return array<string, mixed> */
    public function values(): array
    {
        $data = $this->validated();

        return array_map(intval(...), array_diff_key($data, ['slots' => 0, 'visit_max' => 0]))
            + ['slots' => $this->slots() ?? [], 'visit_max_paisa' => filled($data['visit_max'] ?? null) ? Money::toPaisa((string) $data['visit_max']) : null];
    }

    /** "৯-১১" on each line (or with commas) => ["09-11", ...] by time; null when one of them is no time. @return list<string>|null */
    private function slots(): ?array
    {
        $slots = [];

        foreach (preg_split('/[\s,;]+/u', trim((string) BanglaInput::digits((string) $this->input('slots')))) ?: [] as $typed) {
            $slot = preg_match('/^(\d{1,2})[-–](\d{1,2})$/u', $typed, $m) === 1 ? sprintf('%02d-%02d', $m[1], $m[2]) : '';

            if (! Slots::isSlot($slot)) {
                return null;
            }

            $slots[] = $slot;
        }

        $slots = array_values(array_unique($slots));
        sort($slots);

        return count($slots) <= ServiceSettings::SLOTS_MAX ? $slots : null;
    }

    private function hasLimits(): bool
    {
        $any = fn ($q) => $q->whereNotNull('min_paisa')->orWhereNotNull('max_paisa');

        return ServiceCategory::query()->where($any)->exists() || ServiceOption::query()->where($any)->exists();
    }

    public function attributes(): array
    {
        return __('service_settings.fields');
    }
}
