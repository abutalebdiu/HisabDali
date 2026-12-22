<?php

namespace App\Modules\Imports\Support\Kinds;

use App\Models\Business;
use App\Models\ProductCategory;
use App\Modules\Imports\Models\Import;
use App\Modules\Imports\Support\ImportSettings;
use App\Modules\Items\Models\Item;
use App\Modules\Listings\Models\OnlineListing;
use App\Modules\Listings\Models\OnlineListingVariant;
use App\Modules\Listings\Support\Listings;
use App\Modules\OnlineStock\Support\Allotments;
use App\Modules\OnlineStock\Support\OnlineMath;
use App\Modules\OnlineStock\Support\OnlineStock;
use App\Modules\OnlineStock\Support\OnlineStockException;
use App\Modules\Reports\Support\ModuleSwitch;
use App\Modules\Settings\ShopRules;
use App\Modules\Stock\Models\StockLocation;
use App\Modules\Stock\Support\Num;
use App\Modules\Stock\Support\StockQty;
use App\Modules\Stock\Support\Stores;
use App\Support\Access\Access;
use App\Support\BanglaInput;
use App\Support\FieldRules;
use App\Support\Site\ShopCategories;

/**
 * M15.10 Online products from Excel or CSV (kind listings): each row puts
 * one stock product on a draft, sold in its base unit.
 *
 *  - product: the code (first) or the name of exactly one stock product;
 *  - everything else may stay empty: the product's own name, category and
 *    price are used, as with the one-click button (Listings::draftFor);
 *  - online_qty: a quantity set apart for online sale in the store chosen
 *    on the upload form; 0 = nothing online; empty = left as it is. Only
 *    for people who may change the online stock.
 *
 * A product that is on a listing already is skipped, with a note; the
 * listing is not changed. Undo deletes the drafts that are still drafts and
 * takes back the quantity given to them; what was sent on stays. Needs
 * module M15 and commerce.seller.listing.create. Added by hand (batch 12).
 */
class ListingsKind extends ImportKind
{
    public function key(): string
    {
        return 'listings';
    }

    public function allowed(Business $business): bool
    {
        return ModuleSwitch::on($business, 'M15') && Access::allows('commerce.seller.listing.create');
    }

    public function usesStore(): bool
    {
        return true;
    }

    public function usesDate(): bool
    {
        return false;
    }

    public function columns(): array
    {
        return [
            'product' => true, 'name' => false, 'name_en' => false, 'category' => false, 'description' => false, 'price' => false,
            'min_order' => false, 'online_qty' => false, 'sale_scope' => false, 'return_rule' => false,
        ];
    }

    protected function textColumns(): array
    {
        return ['product', 'name', 'name_en', 'category', 'description'];
    }

    public function check(Business $business, Import $import, array $rows): array
    {
        $products = $this->productLookup($business);
        $categories = $this->categoryLookup();
        $scopes = $this->words('sale_scope', ShopRules::SCOPES, 'scope_words');
        $returns = $this->words('return_rule', OnlineListing::RETURN_RULES, 'return_words');
        $store = $this->store($business, $import);
        $numbers = OnlineStock::numbers($business, null, (string) $store->getKey());
        $online = OnlineListingVariant::withoutGlobalScope('business')->where('business_id', $business->getKey())->with('listing:id,name')->get()
            ->mapWithKeys(fn ($v) => [(string) $v->item_id => (string) $v->listing?->name])->all();
        $mayGive = Access::allows('core.inventory.online.update');

        $out = [];
        $errors = [];
        $seen = [];

        foreach ($rows as $row) {
            $rowNo = $row['row_no'];
            $v = $this->cleanRow($row['values']);
            $data = $v;

            foreach (['price', 'min_order', 'online_qty'] as $column) {
                $data[$column] = $v[$column] === '' ? null : $this->number($v[$column]);
            }

            $errors[$rowNo] = $this->validate($data, [
                'product' => ['required', 'string', 'max:140'],
                'name' => ['nullable', ...FieldRules::shortText(140)],
                'name_en' => ['nullable', ...FieldRules::shortText(140)],
                'description' => ['nullable', ...FieldRules::longText(ImportSettings::limit('max_cell_chars', 'listings') - 1)],
                'price' => ['nullable', ...FieldRules::money()],
                'min_order' => ['nullable', ...FieldRules::quantity()],
                'online_qty' => ['nullable', 'numeric', 'decimal:0,3', 'min:0', 'max:99999999999.999'],
            ]);

            $found = $v['product'] === '' ? [] : ($products['code'][self::code($v['product'])] ?? $products['name'][Item::normalizeName($v['product'])] ?? []);
            $item = count($found) === 1 ? $found[0] : null;

            if ($v['product'] !== '' && $item === null) {
                $errors[$rowNo][] = $this->error('product', __('imports.errors.'.($found === [] ? 'product_unknown' : 'product_many'), ['name' => $v['product']]));
            } elseif ($item !== null && ! Allotments::usable($item)) {
                $errors[$rowNo][] = $this->error('product', __('imports.errors.not_stock_item', ['name' => $item->name]));
            }

            $seen[$rowNo] = $item === null ? null : (string) $item->getKey();

            if ($item !== null && isset($online[(string) $item->getKey()])) {
                $out[$rowNo] = ['result' => 'ok', 'values' => ['item_id' => (string) $item->getKey(), 'skip' => true],
                    'note' => __('imports.notes.already_online', ['name' => $online[(string) $item->getKey()]])];

                continue;
            }

            $category = $item === null ? null : Listings::marketCategory($item);

            if ($v['category'] !== '') {
                $category = $categories[self::normal($v['category'])] ?? null;

                if ($category === null) {
                    $errors[$rowNo][] = $this->error('category', __('imports.errors.category_unknown', ['name' => $v['category']]));
                }
            } elseif ($item !== null && $category === null) {
                $errors[$rowNo][] = $this->error('category', __('imports.errors.category_none'));
            }

            $scope = $this->pick($v['sale_scope'], $scopes, 'sale_scope', $errors[$rowNo]);
            $return = $this->pick($v['return_rule'], $returns, 'return_rule', $errors[$rowNo]);

            if ($scope !== null && $category !== null) {
                $rank = array_flip(ShopRules::SCOPES);
                $widest = ShopCategories::widestScope($category);

                if ($rank[$scope] > $rank[$widest]) {
                    $errors[$rowNo][] = $this->error('sale_scope', __('imports.errors.scope_wide', ['widest' => $this->option('sale_scope', $widest)]));
                }
            }

            if ($data['online_qty'] !== null && $errors[$rowNo] === []) {
                if (! $mayGive) {
                    $errors[$rowNo][] = $this->error('online_qty', __('imports.errors.online_not_allowed'));
                } else {
                    $n = $numbers[OnlineStock::key((string) $item->getKey(), (string) $store->getKey())] ?? ['on_hand' => 0, 'reserved' => 0];
                    $free = max(0, $n['on_hand'] - $n['reserved']);

                    if (Num::parse($data['online_qty'], Num::QTY) > $free) {
                        $errors[$rowNo][] = $this->error('online_qty', (new OnlineStockException(OnlineStockException::TOO_MUCH, [
                            'item' => $item->name, 'store' => $store->name, 'open' => StockQty::text($item, Num::format($free, 3), $business),
                        ]))->userMessage());
                    }
                }
            }

            $out[$rowNo] = [
                'result' => 'create',
                'values' => [
                    'item_id' => $item === null ? null : (string) $item->getKey(),
                    'category_id' => $v['category'] === '' || $category === null ? null : (string) $category->getKey(),
                    'sale_scope' => $scope,
                    'return_rule' => $return,
                ] + $data,
                'note' => $item !== null && $data['price'] === null && $item->sell_price === null ? __('imports.notes.no_price') : null,
            ];
        }

        $this->duplicates($seen, 'product', $errors);

        foreach ($out as $rowNo => $row) {
            $out[$rowNo]['errors'] = $errors[$rowNo] ?? [];
            if ($out[$rowNo]['errors'] !== []) {
                $out[$rowNo]['result'] = 'error';
            }
        }

        return $out;
    }

    public function post(Business $business, Import $import, array $rows, ?string $userId): array
    {
        $store = (string) $this->store($business, $import)->getKey();
        $created = ['listings' => [], 'online_given' => []];
        $records = [];

        foreach ($rows as $row) {
            $v = $row->values;

            if ($v['skip'] ?? false) {
                continue;
            }

            $item = Item::withoutGlobalScope('business')->where('business_id', $business->getKey())->with(['category', 'baseUnit', 'packUnit'])->findOrFail($v['item_id']);
            [$listing] = Listings::draftFor($business, $item, $userId);
            $category = $v['category_id'] === null ? null : ProductCategory::query()->with('parent')->find($v['category_id']);

            $fields = array_filter([
                'name' => $v['name'],
                'name_en' => $v['name_en'],
                'description' => $v['description'],
                'return_rule' => $v['return_rule'],
            ], filled(...)) + ['stock_location_id' => $store];

            if ($category !== null) {
                $fields['category_id'] = (string) $category->getKey();
            }

            // Another category may be sold in another area: start again from its own.
            if ($v['sale_scope'] !== null || $category !== null) {
                $fields['sale_scope'] = $v['sale_scope'] ?? ShopCategories::startScope($category);
            }

            $line = ['item_id' => (string) $item->getKey(), 'unit_id' => (string) $item->base_unit_id, 'price' => $v['price']];

            if ($v['min_order'] !== null) {
                $line['min_order'] = $v['min_order'];
                // Less than one at a time ("0.5 kg") goes up in steps of the same size.
                $line['order_step'] = Num::parse($v['min_order'], Num::QTY) < 1000 ? $v['min_order'] : '1';
            }

            if ($v['online_qty'] !== null) {
                $line['mode'] = Num::parse($v['online_qty'], Num::QTY) > 0 ? OnlineMath::FIXED : OnlineMath::OFF;
                $line['online_qty'] = $v['online_qty'];
            }

            $listing = Listings::save($business, $listing, $fields, [$line], $userId);
            $created['listings'][] = (string) $listing->getKey();
            $records[$row->row_no] = ['online_listing', (string) $listing->getKey()];

            if (($line['mode'] ?? null) === OnlineMath::FIXED) {
                $created['online_given'][] = implode('|', [$listing->getKey(), $item->getKey(), $store]);
            }
        }

        return ['created' => $created, 'records' => $records];
    }

    /** Drafts go; one that was sent to the admin or shown to buyers stays, and so does its online quantity. */
    public function undo(Business $business, Import $import, ?string $userId): array
    {
        $kept = [];
        $gone = [];

        foreach ($import->createdIds('listings') as $id) {
            $listing = OnlineListing::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->find($id);

            if ($listing === null) {
                continue;
            }

            if ($listing->status !== OnlineListing::DRAFT || $listing->first_live_at !== null) {
                $kept[] = $id;

                continue;
            }

            Listings::delete($business, $listing);
            $gone[$id] = true;
        }

        $back = [];

        foreach ($import->createdIds('online_given') as $given) {
            [$listingId, $itemId, $storeId] = explode('|', $given);

            if (isset($gone[$listingId]) && Allotments::usable(Item::withoutGlobalScope('business')->find($itemId))) {
                $back[] = ['item_id' => $itemId, 'store_id' => $storeId, 'mode' => OnlineMath::OFF, 'qty' => 0, 'safety' => 0];
            }
        }

        Allotments::save($business, $back, $userId);

        return ['kept_listings' => $kept];
    }

    /** The store on the upload form, else the main one. */
    private function store(Business $business, Import $import): StockLocation
    {
        return ($import->store_id ? StockLocation::withoutGlobalScope('business')->where('business_id', $business->getKey())->active()->find($import->store_id) : null)
            ?? Stores::ensureDefault($business);
    }

    /** Active products by code and by name (either language). @return array{code: array<string, list<Item>>, name: array<string, list<Item>>} */
    private function productLookup(Business $business): array
    {
        $out = ['code' => [], 'name' => []];
        $items = Item::withoutGlobalScope('business')->where('business_id', $business->getKey())->where('status', Item::ACTIVE)
            ->with(['category', 'baseUnit', 'packUnit'])->orderBy('created_at')->get();

        foreach ($items as $item) {
            if (filled($item->code)) {
                $out['code'][self::code((string) $item->code)][] = $item;
            }

            foreach (array_unique(array_filter([Item::normalizeName((string) $item->name), Item::normalizeName((string) $item->name_en)])) as $name) {
                $out['name'][$name][] = $item;
            }
        }

        return $out;
    }

    private static function code(string $text): string
    {
        return mb_strtolower(trim((string) BanglaInput::digits($text)));
    }

    /** Shop categories by key, address and both names, the top ones first. @return array<string, ProductCategory> */
    private function categoryLookup(): array
    {
        $out = [];
        $rows = ProductCategory::query()->active()->whereJsonContains('sections', 'shop')->with('parent')->get()->sortBy(fn ($c) => $c->parent_id === null ? 0 : 1);

        foreach ($rows as $category) {
            foreach ([$category->key, $category->name_bn, $category->name_en] as $name) {
                $key = self::normal((string) $name);
                $out[$key] ??= $category;
            }
        }

        return $out;
    }

    /**
     * Words of a choice: its key, its label in both languages and the
     * configured ones. @param  list<string>  $keys
     *
     * @return array<string, string>
     */
    private function words(string $field, array $keys, string $setting): array
    {
        $out = [];

        foreach ($keys as $key) {
            foreach ([$key, $this->option($field, $key, 'bn'), $this->option($field, $key, 'en'), ...((array) ImportSettings::get($setting.'.'.$key))] as $word) {
                $out[self::normal((string) $word)] ??= $key;
            }
        }

        return $out;
    }

    private function option(string $field, string $key, ?string $locale = null): string
    {
        return (string) __('online_listings.options.'.$field.'.'.$key, [], $locale);
    }

    /** @param  array<string, string>  $words */
    private function pick(string $text, array $words, string $column, array &$errors): ?string
    {
        if ($text === '') {
            return null;
        }

        $key = $words[self::normal($text)] ?? null;

        if ($key === null) {
            $errors[] = $this->error($column, __('imports.errors.'.$column.'_unknown', [
                'word' => $text, 'choices' => implode(', ', array_map(fn ($k) => $this->option($column, $k), array_unique(array_values($words)))),
            ]));
        }

        return $key;
    }
}
