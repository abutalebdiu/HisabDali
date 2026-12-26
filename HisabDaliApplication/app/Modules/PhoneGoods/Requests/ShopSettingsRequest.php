<?php

namespace App\Modules\PhoneGoods\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\PhoneGoods\Support\ShopSettings;
use App\Support\FieldRules;

/** M63.01, M63.02 The rules a phone shop sets for numbers and warranties. Added by hand (batch 38). */
class ShopSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // the route asks for the key
    }

    protected function numericFields(): array
    {
        return ['center_days'];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();
        $this->merge(['ask_number' => $this->boolean('ask_number')]);
    }

    public function rules(): array
    {
        return ['ask_number' => ['required', 'boolean'], 'center_days' => ['required', ...FieldRules::count(...ShopSettings::RANGE['center_days'])]];
    }

    public function attributes(): array
    {
        return ['ask_number' => __('phone_goods.settings.ask_number'), 'center_days' => __('phone_goods.settings.center_days')];
    }
}
