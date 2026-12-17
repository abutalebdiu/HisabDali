<?php

namespace App\Modules\PriceLists\Requests;

use App\Http\Requests\FormRequest;

/**
 * M12.06 Give a customer a price list. The party is checked (business,
 * active, not on the list yet) in PriceLists::addParty. Written by hand
 * (batch 9).
 */
class PriceListPartyRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return ['party_id' => ['required', 'uuid']];
    }

    public function attributes(): array
    {
        return ['party_id' => __('price_lists.parties.party')];
    }
}
