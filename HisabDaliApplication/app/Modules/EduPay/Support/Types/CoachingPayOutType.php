<?php

namespace App\Modules\EduPay\Support\Types;

use App\Modules\MosquePay\Support\Types\MosqueWagePayType;

/** CS · coaching_pay_out (coaching_pay_out.v1, M74.04): money given to a teacher of a coaching centre: Dr 2020 the teacher / Cr cash, bank or wallet. [To confirm with the accountant.] Added by hand (batch 44). */
final class CoachingPayOutType extends MosqueWagePayType
{
    public function key(): string
    {
        return 'coaching_pay_out';
    }

    public function auditPrefix(): string
    {
        return 'education.coaching.pay.'.$this->key();
    }
}
