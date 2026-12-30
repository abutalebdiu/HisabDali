<?php

namespace App\Modules\SafeDeals\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Classifieds\Models\AdCategory;
use App\Modules\SafeDeals\Support\SafeDealGate;
use App\Modules\SafeDeals\Support\SafeDealSettings;
use App\Support\FieldRules;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/** M80.18 The settings of safe deals. They cannot be on while something is missing: the opinion, a company that keeps the money, the sums, the figure of a fee that is on. Added by hand (batch 48). */
class SafeDealSettingsRequest extends FormRequest
{
    private const SWITCHES = ['on', 'verified', 'fee_on'];

    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['min_taka', 'max_taka', 'fee_percent', ...array_keys(SafeDealSettings::RANGES)];
    }

    protected function textFields(): array
    {
        return ['change_reason'];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();

        foreach (self::SWITCHES as $key) {
            $this->merge([$key => $this->boolean($key)]);
        }
    }

    public function rules(): array
    {
        $rules = [
            'min_taka' => ['nullable', ...FieldRules::count(1, 999999999)], 'max_taka' => ['nullable', ...FieldRules::count(1, 999999999), 'gte:min_taka'],
            'fee_percent' => ['nullable', 'required_if:fee_on,true', ...FieldRules::percent(), 'gt:0', 'max:50'], 'fee_by' => ['nullable', 'required_if:fee_on,true', ...FieldRules::oneOf(['buyer', 'seller'])],
            'out' => ['nullable', 'array'], 'out.*' => ['string', Rule::in(self::mains())], 'change_reason' => ['required', ...FieldRules::shortText(200), 'min:5'],
        ] + array_fill_keys(self::SWITCHES, ['required', 'boolean']);

        foreach (SafeDealSettings::RANGES as $key => $range) {
            $rules[$key] = ['required', ...FieldRules::count(...$range)];
        }

        $rules['remind_hours'][] = 'lt:look_hours';

        if ($this->input('min_taka') === null) {
            $rules['max_taka'] = array_values(array_diff($rules['max_taka'], ['gte:min_taka']));
        }

        return $rules;
    }

    public function after(): array
    {
        return [function (Validator $v): void {
            if ($v->errors()->isEmpty() && $this->boolean('on') && ($missing = SafeDealGate::missing(array_replace(SafeDealSettings::all(), $this->values()))) !== []) {
                $v->errors()->add('on', __('safe_deals_admin.errors.not_ready', ['missing' => collect($missing)->map(fn ($m) => __('safe_deals_admin.missing.'.$m))->join(' ')]));
            }
        }];
    }

    /** @return array<string, mixed> */
    public function values(): array
    {
        $data = $this->all();
        $int = fn (string $k) => filled($data[$k] ?? null) ? (int) $data[$k] : null;

        return [
            'on' => (bool) $data['on'], 'verified' => (bool) $data['verified'], 'fee_on' => (bool) $data['fee_on'], 'min_taka' => $int('min_taka'), 'max_taka' => $int('max_taka'),
            'fee_bp' => filled($data['fee_percent'] ?? null) ? (int) round((float) $data['fee_percent'] * 100) : null, 'fee_by' => filled($data['fee_by'] ?? null) ? (string) $data['fee_by'] : null, 'out' => array_values((array) ($data['out'] ?? [])),
        ] + array_map($int, array_combine(array_keys(SafeDealSettings::RANGES), array_keys(SafeDealSettings::RANGES)));
    }

    /** @return list<string> */
    private static function mains(): array
    {
        return AdCategory::query()->whereNull('parent_id')->pluck('key')->all();
    }

    public function attributes(): array
    {
        return (array) __('safe_deals_admin.settings.fields');
    }
}
