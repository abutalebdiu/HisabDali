<?php

namespace App\Modules\MedGoods\Support;

use App\Support\BanglaInput;

/**
 * M83.01 Generic names and strengths written one way, so that "Paracetamol +
 * Caffeine", "caffeine+paracetamol" and "Caffeine  +  Paracetamol" are the
 * same thing to the search. Only spelling is made even: nothing is known here
 * of any medicine. Added by hand (batch 46).
 */
final class MedWords
{
    /** Bangla short forms of measures, the longer ones first. */
    private const MEASURES = ['মিলিগ্রাম' => 'mg', 'মিঃগ্রাঃ' => 'mg', 'মি.গ্রা' => 'mg', 'মিগ্রা' => 'mg', 'মাইক্রোগ্রাম' => 'mcg', 'মিলিলিটার' => 'ml', 'মিলি' => 'ml', 'মি.লি' => 'ml', 'মিঃলিঃ' => 'ml', 'গ্রাম' => 'g', 'µg' => 'mcg', 'μg' => 'mcg'];

    /** Lower case, digits of 0-9, single spaces. */
    public static function plain(?string $words): string
    {
        return mb_strtolower(trim((string) preg_replace('/\s+/u', ' ', (string) BanglaInput::digits((string) $words))));
    }

    /** For the column generic_key; null when nothing was typed. */
    public static function generic(?string $words): ?string
    {
        $parts = self::parts($words);
        sort($parts, SORT_STRING);

        return $parts === [] ? null : mb_substr(implode('+', $parts), 0, 200);
    }

    /**
     * For the column strength_key. The strengths of a combination stand in the
     * order of its parts, so 500+125 of A+B is 125+500 of B+A, and never the
     * same as 125+500 of A+B.
     */
    public static function strength(?string $strength, ?string $generic = null): ?string
    {
        $even = str_replace(array_keys(self::MEASURES), array_values(self::MEASURES), self::plain($strength));
        $of = array_values(array_filter(array_map(fn (string $p) => trim((string) preg_replace('/[\s.,]+$|\s+/u', '', $p), '.'), explode('+', $even)), fn (string $p) => $p !== ''));
        $parts = self::parts($generic);

        if (count($of) > 1 && count($of) === count($parts)) {
            // "500 + 125 mg": the measure stands once, at the end.
            preg_match('/[^\d.]+$/u', end($of), $m) === 1 && $of = array_map(fn (string $p) => preg_match('/^[\d.]+$/', $p) === 1 ? $p.$m[0] : $p, $of);
            array_multisort($parts, SORT_STRING, $of);
        }

        return $of === [] ? null : mb_substr(implode('+', $of), 0, 100);
    }

    /** Brand, strength and form together, for the unique index. */
    public static function same(string $brand, ?string $strengthKey, ?string $form): string
    {
        return mb_substr(self::plain($brand), 0, 150).'|'.$strengthKey.'|'.$form;
    }

    /** @return list<string> */
    private static function parts(?string $words): array
    {
        return array_values(array_filter(array_map(fn (string $p) => trim((string) preg_replace('/\s+/u', ' ', $p), " .,"), preg_split('/\s*[+&]\s*|\s+(?:and|ও)\s+/u', self::plain($words)) ?: []), fn (string $p) => $p !== ''));
    }
}
