<?php

namespace App\Modules\SalonSupplies\Support;

use App\Models\Business;
use App\Modules\Items\Models\Item;
use App\Modules\SalonServices\Models\SalonService;
use App\Modules\SalonSupplies\Models\ServiceSupply;
use App\Modules\Stock\Support\ItemUnits;
use App\Modules\Stock\Support\Num;
use App\Support\Audit\Audit;
use App\Support\Display;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M42.05 The only writer of salon_service_supplies: what a service uses up on
 * average, in a unit the item can be measured in (ml of a litre, gram of a
 * kilo, piece). Nothing is known at the start; the salon writes it. Added by
 * hand (batch 26).
 */
final class Recipes
{
    /** Items that can be used on a customer: kept in the stock, no service, not archived. @return Collection<int, Item> */
    public static function items(Business $business): Collection
    {
        return Item::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('item_type', '!=', 'service')->where('track_stock', true)->where('status', Item::ACTIVE)->with(['baseUnit', 'packUnit'])->orderBy('name')->limit((int) SupplySettings::get('items_max'))->get();
    }

    /** @return Collection<int, ServiceSupply> */
    public static function of(SalonService $service): Collection
    {
        return ServiceSupply::query()->withoutGlobalScope('business')->where('service_id', $service->getKey())->with(['item.baseUnit', 'item.packUnit', 'unit'])->orderBy('created_at')->orderBy('id')->get();
    }

    /** For many services at once, by service id. @param list<string> $ids @return Collection<string, Collection<int, ServiceSupply>> */
    public static function many(Business $business, array $ids): Collection
    {
        return ServiceSupply::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->whereIn('service_id', $ids)->with(['item.baseUnit', 'item.packUnit', 'unit'])->orderBy('created_at')->orderBy('id')->get()->groupBy(fn (ServiceSupply $r) => (string) $r->service_id);
    }

    /**
     * The whole list of a service; what is not in it is gone. Bills that were written keep what they took.
     *
     * @param  array<int, array{item_id: string, qty: string, unit_id: ?string}>  $rows  by the number of the row in the form
     *
     * @throws SupplyException item, same_item, unit, too_little
     */
    public static function save(SalonService $service, array $rows, string $userId): void
    {
        DB::transaction(function () use ($service, $rows, $userId) {
            $business = Business::query()->findOrFail($service->business_id);
            SalonService::query()->withoutGlobalScope('business')->whereKey($service->getKey())->lockForUpdate()->firstOrFail();
            $seen = [];

            foreach ($rows as $i => $row) {
                [$item, $unitId] = self::resolve($business, $row, 'rows.'.$i);

                if (isset($seen[(string) $item->getKey()])) {
                    throw new SupplyException('same_item', ['item' => $item->name], 'rows.'.$i.'.item_id');
                }

                $seen[(string) $item->getKey()] = ['qty' => $row['qty'], 'unit_id' => $unitId];
            }

            $old = ServiceSupply::query()->withoutGlobalScope('business')->where('service_id', $service->getKey())->get()->keyBy(fn (ServiceSupply $r) => (string) $r->item_id);
            $old->reject(fn ($r, string $id) => isset($seen[$id]))->each->delete();

            foreach ($seen as $itemId => $data) {
                $line = $old[$itemId] ?? new ServiceSupply;
                $line->forceFill($data + ['business_id' => $business->getKey(), 'service_id' => $service->getKey(), 'item_id' => $itemId] + ($line->exists ? [] : ['created_by' => $userId]))->save();
            }

            Audit::record('service.salon.supply.recipe_saved', $service, summary: __('salon_supplies.audit.recipe', ['name' => $service->name_bn, 'count' => Display::number(count($seen))], 'bn'), business: $business);
        });
    }

    /**
     * The item, its unit, the factor and the quantity in the base unit of one typed row.
     *
     * @param  array{item_id?: ?string, qty: string, unit_id?: ?string}  $row
     * @return array{0: Item, 1: string, 2: int, 3: int} item, unit id, factor (millionths), quantity in the base unit (thousandths)
     *
     * @throws SupplyException item, unit, too_little
     */
    public static function resolve(Business $business, array $row, string $field): array
    {
        $item = blank($row['item_id'] ?? null) ? null : Item::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->with(['baseUnit', 'packUnit'])->find($row['item_id']);

        if ($item === null || $item->item_type === 'service' || ! $item->track_stock) {
            throw new SupplyException('item', [], $field.'.item_id');
        }

        // 5 of what: ml or litres? Only an item with one unit needs no answer.
        if (blank($row['unit_id'] ?? null) && count(ItemUnits::options($item, $business)) > 1) {
            throw new SupplyException('unit_needed', ['item' => $item->name], $field.'.unit_id');
        }

        $unitId = (string) (($row['unit_id'] ?? null) ?: $item->base_unit_id);
        $factor = ItemUnits::factor($item, $business, $unitId);

        if ($factor === null || $factor <= 0) {
            throw new SupplyException('unit', ['item' => $item->name, 'units' => implode(', ', ItemUnits::labels($item, $business))], $field.'.unit_id');
        }

        $base = Num::toBase(Num::parse((string) $row['qty'], Num::QTY), $factor);

        if ($base <= 0) {
            throw new SupplyException('too_little', ['item' => $item->name], $field.'.qty');
        }

        return [$item, $unitId, $factor, $base];
    }

    /** Units that go with these items, for a form that has no javascript: item id => [unit id => label]. @param iterable<Item> $items @return array<string, array<string, string>> */
    public static function units(Business $business, iterable $items): array
    {
        return collect($items)->mapWithKeys(fn (Item $i) => [(string) $i->getKey() => array_map(fn (array $o) => Str::before($o['label'], ' ('), ItemUnits::options($i, $business))])->all();
    }
}
