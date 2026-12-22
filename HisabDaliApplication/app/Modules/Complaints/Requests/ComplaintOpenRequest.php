<?php

namespace App\Modules\Complaints\Requests;

use App\Modules\Complaints\Models\Complaint;
use App\Support\FieldRules;

/** M20.01 A new complaint: what kind, in words, with pictures. The kinds of an order and of something else differ. Added by hand (batch 15). */
class ComplaintOpenRequest extends ComplaintMessageRequest
{
    public function rules(): array
    {
        return ['kind' => ['required', ...FieldRules::oneOf($this->route('part') !== null ? Complaint::ORDER_KINDS : Complaint::OTHER_KINDS)]] + parent::rules();
    }
}
