<?php

namespace App\Modules\Stock\Support;

use App\Models\Account;
use App\Models\Business;
use App\Modules\Items\Models\Item;
use App\Modules\Ledger\Support\BusinessBooks;
use App\Modules\Ledger\Support\ChartTemplates;
use App\Modules\Stock\Models\ProduceItem;

/**
 * Which ledger accounts stock uses (M13.07 BR-M13.07-03, -05).
 *
 * The stock account follows the item kind and the business's chart
 * template, because the shop chart has no 1210 and calls 1200 "Goods
 * stock": farm produce 1210, inputs 1200, other goods 1220; shop goods
 * 1200, anything else 1220; service and general charts 1200 for all
 * (config hisabdali.stock.stock_accounts). When the business has no
 * account with that code, the first stock account it has is used.
 */
final class StockAccounts
{
    /** @var array<string, string> item id => kind, for this request */
    private static array $kinds = [];

    /** produce, input or goods. */
    public static function kindOf(Item $item): string
    {
        return self::$kinds[$item->getKey()] ??= ProduceItem::withoutGlobalScope('business')->where('item_id', $item->getKey())->exists()
            ? 'produce'
            : ($item->item_type === 'input' ? 'input' : 'goods');
    }

    /** The kinds of many items with one question to the database (batch 25: a shop with thousands of products). @param iterable<Item> $items */
    public static function learn(Business $business, iterable $items): void
    {
        $produce = array_flip(ProduceItem::withoutGlobalScope('business')->where('business_id', $business->getKey())->pluck('item_id')->map(fn ($id) => (string) $id)->all());

        foreach ($items as $item) {
            self::$kinds[$item->getKey()] = isset($produce[(string) $item->getKey()]) ? 'produce' : ($item->item_type === 'input' ? 'input' : 'goods');
        }
    }

    public static function forget(?string $itemId = null): void
    {
        if ($itemId === null) {
            self::$kinds = [];
        } else {
            unset(self::$kinds[$itemId]);
        }
    }

    /** Code of the stock account of an item in this business. */
    public static function stockAccount(Business $business, Item $item): string
    {
        $template = ChartTemplates::templateFor($business->type);
        $map = (array) StockSettings::get('stock_accounts');
        $code = (string) ($map[$template][self::kindOf($item)] ?? $map['general'][self::kindOf($item)] ?? '1200');

        $have = self::codes($business);

        if (in_array($code, $have, true)) {
            return $code;
        }

        foreach (['1200', '1220', '1210'] as $fallback) {
            if (in_array($fallback, $have, true)) {
                return $fallback;
            }
        }

        return $code;
    }

    /** One of the named accounts of config hisabdali.stock.accounts (opening_equity, damage ...). */
    public static function named(string $key): string
    {
        return (string) StockSettings::get('accounts.'.$key);
    }

    /** Make sure the business has its chart of accounts before stock posts (BusinessBooks is safe to run again). */
    public static function ensureBooks(Business $business): void
    {
        if (! Account::withoutGlobalScope('business')->where('business_id', $business->getKey())->exists()) {
            BusinessBooks::setUp($business);
        }
    }

    /** @return list<string> */
    private static function codes(Business $business): array
    {
        return Account::withoutGlobalScope('business')->where('business_id', $business->getKey())->pluck('code')->all();
    }
}
