<?php

namespace App\Modules\EduReports\Support;

use App\Modules\EduStudents\Support\Houses;

/** The card of fees of a school or madrasa (M73). Added by hand (batch 43). */
final class SchoolFeesCard extends FeesCard
{
    protected const HOUSE = Houses::SCHOOL;
}
