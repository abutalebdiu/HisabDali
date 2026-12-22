<?php

namespace App\Modules\OrderMessages\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\OrderMessages\Support\OrderEvents;
use Illuminate\Validation\Rule;

/** M22.04 What a buyer wants to hear: the ticked events; none = none. Added by hand (batch 15). */
class BuyerMessagesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'events' => ['nullable', 'array'],
            'events.*' => ['string', 'distinct', Rule::in(OrderEvents::optional())],
        ];
    }
}
