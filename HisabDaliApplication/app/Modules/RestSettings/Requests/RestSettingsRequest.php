<?php

namespace App\Modules\RestSettings\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\RestSettings\Support\RestSettings;
use App\Modules\Vat\Support\VatParties;
use App\Modules\Vat\Support\VatSettings;
use App\Support\FieldRules;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/** M82.05 VAT and service charge of a restaurant. BIN and registration are asked as VatSettingsRequest does. Added by hand (batch 46). */
class RestSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['percent', 'service_fixed', 'service_percent'];
    }

    protected function textFields(): array
    {
        return ['bin'];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();

        if (is_string($this->input('bin'))) {
            $this->merge(['bin' => VatParties::clean($this->input('bin'))]);
        }
    }

    public function rules(): array
    {
        $on = $this->input('vat') === 'yes';
        $kind = $this->input('service_kind');

        return [
            'vat' => ['required', Rule::in(['no', 'yes'])],
            'percent' => $on ? ['required', ...FieldRules::percent(), 'gt:0'] : ['nullable'],
            'inside' => $on ? ['required', Rule::in(['no', 'yes'])] : ['nullable'],
            'registered' => $on ? ['accepted'] : ['nullable'],
            'bin' => $on ? ['required', 'string', 'max:20'] : ['nullable'],
            'service_kind' => ['required', Rule::in(RestSettings::KINDS)],
            'service_fixed' => $kind === 'fixed' ? ['required', ...FieldRules::money()] : ['nullable'],
            'service_percent' => $kind === 'percent' ? ['required', ...FieldRules::percent(), 'gt:0'] : ['nullable'],
            'service_on' => $kind === 'fixed' || $kind === 'percent' ? ['required', 'array', 'max:3'] : ['nullable'],
            'service_on.*' => ['string', Rule::in(RestSettings::ORDERS)],
            'service_vat' => $on && in_array($kind, ['fixed', 'percent'], true) ? ['required', Rule::in(['no', 'yes'])] : ['nullable'],
        ];
    }

    public function after(): array
    {
        return [function (Validator $v) {
            if ($this->input('vat') === 'yes' && ! $v->errors()->has('bin') && ! VatParties::valid((string) $this->input('bin'))) {
                [$min, $max] = VatSettings::range('bin_digits');
                $v->errors()->add('bin', __('vat.errors.bin', ['min' => \App\Support\Display::number($min), 'max' => \App\Support\Display::number($max)]));
            }
        }];
    }

    public function messages(): array
    {
        return [
            'registered.accepted' => __('vat.errors.not_registered'), 'bin.required' => __('vat.errors.bin_needed'), 'inside.required' => __('rest_settings.errors.inside'),
            'service_vat.required' => __('rest_settings.errors.service_vat'), 'service_on.required' => __('rest_settings.errors.service_on'), 'percent.gt' => __('rest_settings.errors.above_zero'), 'service_percent.gt' => __('rest_settings.errors.above_zero'),
        ];
    }

    public function attributes(): array
    {
        return ['vat' => __('rest_settings.vat_question'), 'percent' => __('rest_settings.percent'), 'bin' => __('vat.settings.bin'), 'service_kind' => __('rest_settings.service_title'), 'service_fixed' => __('rest_settings.service_fixed'), 'service_percent' => __('rest_settings.service_percent'), 'service_on' => __('rest_settings.service_on')];
    }

    /** @return array<string, mixed> for RestSettings::save */
    public function details(): array
    {
        $v = $this->validated();
        $yes = fn (string $k) => ($v[$k] ?? null) === null ? null : $v[$k] === 'yes';

        return ['vat' => (bool) $yes('vat'), 'percent' => $v['percent'] ?? null, 'inside' => (bool) $yes('inside'), 'bin' => $v['bin'] ?? null, 'service_kind' => $v['service_kind'], 'service_fixed' => $v['service_fixed'] ?? null, 'service_percent' => $v['service_percent'] ?? null, 'service_on' => (array) ($v['service_on'] ?? []), 'service_vat' => $yes('service_vat')];
    }
}
