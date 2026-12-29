<?php

namespace App\Modules\MosquePay\Support\Types;

/** CM · chamber_wage_pay (M76.03): as MosqueWagePayType, for the assistants of a doctor's chamber. [To confirm with the accountant.] Added by hand (batch 44). */
final class ChamberWagePayType extends MosqueWagePayType
{
    public function key(): string
    {
        return 'chamber_wage_pay';
    }

    public function auditPrefix(): string
    {
        return 'health.chamber.pay.'.$this->key();
    }
}
