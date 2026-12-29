<?php

namespace App\Modules\MosquePay\Support\Types;

/** HW · chamber_wage (M76.03): as MosqueWageType, for the assistants of a doctor's chamber. [To confirm with the accountant.] Added by hand (batch 44). */
final class ChamberWageType extends MosqueWageType
{
    public function key(): string
    {
        return 'chamber_wage';
    }

    public function auditPrefix(): string
    {
        return 'health.chamber.pay.'.$this->key();
    }
}
