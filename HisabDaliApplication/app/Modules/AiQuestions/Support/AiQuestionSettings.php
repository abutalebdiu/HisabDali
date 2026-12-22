<?php

namespace App\Modules\AiQuestions\Support;

/** M36.04 Settings from config('hisabdali.ai_questions.*') with the defaults below. Added by hand (batch 16). */
final class AiQuestionSettings
{
    public const DEFAULTS = [
        'history_days' => 90, 'per_page' => 15, 'max_chars' => 300, 'note_max' => 300, 'rows' => 5, 'choices' => 8,
        'soon_days' => 7, 'default_period' => 'this_month', 'examples' => 6, 'send_per_minute' => 20,
    ];

    public static function get(string $key): mixed
    {
        return config('hisabdali.ai_questions.'.$key) ?? self::DEFAULTS[$key] ?? null;
    }
}
