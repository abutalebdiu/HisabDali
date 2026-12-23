<?php

namespace App\Modules\PriceBoard\Support;

use App\Models\Business;
use App\Models\Operation;
use App\Modules\MarketPrices\Models\PriceSubject;
use App\Modules\MarketPrices\Support\PriceBook;
use App\Modules\PriceBoard\Models\PriceWatch;
use App\Modules\Stock\Models\ProduceItem;
use Illuminate\Support\Collection;

/** M29.02 The prices of a place, own things first. Reads prices only through PriceBook, all things in the same few queries. Added by hand (batch 25). */
final class Board
{
    /** How a thing sold by weight can be shown; null = in the unit people tell it in. */
    public const WEIGHTS = ['kg', 'maund'];

    private const RUNNING = ['planned', 'active', 'harvesting'];

    /** @param Collection<int, PriceSubject> $subjects @param list<string> $own ids of the own things @return list<BoardRow> own things first, then as in the list */
    public static function rows(Collection $subjects, Place $place, ?string $weight = null, array $own = []): array
    {
        $nows = PriceBook::nowMany($subjects->modelKeys(), $place->districtId, $place->upazilaId);
        $nows = array_filter($nows);
        $changes = PriceBook::changes($nows);
        $rows = [];

        foreach ($subjects as $subject) {
            $id = (string) $subject->getKey();
            $rows[] = new BoardRow($subject, self::unit($subject, $weight), $nows[$id] ?? null, $changes[$id] ?? [], in_array($id, $own, true));
        }

        // A stable sort: the order of the list stays inside each half.
        usort($rows, fn (BoardRow $a, BoardRow $b) => $b->own <=> $a->own);

        return $rows;
    }

    public static function unit(PriceSubject $subject, ?string $weight): string
    {
        return $weight !== null && in_array($weight, $subject->units(), true) ? $weight : $subject->unit;
    }

    public static function weight(mixed $value): ?string
    {
        return in_array($value, self::WEIGHTS, true) ? $value : null;
    }

    /**
     * What this business grows, has in stock or follows: ids of the things on
     * the list. A thing with a variety is own when the variety fits or is not
     * known; a thing of the crop alone fits every variety.
     *
     * @param  Collection<int, PriceSubject>  $subjects
     * @return list<string>
     */
    public static function own(Business $business, string $userId, Collection $subjects): array
    {
        $grown = Operation::withoutGlobalScope('business')->where('business_id', $business->getKey())->where('operation_type', Operation::CROP_CYCLE)
            ->whereIn('status', self::RUNNING)->whereNotNull('crop_id')->distinct()->get(['crop_id', 'crop_variety_id']);
        $held = ProduceItem::withoutGlobalScope('business')->where('produce_items.business_id', $business->getKey())->whereNotNull('produce_items.crop_id')
            ->whereExists(fn ($q) => $q->selectRaw('1')->from('item_costs as c')->whereColumn('c.item_id', 'produce_items.item_id')->where('c.qty_on_hand', '>', 0))
            ->get(['crop_id', 'crop_variety_id']);
        $crops = $grown->toBase()->concat($held);
        $followed = PriceWatch::query()->where('user_id', $userId)->where('business_id', $business->getKey())->pluck('price_subject_id')->all();

        return $subjects->filter(fn (PriceSubject $s) => in_array($s->getKey(), $followed, true)
            || ($s->crop_id !== null && $crops->contains(fn ($c) => $c->crop_id === $s->crop_id && ($s->crop_variety_id === null || $c->crop_variety_id === null || $c->crop_variety_id === $s->crop_variety_id))))
            ->modelKeys();
    }
}
