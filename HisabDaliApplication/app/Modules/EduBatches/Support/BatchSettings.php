<?php

namespace App\Modules\EduBatches\Support;

/** M74.01 Numbers of the pages of batches and lessons (config hisabdali.edu_batches). No number of students, lessons or hours is proposed. Added by hand (batch 43). */
final class BatchSettings
{
    private const FIXED = [
        // Against a slip of the finger: most seats, days ahead or back something can be planned.
        'seats_max' => 1000,
        'ahead_days' => 1100,
        'back_days' => 1100,
        // Rooms and teachers' subjects offered while typing.
        'rooms_shown' => 30,
        'per_page' => 30,
        // Days ahead shown when a lesson is taken off or moved.
        'days_shown' => 28,
    ];

    public static function get(string $key): mixed
    {
        return config('hisabdali.edu_batches.'.$key) ?? self::FIXED[$key];
    }
}
