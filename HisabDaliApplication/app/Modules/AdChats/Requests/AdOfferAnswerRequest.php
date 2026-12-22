<?php

namespace App\Modules\AdChats\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\AdChats\Support\AdOffers;
use App\Modules\Classifieds\Support\AdSettings;
use App\Support\FieldRules;

/** M80.05 The poster's answer to a price: yes, no, or another price in whole taka. Added by hand (batch 20). */
class AdOfferAnswerRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['other'];
    }

    public function rules(): array
    {
        return ['answer' => ['required', ...FieldRules::oneOf(AdOffers::ANSWERS)], 'other' => ['nullable', 'exclude_unless:answer,other', 'required_if:answer,other', ...FieldRules::count(1, (int) AdSettings::get('max_price'))]];
    }

    public function otherPaisa(): ?int
    {
        $other = $this->validated('other');

        return $other === null ? null : (int) $other * 100;
    }

    public function attributes(): array
    {
        return ['answer' => __('ad_chat.offer.answer'), 'other' => __('ad_chat.offer.other_price')];
    }

    public function messages(): array
    {
        return ['other.required_if' => __('ad_chat.errors.other_missing')];
    }
}
