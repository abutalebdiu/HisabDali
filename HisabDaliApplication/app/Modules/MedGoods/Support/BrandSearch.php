<?php

namespace App\Modules\MedGoods\Support;

use App\Models\Business;
use App\Modules\FeedGoods\Support\Goods;
use App\Modules\MedGoods\Models\MedDetail;
use Illuminate\Support\Collection;

/**
 * M83.01 "By generic": what was looked for, and under it the other brands of
 * the same generic, one block for each strength and form. Blocks that hold
 * something found stand first, the others are marked as another strength or
 * form; in a block what is in the shop stands on top. It shows only what the
 * shop has written itself: which medicine may take the place of which is for a
 * doctor or pharmacist. A fixed number of queries. Added by hand (batch 46).
 */
final class BrandSearch
{
    /**
     * @return list<array{generic: string, key: ?string, blocks: list<array{strength: string, form: string, found: bool, rows: list<array{med: MedDetail, found: bool, left: float, next: ?string, over: float}>, more: int}>}>
     */
    public static function look(Business $b, string $q): array
    {
        return self::groups($b, Medicines::search($b, $q, (int) MedSettings::get('search_most')));
    }

    /** Other brands of one medicine, for its own page. @return list<array<string, mixed>> as look() */
    public static function around(Business $b, MedDetail $med): array
    {
        return $med->generic_key === null ? [] : self::groups($b, collect([$med]));
    }

    /** @param Collection<int, MedDetail> $found @return list<array<string, mixed>> */
    private static function groups(Business $b, Collection $found): array
    {
        if ($found->isEmpty()) {
            return [];
        }

        $hit = $found->mapWithKeys(fn (MedDetail $m) => [(string) $m->item_id => true])->all();
        $all = $found->concat(Medicines::ofGeneric($b, $found->pluck('generic_key')->filter()->unique()->values()->all()))->unique('item_id');
        $days = Goods::days($b, $all->pluck('item_id')->map(strval(...))->values()->all());
        $rows = $all->map(function (MedDetail $m) use ($hit, $days) {
            $d = $days[(string) $m->item_id] ?? ['next' => null, 'over' => 0.0];

            // What is out of date does not count as "in the shop": it cannot be sold.
            return ['med' => $m, 'found' => isset($hit[(string) $m->item_id]), 'left' => max(0.0, round($m->item->stockQty() - $d['over'], 3)), 'next' => $d['next'], 'over' => $d['over']];
        });
        $most = (int) MedSettings::get('brands_most');

        // A medicine without a generic stands alone.
        return $rows->groupBy(fn (array $r) => $r['med']->generic_key ?? 'i:'.$r['med']->item_id)->map(function (Collection $of) use ($most) {
            $first = $of->first(fn (array $r) => $r['found'])['med'];
            $blocks = $of->groupBy(fn (array $r) => $r['med']->strength_key.'|'.$r['med']->form)->map(function (Collection $same) use ($most) {
                $sorted = $same->sort(fn (array $x, array $y) => [$x['left'] <= 0, ! $x['found'], mb_strtolower($x['med']->item->name)] <=> [$y['left'] <= 0, ! $y['found'], mb_strtolower($y['med']->item->name)])->values();
                $said = ($same->firstWhere('found', true) ?? $sorted[0])['med'];

                return ['strength' => (string) $said->strength, 'form' => $said->formLabel(), 'found' => $same->contains('found', true), 'rows' => $sorted->take($most)->all(), 'more' => max(0, $sorted->count() - $most)];
            })->sort(fn (array $x, array $y) => [! $x['found'], $x['rows'][0]['left'] <= 0] <=> [! $y['found'], $y['rows'][0]['left'] <= 0])->values()->all();

            return ['generic' => (string) $first->generic, 'key' => $first->generic_key, 'blocks' => $blocks];
        })->values()->all();
    }
}
