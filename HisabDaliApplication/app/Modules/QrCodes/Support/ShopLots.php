<?php

namespace App\Modules\QrCodes\Support;

use App\Modules\Listings\Models\OnlineListing;
use App\Modules\Lots\Models\Lot;
use App\Modules\OnlineStock\Support\OnlineStock;
use App\Modules\QrCodes\Models\QrCode;
use App\Modules\Storefront\Support\ProductFacts;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * M35.03 From a product in the online shop to the page that tells where its
 * crop comes from: only when the lot the next buyer gets (the same one whose
 * harvest day the product page shows, ProductFacts) has a QR code that is on
 * now, and the harvest is known. Added by hand (batch 18).
 */
final class ShopLots
{
    /** @return array<string, string> title of the row => web address; usually none or one */
    public static function links(OnlineListing $listing): array
    {
        $business = $listing->business;
        $store = $listing->store;

        if ($business === null || $store === null || ! QrCodes::moduleOn($business)) {
            return [];
        }

        try {
            $items = $listing->variants->pluck('item_id')->map(strval(...))->unique()->values()->all();
            $numbers = OnlineStock::numbers($business, $items, (string) $store->id);
            $links = [];

            foreach ($listing->variants->unique('item_id') as $row) {
                $lot = ProductFacts::nextLot($row, $store, (int) ($numbers[OnlineStock::key((string) $row->item_id, (string) $store->id)]['reserved'] ?? 0));
                $code = $lot === null ? null : self::codeOf($lot);

                if ($code !== null && LotTrail::back($lot, QrFields::of($code))->harvest() !== null) {
                    $links[$row->title()] = $code->url();
                }
            }

            return $links;
        } catch (Throwable $e) {
            // The product is sold all the same.
            Log::warning('qr_codes.shop_link failed', ['error' => $e->getMessage()]);

            return [];
        }
    }

    private static function codeOf(Lot $lot): ?QrCode
    {
        $code = QrCodes::current((string) $lot->business_id, QrCode::LOT, (string) $lot->getKey());

        return $code !== null && QrPage::why($code) === null ? $code : null;
    }
}
