<?php

namespace App\Modules\ServiceRatings\Support;

/** M81.12 The hourly job: ratings whose time is over open, pauses whose day has come end. Until it runs nothing is wrong: a pause is over by its own clock. Added by hand (batch 24). */
final class RatingJob
{
    /** @return array{opened: int, ended: int} */
    public static function run(): array
    {
        return ['opened' => Ratings::openDue(), 'ended' => Standing::endDue()];
    }
}
