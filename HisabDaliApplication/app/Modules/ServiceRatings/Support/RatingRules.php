<?php

namespace App\Modules\ServiceRatings\Support;

/** M81.12 Fixed numbers of ratings and marks; config('hisabdali.services.rating.<key>') may say something else. What the admin changes is in ServiceSettings. Added by hand (batch 24). */
final class RatingRules
{
    private const FIXED = [
        // Letters of the buyer's words and of the provider's answer; of a reporter's, an objector's and an admin's words (least, most).
        'body' => 300,
        'answer' => 500,
        'note' => [5, 500],
        'objection' => [5, 300],
        // Days in which one can object to a mark, and in which a buyer can say that they had not asked to call it off.
        'object_days' => 14,
        'deny_days' => 7,
        // Steps of so many days back lead to the next one: a word, a pause, a longer pause, a stop.
        'ladder_days' => 90,
        'per_page' => 20,
        // On the provider's page before "see all".
        'on_page' => 5,
        // The most days a pause by an admin can last.
        'pause_most' => 90,
    ];

    public static function get(string $key): mixed
    {
        return config('hisabdali.services.rating.'.$key, self::FIXED[$key] ?? null);
    }
}
