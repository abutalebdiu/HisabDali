<?php

namespace App\Modules\DuesAssist\Support;

/** M36.05 Settings from config('hisabdali.dues_assist.*') with the defaults below. Added by hand (batch 15). */
final class DuesAssistSettings
{
    public const DEFAULTS = [
        // Points, to put the customers in order: the most for the largest due, for a due of full_days, and what is added for each fact.
        'points' => ['amount' => 40, 'age' => 30, 'broken' => 20, 'late' => 10, 'over' => 10],
        'full_days' => 90,
        // Reminded within so many days: wait before the next one.
        'wait_days' => 7,
        // The tone offered first: firm from so many days or after a promise not kept, plain from so many.
        'tone_days' => ['firm' => 90, 'plain' => 30],
        // How far ahead a promise may be, days.
        'promise_days' => 180,
        // Characters of a message: what the AI is asked to keep to, and the least and most that may be sent.
        'ai_chars' => 180,
        'chars' => [10, 500],
        // What the person may add for the AI.
        'extra_chars' => 200,
        // Customers on the page.
        'shown' => 200,
        // Words the AI's message must not have: no threats.
        'not_allowed' => ['মামলা', 'পুলিশ', 'থানা', 'উকিল', 'জেল', 'police', 'court', 'lawyer'],
    ];

    public static function get(string $key): mixed
    {
        return config('hisabdali.dues_assist.'.$key) ?? data_get(self::DEFAULTS, $key);
    }
}
