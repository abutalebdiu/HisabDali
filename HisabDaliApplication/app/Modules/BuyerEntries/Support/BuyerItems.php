<?php

namespace App\Modules\BuyerEntries\Support;

use App\Models\Business;
use App\Models\ProductCategory;
use App\Modules\BuyerEntries\Models\BuyerItemLink;
use App\Modules\Items\Models\Item;
use App\Modules\Ledger\Support\ChartTemplates;
use App\Modules\Ledger\Support\Money;
use App\Modules\SellerOrders\Models\SellerOrderLine;
use App\Modules\Stock\Support\ItemUnits;
use App\Modules\Stock\Support\Num;
use App\Support\Access\Access;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;

/**
 * M17.06 Which of the buyer's own products a bought line goes into, and in
 * which unit and rate. Works only inside BuyerBooks::run(). Added by hand
 * (batch 13).
 *
 *  1. the product this seller's product went into last time (buyer_item_links);
 *  2. else an active product of the buyer with the same name;
 *  3. else a new product, made with the seller's name, category and units.
 *
 * A product fits when it is counted in the same base unit. With the same
 * unit worth the same, the line stays as it was sold (2 bags at ৳1,500); a
 * bag that is another size for the buyer is written in the base unit
 * (50 kg), so the stock is right and the money still is what was paid.
 */
final class BuyerItems
{
    /** @var Collection<int, Item>|null active products of the open business */
    private ?Collection $items = null;

    private string $today;

    public function __construct(private readonly Business $business)
    {
        $this->today = Carbon::now('Asia/Dhaka')->toDateString();
    }

    /**
     * @return array{item: Item, unit_id: string, qty: int, rate: int} qty in thousandths of unit_id, rate in ten-thousandths of a taka
     *
     * @throws BuyerEntryException no_item_right
     */
    public function for(SellerOrderLine $line): array
    {
        $link = BuyerItemLink::query()->where('buyer_business_id', $this->business->getKey())
            ->where('seller_item_id', $line->item_id)->where('unit_id', $line->unit_id)->first();
        $mine = $link === null ? null : Item::query()->where('status', Item::ACTIVE)->find($link->item_id);
        $as = $mine === null ? null : $this->fit($mine, $line);

        if ($as === null) {
            $wanted = Item::normalizeName($line->title());

            foreach ($this->all()->filter(fn (Item $i) => $i->item_type !== 'service' && Item::normalizeName($i->name) === $wanted) as $item) {
                if (($as = $this->fit($item, $line)) !== null) {
                    break;
                }
            }
        }

        $as ??= $this->fit($this->make($line), $line);

        if ($as === null) {
            throw new BuyerEntryException('unit', ['item' => $line->title()]);
        }

        if ($link === null || (string) $link->item_id !== (string) $as['item']->getKey()) {
            ($link ?? new BuyerItemLink)->forceFill([
                'buyer_business_id' => $this->business->getKey(), 'seller_item_id' => $line->item_id, 'unit_id' => $line->unit_id, 'item_id' => $as['item']->getKey(),
            ])->save();
        }

        return $as;
    }

    /** @return array{item: Item, unit_id: string, qty: int, rate: int}|null null when it is counted in another base unit */
    private function fit(Item $mine, SellerOrderLine $line): ?array
    {
        if ((string) $mine->base_unit_id !== (string) $line->item?->base_unit_id) {
            return null;
        }

        if (ItemUnits::factor($mine, $this->business, (string) $line->unit_id, $this->today) === Num::parse((string) $line->factor, Num::FACTOR)) {
            return ['item' => $mine, 'unit_id' => (string) $line->unit_id, 'qty' => Num::parse((string) $line->qty, Num::QTY), 'rate' => (int) $line->rate_paisa * 100];
        }

        $qty = Num::parse((string) $line->qty_base, Num::QTY);
        $rate = Num::mulDiv((int) $line->amount_paisa, 100000, max(1, $qty));

        // Never above what was paid: what rounding leaves is added as a small charge by the caller.
        while ($rate > 0 && Num::amount($qty, $rate) > (int) $line->amount_paisa) {
            $rate--;
        }

        return $qty > 0 ? ['item' => $mine, 'unit_id' => (string) $mine->base_unit_id, 'qty' => $qty, 'rate' => $rate] : null;
    }

    private function make(SellerOrderLine $line): Item
    {
        if (! Access::allows('core.inventory.item.create')) {
            throw new BuyerEntryException('no_item_right', ['item' => $line->title()]);
        }

        $theirs = $line->item;
        $category = ProductCategory::query()->whereKey($theirs->category_id)->where('status', ProductCategory::ACTIVE)->first()
            ?? ProductCategory::query()->where('key', (string) BuyerEntrySettings::get('new_item_category'))->firstOrFail();
        $pack = (string) $line->unit_id !== (string) $theirs->base_unit_id && (string) $line->unit_id === (string) $theirs->pack_unit_id;
        // Seed, fertiliser and feed are for a farm's own work; everybody else buys goods.
        $input = $category->vertical_key === 'agri' && ChartTemplates::templateFor($this->business->type) === 'farm';
        $perBase = Num::mulDiv((int) $line->rate_paisa, 1000000, max(1, Num::parse((string) $line->factor, Num::FACTOR)));

        $item = new Item;
        $item->forceFill([
            'business_id' => $this->business->getKey(),
            'item_type' => $input ? 'input' : 'goods',
            'name' => $this->freeName($line->title(), (string) $line->unit_label, $input ? 'input' : 'goods'),
            'category_id' => $category->getKey(),
            'base_unit_id' => $theirs->base_unit_id,
            'pack_unit_id' => $pack ? $line->unit_id : null,
            'pack_factor' => $pack ? $line->factor : null,
            'buy_price' => $perBase > 0 ? Money::toTaka($perBase) : null,
            'track_stock' => true,
            'is_restricted' => (bool) $category->is_restricted,
            'status' => Item::ACTIVE,
        ])->save();
        $this->all()->push($item);

        return $item;
    }

    /** One active product of a kind per name (BR-M04.02-04): the same name counted in another unit gets the unit behind it. */
    private function freeName(string $name, string $unit, string $type): string
    {
        $name = mb_substr(trim($name), 0, 100);
        $taken = $this->all()->where('item_type', $type)->map(fn (Item $i) => Item::normalizeName($i->name))->flip();

        for ($n = 0, $try = $name; $taken->has(Item::normalizeName($try)); $n++) {
            $try = $name.' ('.mb_substr($unit, 0, 12).($n === 0 ? '' : ' '.($n + 1)).')';
        }

        return $try;
    }

    /** @return Collection<int, Item> */
    private function all(): Collection
    {
        return $this->items ??= Item::query()->where('status', Item::ACTIVE)->with(['baseUnit', 'packUnit'])->orderBy('created_at')->orderBy('id')->get();
    }
}
