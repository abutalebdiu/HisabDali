<?php

namespace App\Modules\AdChats\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Classifieds\Support\AdSettings;
use App\Support\FieldRules;

/** M80.05 A price named for an ad, in whole taka, with Bangla or English digits. Added by hand (batch 20). */
class AdPriceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['price'];
    }

    public function rules(): array
    {
        return ['price' => ['required', ...FieldRules::count(1, (int) AdSettings::get('max_price'))]];
    }

    public function paisa(): int
    {
        return (int) $this->validated('price') * 100;
    }

    public function attributes(): array
    {
        return ['price' => __('ad_chat.offer.price')];
    }

    protected function getRedirectUrl(): string
    {
        return parent::getRedirectUrl().'#contact';
    }
}
