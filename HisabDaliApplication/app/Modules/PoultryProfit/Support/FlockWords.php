<?php

namespace App\Modules\PoultryProfit\Support;

use App\Modules\Ledger\Support\Money;
use App\Support\Display;

/** M57.05 The numbers of FlockResult in words, the same on the page, on paper and in Excel; null where there is nothing to say. Added by hand (batch 35). */
final class FlockWords
{
    /** Kinds of numbers in the order they are read. */
    public const GROUPS = [
        'birds' => ['use', 'days', 'came', 'dead', 'sold_n', 'alive', 'avg_kg', 'avg_price'],
        'feed' => ['feed_kg', 'fcr', 'feed_per', 'live_kg', 'eggs', 'laid', 'egg_cost'],
        'cost' => ['bought', 'feed', 'care', 'other', 'cost'],
        'income' => ['birds', 'eggs_money', 'litter', 'rest', 'income'],
        'left' => ['profit', 'per_bird', 'per_day'],
    ];

    /** Sums a table shows in bold. */
    public const BOLD = ['cost', 'income', 'profit'];

    /** @param array<string, mixed> $r FlockResult::of() @return array<string, ?string> */
    public static function cells(array $r): array
    {
        $n = fn (int|float|null $v) => $v === null ? null : Display::quantity($v);
        $t = fn (string $key, array $values) => (string) __('poultry_profit.said.'.$key, $values);
        $taka = fn (?int $paisa) => $paisa === null || $paisa === 0 ? null : Money::signed($paisa);
        $h = $r['heads'];
        $m = $r['money'];

        return [
            'use' => (string) __('poultry_flocks.uses.'.$r['use']), 'days' => $t($r['running'] ? 'running' : 'ended', ['n' => $n($r['days'])]), 'came' => $t('birds', ['n' => $n($h->in)]),
            'dead' => $h->dead < 1 ? null : $t('dead', ['n' => $n($h->dead), 'pct' => $n($r['dead_pct'])]), 'sold_n' => $r['birds']['heads'] < 1 ? null : $t('birds', ['n' => $n($r['birds']['heads'])]).($r['birds']['kg'] ? ', '.$t('kg', ['n' => $n($r['birds']['kg'])]) : ''),
            'alive' => $h->alive < 1 ? null : $t('birds', ['n' => $n($h->alive)]), 'avg_kg' => $r['birds']['avg_kg'] === null ? null : $t('kg', ['n' => $n($r['birds']['avg_kg'])]), 'avg_price' => $r['birds']['avg_price'] === null ? null : $t('per_kg', ['taka' => Money::show($r['birds']['avg_price'])]),
            'feed_kg' => $r['feed']['kg'] === null ? null : $t($r['feed']['unknown'] ? 'feed_part' : 'feed', ['kg' => $n($r['feed']['kg']), 'bags' => $n($r['feed']['bags'])]), 'fcr' => $r['fcr'],
            'feed_per' => $r['live']['feed'] === null ? null : $t('kg', ['n' => $n($r['live']['feed'])]),
            'live_kg' => $r['live']['paisa'] === null ? null : Money::show($r['live']['paisa']), 'eggs' => $r['eggs']['good'] < 1 ? null : $t('eggs', ['n' => $n($r['eggs']['good'])]), 'laid' => $r['eggs']['share'] === null ? null : $t('laid', ['n' => $n($r['eggs']['share'])]),
            'egg_cost' => $r['eggs']['cost'] === null ? null : Money::show($r['eggs']['cost']),
            'bought' => $taka($m['bought']), 'feed' => $taka($m['feed']), 'care' => $taka($m['care']), 'other' => $taka($m['other']), 'cost' => Money::signed($m['cost']),
            'birds' => $taka($r['parts']['birds']), 'eggs_money' => $taka($r['parts']['eggs']), 'litter' => $taka($r['parts']['litter']), 'rest' => $taka($r['parts']['rest']), 'income' => Money::signed($m['income']),
            'profit' => Money::signed($r['profit']), 'per_bird' => $r['per_bird'] === null ? null : Money::signed($r['per_bird']), 'per_day' => Money::signed($r['per_day']),
        ];
    }

    /** What is not there yet, so that the numbers are not taken for more than they are. @param array<string, mixed> $r @return list<string> */
    public static function missing(array $r): array
    {
        // Nothing can be weighed any more once the flock is gone.
        $needs = $r['live']['feed'] === null ? $r['needs'] : array_values(array_diff($r['needs'], [(string) __('livestock_books.facts_need.start')]));

        if ($r['live']['need'] !== null) {
            $needs[] = (string) __('livestock_books.facts_need.'.$r['live']['need']);
        }
        if ($r['money']['feed'] === 0 && $r['feed']['kg'] !== null) {
            $needs[] = (string) __('poultry_profit.need.feed_money');
        }
        if ($r['money']['bought'] === 0) {
            $needs[] = (string) __('poultry_profit.need.chicks');
        }

        return array_values(array_unique($needs));
    }
}
