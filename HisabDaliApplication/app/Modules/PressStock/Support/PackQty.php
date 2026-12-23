<?php

namespace App\Modules\PressStock\Support;

use App\Modules\Items\Models\Item;
use App\Modules\Stock\Support\Num;
use App\Support\Display;

/** M46.04 "৩ রিম ১২০ শিট": whole packs, then the rest in the base unit. Quantities are thousandths of the base unit. Added by hand (batch 29). */
final class PackQty
{
    public static function text(Item $item, int $milli): string
    {
        $sign = $milli < 0 ? '−' : '';
        [$packs, $rest] = self::split($item, abs($milli));
        $parts = [];
        $packs > 0 && $parts[] = Display::quantity($packs).' '.$item->packSymbol();
        ($rest > 0 || $packs === 0) && $parts[] = Display::quantity(Num::format($rest, Num::QTY)).' '.$item->unitSymbol();

        return $sign.implode(' ', $parts);
    }

    /** Whole packs and what is over. @return array{0: int, 1: int} */
    public static function split(Item $item, int $milli): array
    {
        $pack = self::pack($item);

        return $pack === 0 ? [0, $milli] : [intdiv($milli, $pack), $milli % $pack];
    }

    /** How much a pack holds; 0 for an item without one. */
    public static function pack(Item $item): int
    {
        return $item->pack_unit_id && (float) $item->pack_factor > 0 ? Num::parse((string) $item->pack_factor, Num::QTY) : 0;
    }

    /** Counted in whole things (sheets, plates), not by weight. */
    public static function whole(Item $item): bool
    {
        return $item->baseUnit?->dimension === 'count';
    }

    /** For a form box, without zeros at the end. */
    public static function box(int $milli): string
    {
        $text = Num::format($milli, Num::QTY);

        return $milli === 0 ? '' : (str_contains($text, '.') ? rtrim(rtrim($text, '0'), '.') : $text);
    }
}
