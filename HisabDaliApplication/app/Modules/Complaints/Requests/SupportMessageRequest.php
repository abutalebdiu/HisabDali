<?php

namespace App\Modules\Complaints\Requests;

use App\Support\FieldRules;

/** M20.01 HisabDali's words: to the buyer, to the seller, or a note only admins see. Added by hand (batch 15). */
class SupportMessageRequest extends ComplaintMessageRequest
{
    public const ASKS = ['buyer', 'seller', 'note'];

    public function rules(): array
    {
        return ['asks' => ['required', ...FieldRules::oneOf(self::ASKS)]] + parent::rules();
    }
}
