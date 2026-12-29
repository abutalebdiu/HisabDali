<?php

namespace App\Modules\EduFees\Support\Types;

use App\Modules\EduStudents\Support\Houses;

/** See EduFeeType. Added by hand (batch 44). */
final class TutorFeeType extends EduFeeType
{
    protected function house(): string
    {
        return Houses::TUTOR;
    }
}
