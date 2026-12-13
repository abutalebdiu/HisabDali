<?php

namespace App\Modules\InputUse\Support;

use App\Models\Account;
use App\Models\Business;
use App\Models\ProductCategory;
use App\Modules\Items\Models\Item;
use App\Modules\Stock\Support\StockAccounts;

/**
 * M06.03 Which expense heading an input line is charged to (FR-M06.03-04,
 * BR-M13.07-04) and which categories are offered first (BR-M06.03-03).
 * Added by hand (batch 8).
 *
 * The heading follows the item's category, never the activity type: the
 * top-level platform category key (a business category follows its root)
 * is mapped by input_use.category_accounts; own crop used as seed (a
 * produce item) goes to 5100; an item without a category, or with one the
 * map does not know, to 5290. When the business has no account with that
 * code, 5290 is used.
 */
final class InputHeadings
{
    /** @var array<string, ?string> category id => root key, for this request */
    private static array $roots = [];

    /** Root platform category key of an item, or null. */
    public static function rootKey(Item $item): ?string
    {
        $id = $item->category_id ? (string) $item->category_id : null;

        if ($id === null) {
            return null;
        }

        if (array_key_exists($id, self::$roots)) {
            return self::$roots[$id];
        }

        $category = ProductCategory::query()->find($id);
        $seen = 0;

        while ($category && $category->parent_id && $seen++ < 5) {
            $parent = ProductCategory::query()->find($category->parent_id);

            if (! $parent) {
                break;
            }

            $category = $parent;
        }

        return self::$roots[$id] = $category?->key ? (string) $category->key : null;
    }

    /** Expense account code of an input line. */
    public static function code(Business $business, Item $item): string
    {
        if (StockAccounts::kindOf($item) === 'produce') {
            $code = (string) InputUseSettings::get('crop_seed_account');
        } else {
            $map = (array) InputUseSettings::get('category_accounts');
            $root = self::rootKey($item);
            $code = (string) ($root !== null && isset($map[$root]) ? $map[$root] : InputUseSettings::get('default_account'));
        }

        $exists = Account::withoutGlobalScope('business')->where('business_id', $business->getKey())->where('code', $code)->exists();

        return $exists ? $code : (string) InputUseSettings::get('default_account');
    }

    /** Is the item in a category offered first for this activity type? Items outside get MSG-M06.03-06 (a warning only). */
    public static function suggested(Item $item, string $activityType): bool
    {
        if (StockAccounts::kindOf($item) === 'produce') {
            return InputUseSettings::takesCrop($activityType);
        }

        $keys = (array) data_get(InputUseSettings::get('suggested_categories'), $activityType, []);

        return $keys === [] || in_array(self::rootKey($item), $keys, true);
    }

    public static function forget(): void
    {
        self::$roots = [];
    }
}
