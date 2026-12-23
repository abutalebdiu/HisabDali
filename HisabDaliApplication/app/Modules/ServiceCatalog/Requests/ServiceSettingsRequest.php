<?php

namespace App\Modules\ServiceCatalog\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\AccountSecurity\Support\CodeSms;
use App\Modules\Ledger\Support\Money;
use App\Modules\OnlinePayments\Support\Gateways;
use App\Modules\ServiceCatalog\Models\ServiceCategory;
use App\Modules\ServiceCatalog\Models\ServiceOption;
use App\Modules\ServiceCatalog\Support\ServiceSettings;
use App\Modules\ServiceCatalog\Support\Slots;
use App\Support\BanglaInput;
use App\Support\FieldRules;
use Illuminate\Validation\Validator;

/** M81, M81.14 The rules of booking a service. A limit or a fee cannot be on without a number, an SMS or paying online not without a gateway. Added by hand (batch 22, batch 23). */
class ServiceSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Who may change services is checked on the route (permission middleware).
        return true;
    }

    protected function numericFields(): array
    {
        return [...array_keys(ServiceSettings::RANGES), ...array_keys(ServiceSettings::MONEY), ...array_keys(ServiceSettings::PERCENTS)];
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
            + array_map(fn (array $words) => ['required', ...FieldRules::oneOf($words)], ServiceSettings::CHOICES)
            + ['slots' => ['required', 'string', 'max:300'], 'visit_max' => ['nullable', ...FieldRules::money()], 'comp_max' => ['nullable', ...FieldRules::moneyOrZero(), 'max:'.ServiceSettings::FEE_MAX]]
            + array_map(fn (int $most) => ['nullable', ...FieldRules::percent(), 'max:'.$most], ServiceSettings::PERCENTS)
            + array_fill_keys(array_values(ServiceSettings::FEES), ['nullable', ...FieldRules::moneyOrZero(), 'max:'.ServiceSettings::FEE_MAX]);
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

            // What costs somebody money is never on without a number above zero.
            foreach (ServiceSettings::FEES as $switch => $field) {
                if ($this->boolean($switch) && ! (is_numeric($this->input($field)) && (float) $this->input($field) > 0)) {
                    $wrong($switch, 'no_amount');
                }
            }

            if ($this->boolean('commission_on') && ! (is_numeric($this->input('commission_percent')) && (float) $this->input('commission_percent') > 0) && ! ServiceCategory::query()->where('commission_bp', '>', 0)->exists()) {
                $wrong('commission_on', 'no_percent');
            }

            // M81.13: the limit of what a buyer can get has two sides, and both are needed.
            $typed = fn (string $field) => is_numeric($this->input($field)) && (float) $this->input($field) > 0;

            if ($this->boolean('comp_on') && ! ($typed('comp_percent') && $typed('comp_max'))) {
                $wrong('comp_on', 'no_limit');
            }

            if ($this->boolean('online_on') && ! ServiceSettings::get('online_on') && Gateways::forOrder() === []) {
                $wrong('online_on', 'no_online');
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

        $paisa = [];

        foreach (ServiceSettings::MONEY as $field => $key) {
            $paisa[$key] = filled($data[$field] ?? null) ? Money::toPaisa((string) $data[$field]) : null;
        }

        return array_map(intval(...), array_diff_key($data, ['slots' => 0] + ServiceSettings::PERCENTS + ServiceSettings::MONEY + ServiceSettings::CHOICES)) + $paisa + array_intersect_key($data, ServiceSettings::CHOICES)
            + ['slots' => $this->slots() ?? []] + array_map(fn (string $key) => filled($data[$key] ?? null) ? (float) $data[$key] : null, array_combine($keys = array_keys(ServiceSettings::PERCENTS), $keys));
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
