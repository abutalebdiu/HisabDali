<?php

namespace App\Modules\SellerPayouts\Requests;

use App\Modules\OnlinePayments\Requests\MoneySentRequest;
use App\Support\FieldRules;

/** M18.11 A payout was sent: the reference (none when nothing had to be sent) and the day. Added by hand (batch 16). */
class PayoutSentRequest extends MoneySentRequest
{
    public function rules(): array
    {
        return ['reference' => ['nullable', ...FieldRules::shortText(100), 'min:4']] + parent::rules();
    }
}
