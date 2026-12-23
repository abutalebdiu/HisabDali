<?php

namespace App\Modules\Zakat\Support;

use App\Modules\Stock\Support\Num;

/**
 * M13.19 From the lines of a sheet to the sum: what is ticked is added up,
 * the ticked debts are taken off, the rest is held against the nisab, and
 * from the nisab on the percent is due on all of it. Whole paisa, half up.
 * Without a price of the chosen metal nobody knows whether the nisab is
 * reached, so nothing is said then. Added by hand (batch 26).
 */
final class ZakatMath
{
    /**
     * @param  array<string, mixed>  $content  what a sheet holds
     * @return array{assets: int, debts: int, net: int, nisab: ?int, enough: ?bool, percent: int, due: ?int}
     */
    public static function of(array $content): array
    {
        $sum = fn (string $side) => array_sum(array_map(fn (array $l) => $l['used'] && $l['side'] === $side ? (int) $l['paisa'] : 0, $content['lines'] ?? []));
        $choices = ZakatSettings::choices((array) ($content['choices'] ?? []));
        [$assets, $debts] = [$sum('asset'), $sum('debt')];
        $net = max(0, $assets - $debts);
        $price = (int) ($content['prices'][$choices['nisab']]['paisa'] ?? 0);
        $nisab = $price > 0 ? Weights::atPrice((int) ZakatSettings::get('nisab.'.$choices['nisab']), $price) : null;
        $percent = (int) ZakatSettings::get('rates.'.$choices['rate']);
        $enough = $nisab === null ? null : $net >= $nisab;

        return [
            'assets' => $assets, 'debts' => $debts, 'net' => $net, 'nisab' => $nisab, 'enough' => $enough, 'percent' => $percent,
            'due' => $enough === null ? null : ($enough ? Num::mulDiv($net, $percent, 10000) : 0),
        ];
    }
}
