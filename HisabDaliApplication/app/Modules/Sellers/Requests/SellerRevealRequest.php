<?php

namespace App\Modules\Sellers\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Sellers\Support\SellerSettings;
use App\Support\FieldRules;

/**
 * M24.05 "পুরো NID ও মোবাইল দেখুন": a reason and a fresh 6-digit code from
 * the admin's authenticator app, as for a user's full mobile number
 * (OI-55, M24.02). Added by hand (batch 10).
 */
class SellerRevealRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['code'];
    }

    protected function textFields(): array
    {
        return ['reveal_reason'];
    }

    public function rules(): array
    {
        [$min, $max] = SellerSettings::reason();
        $rules = ['reveal_reason' => ['required', 'min:'.$min, ...FieldRules::shortText($max)]];

        if (SellerSettings::get('reveal_needs_code')) {
            $rules['code'] = ['required', 'string', 'regex:/^\d{6}$/'];
        }

        return $rules;
    }

    public function attributes(): array
    {
        return ['reveal_reason' => __('sellers.review.reason'), 'code' => __('sellers.reveal.code')];
    }
}
