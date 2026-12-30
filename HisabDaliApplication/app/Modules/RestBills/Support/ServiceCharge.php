<?php

namespace App\Modules\RestBills\Support;

use App\Models\Business;
use App\Models\ProductCategory;
use App\Models\Unit;
use App\Modules\Items\Models\Item;
use App\Modules\Ledger\Support\SystemAccounts;
use App\Modules\RestSettings\Support\RestSettings;
use App\Modules\Vat\Models\VatItemRate;
use App\Modules\Vat\Models\VatRate;
use App\Modules\Vat\Support\VatBook;
use App\Modules\Vat\Support\VatRates;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M82.05 The service charge as a line of the bill: one service in the list of
 * products (as ColdRents\Support\RentItem), whose income goes to 4949 and not
 * to the sale of food. Its VAT is what the owner answered: with VAT on it the
 * item has no rate of its own and takes that of the business; without, it has
 * a rate of 0% that stands on the page of the rates like any other. Added by
 * hand (batch 46).
 */
final class ServiceCharge
{
    public const ACCOUNT = '4949';

    /** Is this item the service charge of the business? Asked by LedgerLines::incomeAccount for each service sold. */
    public static function isItem(Business $business, string $itemId): bool
    {
        $id = (($business->settings ?? [])['rest_bills'] ?? [])['service_item_id'] ?? null;

        return $id !== null && $id === $itemId;
    }

    /** The account of its income, made when it is first needed. */
    public static function account(Business $business): string
    {
        return (string) SystemAccounts::ensure($business, self::ACCOUNT)->code;
    }

    /** The item, made with the first bill or when he sets a charge. */
    public static function item(Business $business): Item
    {
        $find = fn (Business $b) => Str::isUuid($id = RestSettings::of($b)['service_item_id']) ? Item::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->find($id) : null;
        $there = $find($business);

        if ($there !== null && ! $there->isArchived()) {
            return $there;
        }

        return DB::transaction(function () use ($business, $find) {
            $row = Business::query()->whereKey($business->getKey())->lockForUpdate()->firstOrFail();
            $item = $find($row);

            if ($item === null) {
                $item = new Item(['item_type' => 'service', 'track_stock' => false, 'name' => (string) __('rest_bills.service', [], 'bn'), 'name_en' => (string) __('rest_bills.service', [], 'en'), 'category_id' => ProductCategory::query()->where('key', 'other')->value('id'), 'base_unit_id' => Unit::query()->where('key', 'piece')->value('id')]);
                $item->forceFill(['business_id' => $row->getKey()])->save();
                RestSettings::keepItem($row, (string) $item->getKey());
            }

            // Archived on the page of products: a bill needs it again.
            $item->isArchived() && $item->forceFill(['status' => Item::ACTIVE, 'archived_at' => null])->save();
            $business->setRawAttributes($row->getAttributes(), true);

            return $item;
        });
    }

    /** The item, with the VAT he answered for it. He said "no VAT on it": its rate is 0%. "Yes": a rate he gave it himself stays, ours of 0% goes. */
    public static function settle(Business $business, ?string $userId = null): Item
    {
        $item = self::item($business);
        $answer = RestSettings::of($business)['service_vat'];

        if ($answer === null || ! VatBook::enabled($business)) {
            return $item;
        }

        $id = (string) $item->getKey();
        $zero = fn (?VatRate $rate) => $rate !== null && $rate->hundredths() === 0;
        $own = VatItemRate::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('item_id', $id)->with('rate')->first()?->rate;

        if (! $answer && ! ($own?->active && $zero($own))) {
            $rate = VatRate::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('active', true)->where('percent', 0)->where('kind', 'exempt')->orderBy('created_at')->first()
                ?? RestSettings::newRate($business, (string) __('rest_settings.rate_none', [], 'bn'), 'exempt', '0.00');
            VatRates::assign($business, [$id => (string) $rate->getKey()], $userId);
        } elseif ($answer && $zero($own)) {
            VatRates::assign($business, [$id => null], $userId);
        }

        return $item;
    }
}
