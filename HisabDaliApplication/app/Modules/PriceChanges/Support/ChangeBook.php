<?php

namespace App\Modules\PriceChanges\Support;

use App\Models\Business;
use App\Modules\PriceChanges\Models\PriceChange;
use App\Modules\PriceChanges\Models\PriceChangeLine;
use App\Modules\PriceLists\Models\PriceList;
use App\Modules\PriceLists\Models\PriceListLine;
use App\Modules\Quotations\Models\Quotation;
use App\Modules\Quotations\Models\QuotationLine;
use App\Modules\Stock\Support\Num;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * M64.04 Price changes to read: what one means for the goods on hand, for
 * quotations and orders that are out, and every price of one good since when.
 * Added by hand (batch 39).
 */
final class ChangeBook
{
    /** Quotations and orders with prices already told and goods still to come. */
    public const OUT = [Quotation::SENT, Quotation::ACCEPTED, Quotation::ORDERED, Quotation::PART_INVOICED];

    /** What the goods of a line on hand are worth more (or less) at the selling price, in paisa. */
    public static function worthMore(PriceChangeLine $l): int
    {
        $diff = $l->skipped || $l->heldBack('sell') ? null : $l->sellDiff();
        $stock = Num::parse($l->stock_qty !== null ? (string) $l->stock_qty : number_format((float) $l->item?->stockQty(), 3, '.', ''), Num::QTY);

        return $diff === null || $stock <= 0 ? 0 : Num::mulDiv($stock, $diff * 1000, $l->factorSteps());
    }

    /** @param Collection<int, PriceChangeLine> $lines */
    public static function worthMoreAll(Collection $lines): int
    {
        return (int) $lines->sum(self::worthMore(...));
    }

    /** Would these goods be sold below what they cost to buy again? Prices in paisa of one unit. */
    public static function below(?int $newBuy, ?int $newSell, ?int $oldBuy, ?int $oldSell): bool
    {
        [$buy, $sell] = [$newBuy ?? $oldBuy, $newSell ?? $oldSell];

        return $buy !== null && $sell !== null && $sell > 0 && $sell < $buy;
    }

    /**
     * Quotations sent or accepted and orders not billed yet with these goods,
     * the newest first: their prices stay.
     *
     * @param  list<string>  $itemIds
     * @return Collection<int, Quotation>
     */
    public static function quotes(Business $b, array $itemIds): Collection
    {
        return Quotation::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->whereIn('status', self::OUT)
            ->whereIn('id', QuotationLine::query()->withoutGlobalScope('business')->whereIn('item_id', $itemIds)->whereColumn('invoiced_qty', '<', 'qty')->select('quotation_id'))
            ->with('party')->orderByDesc('quote_date')->orderByDesc('created_at')->limit((int) ChangeSettings::get('quotes_max'))->get();
    }

    /** Other price lists with these goods (dealers, wholesale, one customer's): those prices are changed by hand. @param list<string> $itemIds @return Collection<int, PriceList> */
    public static function otherLists(Business $b, array $itemIds): Collection
    {
        $usual = PriceChanges::usualList($b);

        return PriceList::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->validOn(PriceChanges::today())->when($usual !== null, fn ($q) => $q->whereKeyNot($usual->getKey()))
            ->whereIn('id', PriceListLine::query()->withoutGlobalScope('business')->whereIn('item_id', $itemIds)->select('price_list_id'))->orderBy('name')->get();
    }

    /**
     * Lines of changes that hold or held, the newest first; with change.party, item, unit.
     * $f: item, party, brand, from, to.
     *
     * @param  array<string, ?string>  $f
     * @return Builder<PriceChangeLine>
     */
    public static function lines(Business $b, array $f): Builder
    {
        return PriceChangeLine::query()->withoutGlobalScope('business')->select('price_change_lines.*')->join('price_changes as c', 'c.id', '=', 'price_change_lines.price_change_id')->where('price_change_lines.business_id', $b->getKey())->where('c.state', PriceChange::APPLIED)
            ->when($f['item'] ?? null, fn ($q, $v) => $q->where('price_change_lines.item_id', $v))->when($f['party'] ?? null, fn ($q, $v) => $q->where('c.party_id', $v))->when($f['brand'] ?? null, fn ($q, $v) => $q->whereRaw('lower(c.brand) = ?', [mb_strtolower($v)]))
            ->when($f['from'] ?? null, fn ($q, $v) => $q->where('c.holds_from', '>=', $v))->when($f['to'] ?? null, fn ($q, $v) => $q->where('c.holds_from', '<=', $v))
            ->with(['change.party', 'item.baseUnit', 'unit'])->orderByDesc('c.holds_from')->orderByDesc('c.applied_at')->orderBy('price_change_lines.line_no');
    }

    /**
     * How far the price of one good moved in a year, in its newest unit.
     *
     * @param  Collection<int, PriceChangeLine>  $lines  of one item, the newest first
     * @return array{unit: string, buy: ?array{was: int, now: int}, sell: ?array{was: int, now: int}}|null
     */
    public static function year(Collection $lines): ?array
    {
        if ($lines->isEmpty()) {
            return null;
        }

        $ago = CarbonImmutable::now('Asia/Dhaka')->subYear()->toDateString();
        $to = $lines->first();
        $out = ['unit' => $to->unitWord()];

        foreach (['buy', 'sell'] as $of) {
            $with = $lines->filter(fn (PriceChangeLine $l) => $l->{'new_'.$of.'_paisa'} !== null)->values();
            $in = fn (?int $paisa, PriceChangeLine $l) => $paisa === null ? null : Num::mulDiv($paisa, $to->factorSteps(), $l->factorSteps());
            // The price that held a year ago; when nothing is written of then, the one before the first change since.
            $then = $with->first(fn (PriceChangeLine $l) => $l->change->holds_from->toDateString() <= $ago);
            $first = $with->last();
            $was = $then !== null ? $in($then->{'new_'.$of.'_paisa'}, $then) : ($first === null ? null : $in($first->{'old_'.$of.'_paisa'}, $first));
            $now = $with->isEmpty() ? null : $in($with->first()->{'new_'.$of.'_paisa'}, $with->first());
            $out[$of] = $was === null || $was <= 0 || $now === null ? null : ['was' => $was, 'now' => $now];
        }

        return $out;
    }

    /** The last change of one good, or null. */
    public static function last(Business $b, string $itemId): ?PriceChangeLine
    {
        return self::lines($b, ['item' => $itemId])->first();
    }

    /** "+2.5%", "−1%", "0%". */
    public static function percent(int $was, int $now): string
    {
        if ($was <= 0) {
            return '';
        }

        $bp = Num::mulDiv($now - $was, 10000, $was);

        return ($bp > 0 ? '+' : ($bp < 0 ? '−' : '')).\App\Support\Display::number(rtrim(rtrim(Num::format(abs($bp), 2), '0'), '.')).'%';
    }
}
