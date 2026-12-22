<?php

namespace App\Modules\OrderMessages\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\OrderMessages\Support\OrderEvents;
use Illuminate\Validation\Rule;

/** M22.04 What a seller sends from their own SMS: the ticked events; none = none. Added by hand (batch 15). */
class SellerMessagesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'events' => ['nullable', 'array'],
            'events.*' => ['string', 'distinct', Rule::in(array_keys(OrderEvents::OF_BUYER))],
        ];
    }
}
