<?php

namespace App\Modules\AiDrafts\Support;

use App\Models\Account;
use App\Models\Asset;
use App\Models\Business;
use App\Models\Operation;
use App\Models\Unit;
use App\Modules\Items\Models\Item;
use App\Modules\Parties\Models\Party;
use App\Modules\Stock\Support\ItemUnits;
use Throwable;

/**
 * The business's own records a draft is matched against (BR-M36.02-04):
 * active parties, items, income / expense categories, money accounts, open
 * crop cycles and assets. Read once per draft; every query names the
 * business, so the hourly job and the tests work without an open business.
 */
final class DraftRecords
{
    private array $cache = [];

    public function __construct(public readonly Business $business) {}

    private function id(): string
    {
        return (string) $this->business->getKey();
    }

    /** @return array<string, string> id => name of the active parties */
    public function parties(): array
    {
        return $this->cache['parties'] ??= Party::query()->withoutGlobalScope('business')
            ->where('business_id', $this->id())->where('status', Party::ACTIVE)->orderBy('name')
            ->pluck('name', 'id')->map(fn ($n) => (string) $n)->all();
    }

    /** @return array<string, string> id => "name|name_en" of the active items */
    public function items(): array
    {
        return $this->cache['items'] ??= Item::query()->withoutGlobalScope('business')
            ->where('business_id', $this->id())->where('status', Item::ACTIVE)->orderBy('name')
            ->get(['id', 'name', 'name_en'])
            ->mapWithKeys(fn (Item $i) => [(string) $i->id => trim($i->name.($i->name_en ? '|'.$i->name_en : ''), '|')])->all();
    }

    public function item(?string $id): ?Item
    {
        if ($id === null || $id === '') {
            return null;
        }

        return $this->cache['item'][$id] ??= Item::query()->withoutGlobalScope('business')
            ->where('business_id', $this->id())->where('status', Item::ACTIVE)->with(['baseUnit', 'packUnit'])->find($id);
    }

    /** id => label of the units the item may be counted in. */
    public function units(?string $itemId, ?string $date = null): array
    {
        $item = $this->item($itemId);

        return $item === null ? [] : ItemUnits::labels($item, $this->business, $date);
    }

    /** The unit id of a units.key for the item, or null when the item cannot be counted in it. */
    public function unitFor(?string $itemId, string $key, ?string $date = null): ?string
    {
        $item = $this->item($itemId);
        if ($item === null) {
            return null;
        }

        foreach (ItemUnits::options($item, $this->business, $date) as $id => $o) {
            if ($o['key'] === $key) {
                return (string) $id;
            }
        }

        return null;
    }

    public function defaultUnit(?string $itemId): ?string
    {
        $item = $this->item($itemId);

        return $item === null ? null : ItemUnits::defaultUnit($item, $this->business);
    }

    public function factor(?string $itemId, ?string $unitId, ?string $date = null): ?int
    {
        $item = $this->item($itemId);

        return $item === null ? null : ItemUnits::factor($item, $this->business, $unitId, $date);
    }

    public function stocked(?string $itemId): bool
    {
        $item = $this->item($itemId);

        return $item !== null && $item->item_type !== 'service' && (bool) $item->track_stock;
    }

    public function unitKeyExists(string $key): bool
    {
        return Unit::query()->where('key', $key)->exists();
    }

    /** @return array<string, string> id => "name_bn|name_en" of the pickable expense or income categories */
    public function categories(string $type): array
    {
        return $this->cache['categories'][$type] ??= Account::query()->withoutGlobalScope('business')
            ->where('business_id', $this->id())->pickable()->headings($type)
            ->get(['id', 'name_bn', 'name_en', 'code'])
            ->mapWithKeys(fn (Account $a) => [(string) $a->id => trim($a->name_bn.($a->name_en ? '|'.$a->name_en : ''), '|')])->all();
    }

    /** @return array<string, array{code: string, subtype: ?string, label: string}> the pickable money accounts */
    public function moneyAccounts(): array
    {
        return $this->cache['money'] ??= Account::query()->withoutGlobalScope('business')
            ->where('business_id', $this->id())->pickable()->where('is_payment_account', true)->orderBy('code')
            ->get()
            ->mapWithKeys(fn (Account $a) => [(string) $a->id => ['code' => (string) $a->code, 'subtype' => $a->subtype, 'label' => $a->optionLabel()]])->all();
    }

    public function accountByCode(string $code): ?string
    {
        foreach ($this->moneyAccounts() as $id => $a) {
            if ($a['code'] === $code) {
                return $id;
            }
        }

        return null;
    }

    /** @return list<string> ids of the active bank accounts */
    public function bankAccounts(): array
    {
        return array_keys(array_filter($this->moneyAccounts(), fn ($a) => $a['subtype'] === 'bank'));
    }

    /** @return array<string, string> id => label of the open crop cycles */
    public function operations(): array
    {
        try {
            return $this->cache['operations'] ??= Operation::query()->withoutGlobalScope('business')
                ->where('business_id', $this->id())->where('operation_type', Operation::CROP_CYCLE)
                ->whereNotIn('status', \App\Modules\Operations\Support\OperationSettings::finalStatuses())
                ->get()->mapWithKeys(fn (Operation $o) => [(string) $o->getKey() => $o->optionLabel()])->all();
        } catch (Throwable) {
            return [];
        }
    }

    /** @return array<string, string> id => label of the active assets */
    public function assets(): array
    {
        try {
            return $this->cache['assets'] ??= Asset::query()->withoutGlobalScope('business')
                ->where('business_id', $this->id())->active()->orderBy('code')
                ->get(['id', 'code', 'name'])->mapWithKeys(fn (Asset $a) => [(string) $a->getKey() => $a->label()])->all();
        } catch (Throwable) {
            return [];
        }
    }

    public function partyExists(?string $id): bool
    {
        return $id !== null && isset($this->parties()[$id]);
    }

    public function itemExists(?string $id): bool
    {
        return $id !== null && isset($this->items()[$id]);
    }

    public function categoryExists(string $type, ?string $id): bool
    {
        return $id !== null && isset($this->categories($type)[$id]);
    }

    public function moneyAccountExists(?string $id): bool
    {
        return $id !== null && isset($this->moneyAccounts()[$id]);
    }
}
