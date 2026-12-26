<?php

namespace App\Modules\FeedDealers\Support;

use App\Models\Business;
use App\Models\ProductCategory;
use App\Models\Unit;
use App\Models\Voucher;
use App\Modules\FeedDealers\Models\FeedDealer;
use App\Modules\Items\Models\Item;
use App\Modules\Ledger\Support\Money;
use App\Modules\Livestock\Models\LivestockRecord;
use App\Modules\Livestock\Support\Records;
use App\Modules\LivestockBooks\Support\Facts;
use App\Modules\PoultryFlocks\Support\Flocks;
use App\Modules\Purchases\Support\PurchaseBook;
use App\Modules\Stock\Support\ItemUnits;
use App\Modules\Stock\Support\Num;
use App\Modules\Stock\Support\StockAccounts;
use App\Support\Audit\Audit;
use Illuminate\Support\Facades\DB;

/**
 * M57.06 Bags taken from a dealer on credit, in one small form: into the
 * store (a purchase, M11; it becomes a cost of a flock when it is given), or
 * straight to one flock (a record of feed bought and owed). Never both, so a
 * bag is a cost once. Added by hand (batch 35).
 */
final class FeedOnCredit
{
    /** What is bought => category of a new item. */
    public const KINDS = ['feed' => 'feed', 'medicine' => 'medicine'];

    /**
     * $data: form_key, done_on, to (store|flock), kind (feed|medicine; straight to a flock only feed), item_id or item_name,
     * bags (string), bag_kg (string; feed), rate (taka of one bag, string), batch_id, note.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws DealerException and those of Livestock, Stock and Vouchers
     */
    public static function write(Business $b, FeedDealer $dealer, array $data, ?string $userId): Voucher|LivestockRecord
    {
        return DB::transaction(function () use ($b, $dealer, $data, $userId) {
            Business::query()->whereKey($b->getKey())->lockForUpdate()->first();
            $total = Num::mulDiv(Num::parse((string) $data['bags'], Num::QTY), Money::toPaisa((string) $data['rate']), 1000);
            $total > 0 || throw new DealerException('sum', [], 'rate');

            return $data['to'] === 'flock' ? self::toFlock($b, $dealer, $data, $total, $userId) : self::toStore($b, $dealer, $data, $total, $userId);
        });
    }

    /** Things of that kind kept in the store: what may be chosen. @return array<string, string> */
    public static function items(Business $b): array
    {
        return Item::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->where('status', Item::ACTIVE)->where('track_stock', true)->where('item_type', '!=', 'service')
            ->whereIn('category_id', ProductCategory::query()->whereIn('key', array_values(self::KINDS))->select('id'))->with(['baseUnit', 'packUnit'])->orderBy('name')->limit(300)->get()
            ->mapWithKeys(fn (Item $i) => [(string) $i->getKey() => $i->name.($i->pack_factor && $i->packUnit ? ' ('.\App\Support\Display::quantity($i->pack_factor).' '.$i->unitSymbol().')' : '')])->all();
    }

    /** @param array<string, mixed> $data */
    private static function toFlock(Business $b, FeedDealer $dealer, array $data, int $total, ?string $userId): LivestockRecord
    {
        $batch = Flocks::running($b)->first(fn ($f) => (string) $f->getKey() === (string) ($data['batch_id'] ?? '')) ?? throw new DealerException('flock', [], 'batch_id');
        $kg = self::kilos($data);

        return Records::write($batch->unit, $batch, 'feed', [
            'form_key' => $data['form_key'], 'done_on' => $data['done_on'], 'name' => self::name($b, $data), 'qty' => Num::format($kg, Num::QTY), 'unit' => 'kg', 'source' => 'bought', 'cost_paisa' => $total, 'pay' => 'due',
            'party_id' => (string) $dealer->party_id, 'note' => $data['note'] ?? null,
        ], $userId);
    }

    /** @param array<string, mixed> $data */
    private static function toStore(Business $b, FeedDealer $dealer, array $data, int $total, ?string $userId): Voucher
    {
        $again = Voucher::withoutGlobalScope('business')->where('business_id', $b->getKey())->where('voucher_type', 'purchase')->where('meta->feed_form_key', (string) $data['form_key'])->first();

        if ($again !== null) {
            return $again;
        }

        StockAccounts::ensureBooks($b);
        $item = self::item($b, $data);
        $pack = $item->pack_unit_id === null ? null : ItemUnits::factor($item, $b, (string) $item->pack_unit_id);
        // Kept by the kilo, or by the maund and other weights; of a thing kept by the bag or piece it is just so many.
        $one = $data['kind'] === 'feed' ? Facts::kilos($item->baseUnit?->key, 1) : null;
        $feed = $one !== null;
        $inPacks = ! $feed || ($one === 1.0 && $pack !== null && $pack === Num::parse((string) $data['bag_kg'], Num::FACTOR));

        if ($inPacks) {
            $line = ['unit_id' => $feed ? $item->pack_unit_id : $item->base_unit_id, 'qty' => (string) $data['bags'], 'rate' => (string) $data['rate']];
            $rounding = 0;
        } else {
            // Bags of another size than the item knows: by the kilo, the price rounded up and the rest taken off, so that the sum is the one he told.
            $kg = (int) round(self::kilos($data) / $one);
            $kg > 0 || throw new DealerException('bag', [], 'bag_kg');
            $rate = intdiv($total * 100 * 1000 + $kg - 1, $kg);
            $line = ['unit_id' => $item->base_unit_id, 'qty' => Num::format($kg, Num::QTY), 'rate' => Num::format($rate, Num::RATE)];
            $rounding = \App\Modules\Purchases\Support\PurchaseMath::amount($kg, $rate) - $total;
        }

        return PurchaseBook::purchase($b, [
            'voucher_date' => $data['done_on'], 'party_id' => (string) $dealer->party_id, 'lines' => [['item_id' => (string) $item->getKey()] + $line], 'discount' => $rounding > 0 ? Num::format($rounding, 2) : '0', 'pay_mode' => 'none', 'notes' => $data['note'] ?? null,
        ], $userId, ['feed_form_key' => (string) $data['form_key']]);
    }

    /** The item that was chosen, or one of this name, or a new one with its bag. @param array<string, mixed> $data */
    private static function item(Business $b, array $data): Item
    {
        $mine = fn () => Item::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->where('status', Item::ACTIVE)->with(['baseUnit', 'packUnit']);

        if (filled($data['item_id'] ?? null)) {
            $item = $mine()->find($data['item_id']);

            return $item !== null && $item->track_stock && $item->item_type !== 'service' ? $item : throw new DealerException('item', [], 'item_id');
        }

        $name = trim((string) ($data['item_name'] ?? ''));
        $name === '' && throw new DealerException('item', [], 'item_id');
        $there = $mine()->whereRaw('lower(name) = ?', [mb_strtolower($name)])->first();

        if ($there !== null) {
            return $there->track_stock && $there->item_type !== 'service' ? $there : throw new DealerException('item_other', ['name' => $name], 'item_name');
        }

        $unit = fn (string $key) => Unit::query()->where('key', $key)->value('id');
        $feed = $data['kind'] === 'feed';
        $item = new Item;
        // "input": used in the farm's own work, not sold.
        $item->forceFill([
            'business_id' => $b->getKey(), 'item_type' => 'input', 'name' => mb_substr($name, 0, 120), 'category_id' => ProductCategory::query()->where('key', self::KINDS[$data['kind']])->value('id') ?? ProductCategory::query()->where('status', 'active')->value('id'),
            'base_unit_id' => $unit($feed ? 'kg' : 'piece'), 'track_stock' => true,
        ] + ($feed && $unit('bag') !== null ? ['pack_unit_id' => $unit('bag'), 'pack_factor' => (string) $data['bag_kg']] : []))->save();
        Audit::record('core.inventory.item.created', $item, summary: (string) __('feed_dealers.audit.item', ['name' => $item->name], 'bn'), meta: ['source' => 'feed_dealer'], business: $b);

        return $item->load(['baseUnit', 'packUnit']);
    }

    /** @param array<string, mixed> $data */
    private static function name(Business $b, array $data): string
    {
        return filled($data['item_id'] ?? null) ? (string) (self::item($b, $data)->name) : (trim((string) ($data['item_name'] ?? '')) ?: (string) __('livestock.records.feed', [], 'bn'));
    }

    /** Kilos in thousandths. @param array<string, mixed> $data */
    private static function kilos(array $data): int
    {
        $kg = Num::mulDiv(Num::parse((string) $data['bags'], Num::QTY), Num::parse((string) ($data['bag_kg'] ?? '0'), Num::QTY), 1000);

        return $kg > 0 ? $kg : throw new DealerException('bag', [], 'bag_kg');
    }
}
