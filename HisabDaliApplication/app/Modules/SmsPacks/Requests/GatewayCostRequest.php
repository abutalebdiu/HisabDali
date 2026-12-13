<?php

namespace App\Modules\SmsPacks\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\SmsPacks\Support\SmsPackSettings as S;

/**
 * M24.12 Gateway cost (platform settings sms.*). Added by hand.
 * Cost per segment: rate 0.0000 to 100.0000; masking fee: money 0.00 to
 * 999,999.99 (SRS §7.9 "Gateway cost").
 */
class GatewayCostRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['cost_per_segment_nonmasking', 'cost_per_segment_masking', 'masking_monthly_fee'];
    }

    public function rules(): array
    {
        $rate = ['required', 'numeric', 'decimal:0,4', 'min:0', 'max:'.S::get('cost_max')];

        return [
            'cost_per_segment_nonmasking' => $rate,
            'cost_per_segment_masking' => $rate,
            'masking_monthly_fee' => ['required', 'numeric', 'decimal:0,2', 'min:0', 'max:'.S::get('fee_max')],
        ];
    }

    public function attributes(): array
    {
        return [
            'cost_per_segment_nonmasking' => __('sms_packs.costs.nonmasking'),
            'cost_per_segment_masking' => __('sms_packs.costs.masking'),
            'masking_monthly_fee' => __('sms_packs.costs.fee'),
        ];
    }
}
