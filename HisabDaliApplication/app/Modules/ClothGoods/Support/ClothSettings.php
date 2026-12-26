<?php

namespace App\Modules\ClothGoods\Support;

/** M62.01 Settings of clothes (config hisabdali.cloth_goods) with what holds when one is missing. Added by hand (batch 37). */
final class ClothSettings
{
    /** Sizes offered to tick, by group: letters, numbers, kids. @return array<string, list<string>> */
    public static function sizes(): array
    {
        return array_map(fn ($list) => array_values(array_map(strval(...), (array) $list)), (array) config('hisabdali.cloth_goods.sizes', ['letters' => ['S', 'M', 'L', 'XL', 'XXL']]));
    }

    /** Most items made at one press. */
    public static function most(): int
    {
        return max(1, (int) config('hisabdali.cloth_goods.most_at_once', 60));
    }

    /** Days without a sale after which something in stock is called slow. */
    public static function slowDays(): int
    {
        return max(1, (int) config('hisabdali.cloth_goods.slow_days', 60));
    }
}
