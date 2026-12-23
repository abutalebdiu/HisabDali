<?php

namespace App\Modules\LivestockBooks\Support;

use App\Modules\LivestockBooks\Models\LivestockTradeLine;
use App\Support\Display;

/** M30.02 What went or came, in words. Added by hand (batch 25). */
final class TradeWords
{
    /** "রুই ২০ কেজি", "১২টি, ২৪ কেজি", "দুধ ১০ লিটার". @param LivestockTradeLine|array<string, mixed> $line */
    public static function line(LivestockTradeLine|array $line, ?string $locale = null): string
    {
        $t = fn (string $key, array $values = []) => (string) __('livestock_books.'.$key, $values, $locale);
        $get = fn (string $key) => is_array($line) ? ($line[$key] ?? null) : $line->{$key};
        $name = $get('what') === LivestockTradeLine::HEADS ? $get('name') : ($get('name') ?: $t('what.'.$get('what')));
        $qty = $get('qty') === null ? null : Display::quantity((float) $get('qty')).' '.$t('units.'.$get('unit'));
        $heads = $get('heads') === null ? null : $t('n_heads', ['n' => Display::number((int) $get('heads'))]);

        return trim(($name ? $name.' ' : '').implode(', ', array_filter([$heads, $qty])));
    }
}
