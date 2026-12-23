<?php

namespace App\Modules\LaundryPrices\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\LaundryPrices\Support\LaundrySettings;
use App\Modules\Ledger\Support\Money;
use App\Modules\Stock\Support\Num;
use App\Support\FieldRules;
use Illuminate\Support\Str;
use Illuminate\Validation\Validator;

/** M43.02 Rules of a laundry: the express charge, closed days, the hour clothes are ready, terms on the receipt, how long pictures stay. Added by hand (batch 27). */
class LaundrySettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Checked on the route (permission middleware).
        return true;
    }

    protected function numericFields(): array
    {
        return ['express.*.hours', 'express.*.value', 'photo_months'];
    }

    public function rules(): array
    {
        return [
            'express' => ['nullable', 'array', 'max:'.LaundrySettings::get('express_rules_max')],
            'express.*' => ['array:id,hours,type,value'],
            'express.*.id' => ['nullable', 'uuid'],
            'express.*.hours' => ['nullable', 'required_with:express.*.value', ...FieldRules::count(...LaundrySettings::get('express_hours'))],
            'express.*.type' => ['nullable', ...FieldRules::oneOf(['percent', 'amount'])],
            'express.*.value' => ['nullable', 'required_with:express.*.hours', ...FieldRules::moneyOrZero(), 'gt:0', 'max:99999.99'],
            'closed_days' => ['nullable', 'array', 'max:6'],
            'closed_days.*' => ['integer', 'between:0,6'],
            'ready_hour' => ['required', 'date_format:H:i'],
            'terms' => ['nullable', 'string', 'max:'.LaundrySettings::get('terms_max')],
            'photo_months' => ['required', ...FieldRules::count(...LaundrySettings::get('photo_months_range'))],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator) {
            $seen = [];

            foreach ((array) $this->input('express', []) as $i => $row) {
                if (! is_array($row) || blank($row['hours'] ?? null)) {
                    continue;
                }
                if (isset($seen[(int) $row['hours']])) {
                    $validator->errors()->add("express.$i.hours", __('laundry_prices.errors.same_hours'));
                }
                if (($row['type'] ?? 'percent') === 'percent' && (float) ($row['value'] ?? 0) > 500) {
                    $validator->errors()->add("express.$i.value", __('laundry_prices.errors.percent'));
                }

                $seen[(int) $row['hours']] = true;
            }
        }];
    }

    /** As LaundrySettings::save() takes it. @return array<string, mixed> */
    public function values(): array
    {
        $data = $this->validated();
        $rules = collect((array) ($data['express'] ?? []))->filter(fn ($r) => filled($r['hours'] ?? null))->map(fn ($r) => [
            'id' => $r['id'] ?? (string) Str::uuid(), 'hours' => (int) $r['hours'], 'type' => $type = $r['type'] ?? 'percent',
            'value' => $type === 'percent' ? Num::parse((string) $r['value'], 2) : Money::toPaisa((string) $r['value']),
        ])->sortBy('hours')->values()->all();
        $closed = array_values(array_unique(array_map(intval(...), (array) ($data['closed_days'] ?? []))));
        sort($closed);

        return ['express_rules' => $rules, 'closed_days' => $closed, 'ready_hour' => $data['ready_hour'], 'terms' => trim(str_replace("\r\n", "\n", (string) ($data['terms'] ?? ''))), 'photo_months' => (int) $data['photo_months']];
    }

    public function attributes(): array
    {
        return (array) __('laundry_prices.fields') + ['express.*.hours' => __('laundry_prices.fields.express_hours'), 'express.*.value' => __('laundry_prices.fields.express_value'), 'express.*.type' => __('laundry_prices.fields.express_type')];
    }
}
