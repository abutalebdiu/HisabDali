<?php

namespace App\Modules\MosquePay\Support\Types;

/** EY · school_wage_pay (M73.04): as MosqueWagePayType, for the teachers and staff of a school or madrasa. [To confirm with the accountant.] Added by hand (batch 43). */
final class SchoolWagePayType extends MosqueWagePayType
{
    public function key(): string
    {
        return 'school_wage_pay';
    }

    public function auditPrefix(): string
    {
        return 'education.school.pay.'.$this->key();
    }
}
