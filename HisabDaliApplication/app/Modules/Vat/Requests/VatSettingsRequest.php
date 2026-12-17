<?php

namespace App\Modules\Vat\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Vat\Models\VatRate;
use App\Modules\Vat\Support\VatParties;
use App\Modules\Vat\Support\VatSettings;
use App\Support\Access\CurrentBusiness;
use App\Support\FieldRules;
use Illuminate\Validation\Validator;

/**
 * M13.18 VAT settings of one business (owner only): VAT on or off, BIN,
 * registration type, prices with or without VAT, VAT on purchases, the
 * default rate and the tax invoice signer. Bangla digits in the BIN are
 * turned into English digits. VAT can be switched on only for a
 * registration type that allows it (config hisabdali.vat.can_enable).
 * Written by hand (a settings page, not a CRUD).
 */
class VatSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function textFields(): array
    {
        return ['bin', 'signer_name', 'signer_title'];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();

        $this->merge([
            'enabled' => $this->boolean('enabled'),
            'prices_include_vat' => $this->boolean('prices_include_vat'),
            'purchase_vat' => $this->boolean('purchase_vat'),
            'bin' => VatParties::clean($this->input('bin')),
        ]);
    }

    public function rules(): array
    {
        $max = (int) VatSettings::get('signer_max');

        return [
            'enabled' => ['boolean'],
            'registration' => ['required', ...FieldRules::oneOf(VatSettings::REGISTRATIONS)],
            'bin' => ['nullable', 'string', 'max:20'],
            'prices_include_vat' => ['boolean'],
            'purchase_vat' => ['boolean'],
            'default_rate_id' => ['nullable', 'uuid'],
            'signer_name' => ['nullable', ...FieldRules::shortText($max)],
            'signer_title' => ['nullable', ...FieldRules::shortText($max)],
        ];
    }

    public function after(): array
    {
        return [function (Validator $v) {
            if ($v->errors()->isNotEmpty()) {
                return;
            }
            $bin = $this->input('bin');
            if (filled($bin) && ! VatParties::valid((string) $bin)) {
                [$min, $max] = VatSettings::range('bin_digits');
                $v->errors()->add('bin', __('vat.errors.bin', ['min' => $min, 'max' => $max]));
            }
            if ($this->boolean('enabled')) {
                if (! VatSettings::canEnable((string) $this->input('registration'))) {
                    $v->errors()->add('enabled', __('vat.errors.not_registered'));
                }
                if (blank($bin)) {
                    $v->errors()->add('bin', __('vat.errors.bin_needed'));
                }
            }
            $rateId = $this->input('default_rate_id');
            if (filled($rateId)) {
                $business = CurrentBusiness::get();
                $ok = VatRate::query()->where('business_id', $business->getKey())->whereKey($rateId)->where('active', true)->exists();
                if (! $ok) {
                    $v->errors()->add('default_rate_id', __('vat.errors.rate'));
                }
            }
        }];
    }

    public function attributes(): array
    {
        return [
            'enabled' => __('vat.settings.enabled'),
            'registration' => __('vat.settings.registration'),
            'bin' => __('vat.settings.bin'),
            'prices_include_vat' => __('vat.settings.prices_include_vat'),
            'purchase_vat' => __('vat.settings.purchase_vat'),
            'default_rate_id' => __('vat.settings.default_rate'),
            'signer_name' => __('vat.settings.signer_name'),
            'signer_title' => __('vat.settings.signer_title'),
        ];
    }
}
