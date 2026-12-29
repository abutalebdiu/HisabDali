<?php

namespace App\Modules\MosquePay\Support\Types;

/** EW · school_wage (M73.04): as MosqueWageType, for the teachers and staff of a school or madrasa. [To confirm with the accountant.] Added by hand (batch 43). */
final class SchoolWageType extends MosqueWageType
{
    public function key(): string
    {
        return 'school_wage';
    }

    public function auditPrefix(): string
    {
        return 'education.school.pay.'.$this->key();
    }
}
