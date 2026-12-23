<?php

namespace App\Modules\CropPhotos\Support;

use App\Modules\CropPhotos\Models\CropPhoto;

/**
 * M27.01 Reads the answer of the AI: up to three keys, each only when it was
 * in the list the AI was given; everything else is dropped. Added by hand
 * (batch 25).
 */
final class Guesses
{
    private const MOST = 3;

    /**
     * @param  array<string, mixed>|null  $json
     * @param  list<string>  $keys  the keys that were offered
     * @return array{state: string, guesses: list<array{key: string, sure: string, seen: string}>}
     */
    public static function read(?array $json, array $keys): array
    {
        $result = is_string($json['result'] ?? null) ? $json['result'] : '';

        if ($result === 'bad_picture') {
            return ['state' => CropPhoto::BAD_PICTURE, 'guesses' => []];
        }

        $guesses = [];

        foreach ($result === 'none' || ! is_array($json['guesses'] ?? null) ? [] : $json['guesses'] as $row) {
            $key = is_array($row) && is_string($row['key'] ?? null) ? trim($row['key']) : '';

            if (! in_array($key, $keys, true) || isset($guesses[$key])) {
                continue;
            }

            $sure = in_array($row['sure'] ?? null, CropPhoto::SURE, true) ? (string) $row['sure'] : CropPhoto::LOW;
            $guesses[$key] = ['key' => $key, 'sure' => $sure, 'seen' => GuessWords::clean($row['seen'] ?? null)];
        }

        // The likeliest first, as many as the page shows.
        $guesses = array_values($guesses);
        usort($guesses, fn (array $a, array $b) => array_search($b['sure'], CropPhoto::SURE, true) <=> array_search($a['sure'], CropPhoto::SURE, true));
        $guesses = array_slice($guesses, 0, self::MOST);

        return ['state' => $guesses === [] ? CropPhoto::NONE : CropPhoto::GUESSED, 'guesses' => $guesses];
    }
}
