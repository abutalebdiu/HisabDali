<?php

namespace App\Modules\EduFees\Support\Types;

use App\Modules\EduStudents\Support\Houses;

/** See EduFeeType. Added by hand (batch 43). */
final class CoachingFeeType extends EduFeeType
{
    protected function house(): string
    {
        return Houses::COACHING;
    }
}
