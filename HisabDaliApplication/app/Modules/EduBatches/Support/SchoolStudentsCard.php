<?php

namespace App\Modules\EduBatches\Support;

use App\Modules\EduStudents\Support\Houses;

/** The card of students of a school or madrasa (M73). Added by hand (batch 43). */
final class SchoolStudentsCard extends StudentsCard
{
    protected const HOUSE = Houses::SCHOOL;
}
