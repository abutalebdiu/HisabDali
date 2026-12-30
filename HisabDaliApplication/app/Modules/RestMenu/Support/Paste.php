<?php

namespace App\Modules\RestMenu\Support;

use App\Models\Business;
use App\Modules\Items\Models\Item;
use App\Modules\RestMenu\Models\RestDishSize;
use App\Support\BanglaInput;

/** M82.01 A menu written as lines: "নাম, দাম" or "নাম, ফুল দাম, হাফ দাম", a comma, a tab or | between. Looked at before anything is saved. Added by hand (batch 46). */
final class Paste
{
    /** @return list<array{name: string, full: ?string, half: ?string, why: ?string}> why: name, price, twice, taken, or null when the row is right */
    public static function read(Business $b, string $text): array
    {
        $names = MenuBook::names($b);
        $rows = $seen = [];

        foreach (array_slice(preg_split('/\R/u', $text) ?: [], 0, (int) MenuSettings::get('paste_max') * 2) as $line) {
            if (trim($line) === '') {
                continue;
            }

            $parts = array_map(trim(...), preg_split('/[,\t|]/u', $line) ?: []);
            $name = (string) preg_replace('/\s+/u', ' ', $parts[0]);
            $full = self::price($parts[1] ?? '');
            $half = ($parts[2] ?? '') === '' ? null : self::price($parts[2]);
            $keys = array_map(Item::normalizeName(...), [$name, ...($half === null ? [] : [MenuBook::itemName($name, ['size' => RestDishSize::HALF])])]);
            $why = match (true) {
                $name === '' || mb_strlen($name) > 90 => 'name',
                $full === null || (($parts[2] ?? '') !== '' && $half === null) || count(array_filter($parts, fn ($p) => $p !== '')) > 3 => 'price',
                isset($seen[$keys[0]]) => 'twice',
                array_intersect_key($names, array_flip($keys)) !== [] => 'taken',
                default => null,
            };
            $seen[$keys[0]] = true;
            $rows[] = ['name' => $name, 'full' => $full, 'half' => $half, 'why' => $why];

            if (count($rows) >= (int) MenuSettings::get('paste_max')) {
                break;
            }
        }

        return $rows;
    }

    /** 180, ১৮০, ১৮০ টাকা, ৳180.50; null for anything else and for nothing. */
    private static function price(string $typed): ?string
    {
        $n = BanglaInput::number(trim((string) preg_replace('/^(৳|tk\.?|taka)|(টাকা|৳|tk\.?|taka|\/-)$/iu', '', trim($typed))));

        return is_string($n) && preg_match('/^\d{1,7}(\.\d{1,2})?$/D', $n) === 1 && (float) $n > 0 && (float) $n <= MenuSettings::get('price_max') ? $n : null;
    }
}
