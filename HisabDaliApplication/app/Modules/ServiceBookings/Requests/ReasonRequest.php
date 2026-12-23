<?php

namespace App\Modules\ServiceBookings\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\ServiceBookings\Support\BookingRules;
use App\Support\FieldRules;

/** M81.05 Why a provider says no or calls off (one of a short list, because the buyer reads it), or why a buyer cancels (may be left out). The route says which list. Added by hand (batch 22). */
class ReasonRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        [$need, $list] = match ($this->route()?->getActionMethod()) {
            'decline' => ['required', BookingRules::DECLINE],
            'callOff' => ['required', BookingRules::CALL_OFF_ALL],
            default => ['nullable', BookingRules::CANCEL],
        };

        return ['reason' => [$need, ...FieldRules::oneOf($list)]];
    }

    public function attributes(): array
    {
        return __('service_booking.fields');
    }
}
