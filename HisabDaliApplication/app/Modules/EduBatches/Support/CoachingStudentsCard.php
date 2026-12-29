<?php

namespace App\Modules\EduBatches\Support;

use App\Modules\EduStudents\Support\Houses;

/** The card of students of a coaching centre (M74). Added by hand (batch 43). */
final class CoachingStudentsCard extends StudentsCard
{
    protected const HOUSE = Houses::COACHING;
}
