<?php

namespace App\Modules\ServiceMembers\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Ledger\Support\Money;
use App\Modules\ServiceMembers\Support\MemberSettings;
use App\Support\FieldRules;
use Illuminate\Validation\Validator;

/** M81.16 The rules of the membership. It cannot be on without a price, or while nothing it gives really exists. Added by hand (batch 48). */
class MemberSettingsRequest extends FormRequest
{
    private const SWITCHES = ['open', 'no_fee', 'provider_off'];

    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['price', 'months'];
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
        return array_fill_keys(self::SWITCHES, ['required', 'boolean']) + [
            'price' => ['nullable', ...FieldRules::money(), 'max:'.MemberSettings::get('price_max')],
            'months' => ['required', ...FieldRules::count(1, (int) MemberSettings::get('months_max'))],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            if (! $this->boolean('open') || $validator->errors()->isNotEmpty()) {
                return;
            }

            if (blank($this->input('price'))) {
                $validator->errors()->add('price', __('service_members.settings.errors.price'));
            }

            if (MemberSettings::gives($this->values()) === []) {
                $validator->errors()->add('open', __('service_members.settings.errors.gives'));
            }
        }];
    }

    /** @return array<string, int|null> */
    public function values(): array
    {
        return array_map(fn (string $key) => (int) $this->boolean($key), array_combine(self::SWITCHES, self::SWITCHES))
            + ['price_paisa' => blank($this->input('price')) ? null : Money::toPaisa((string) $this->input('price')), 'months' => (int) $this->input('months')];
    }

    public function attributes(): array
    {
        return array_intersect_key(__('service_members.settings.fields'), $this->rules());
    }
}
