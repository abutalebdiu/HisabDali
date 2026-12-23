<?php

namespace App\Modules\ServiceBoard\Support;

/** M81.15 From when something needs a hand; config('hisabdali.services.board.<key>') may say something else. Added by hand (batch 23). */
final class BoardRules
{
    private const FIXED = [
        // A quote waits so many hours for the buyer; a bill is unpaid for so many days.
        'quote_hours' => 2,
        'bill_days' => 3,
        // A request is marked when so few minutes are left to answer.
        'soon_minutes' => 10,
        // Minutes an admin can add for the provider to answer.
        'prolong' => [15, 30, 60, 120, 240],
        // A booking that lapsed can be opened again for so many days.
        'open_again_days' => 3,
        // Letters of a reason or a note (least, most).
        'words' => [5, 300],
        'per_page' => 30,
    ];

    public static function get(string $key): mixed
    {
        return config('hisabdali.services.board.'.$key, self::FIXED[$key] ?? null);
    }
}
