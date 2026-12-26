<?php

namespace App\Modules\Serials\Support;

use App\Modules\PhoneGoods\Models\PhoneGood;
use App\Support\BanglaInput;

/**
 * M63.01 Numbers typed or scanned into one big field: one on a line, or with
 * commas or spaces between them; "35 209900 176148 1" on a line of its own is
 * one IMEI. Added by hand (batch 38).
 */
final class SerialText
{
    /** @return list<list<string>> the numbers of each line that has some */
    public static function lines(?string $text): array
    {
        $out = [];

        foreach (preg_split('/\R/u', (string) BanglaInput::digits((string) $text)) ?: [] as $line) {
            $whole = Serials::clean($line);

            if ($whole === null) {
                continue;
            }

            $out[] = preg_match('/^\d{15}$/', $whole) === 1 ? [$whole] : array_values(array_filter(array_map(Serials::clean(...), preg_split('/[\s,;،|\/]+/u', $line) ?: [])));
        }

        return $out;
    }

    /** Every number once, in order. @return list<string> */
    public static function all(?string $text): array
    {
        return array_values(array_unique(array_merge([], ...self::lines($text))));
    }

    /**
     * As Serials::add takes them. A phone with two IMEIs has both on one line,
     * or ($pairs) on two lines one after the other, as a scanner writes them.
     *
     * @return list<array{number: string, number2: ?string, anyway: bool}>
     */
    public static function rows(PhoneGood $good, ?string $text, bool $pairs = false, bool $anyway = false): array
    {
        $lines = self::lines($text);

        if ($good->two_numbers && $pairs) {
            $lines = array_chunk(array_merge([], ...$lines), 2);
        }

        $rows = [];

        foreach ($lines as $line) {
            foreach ($good->two_numbers && count($line) <= 2 ? [$line] : array_chunk($line, 1) as $one) {
                $rows[] = ['number' => $one[0], 'number2' => $one[1] ?? null, 'anyway' => $anyway];
            }
        }

        return $rows;
    }
}
