<?php

namespace App\Modules\EduReports\Support;

use App\Modules\EduStudents\Support\Houses;

/** The card of fees of a coaching centre (M74). Added by hand (batch 43). */
final class CoachingFeesCard extends FeesCard
{
    protected const HOUSE = Houses::COACHING;
}
