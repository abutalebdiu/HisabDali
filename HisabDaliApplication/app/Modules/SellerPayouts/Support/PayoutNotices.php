<?php

namespace App\Modules\SellerPayouts\Support;

use App\Models\Business;
use App\Modules\Commission\Support\CommissionNotices;
use App\Modules\Ledger\Support\Money;
use App\Modules\Notifications\Support\Notify;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/** M18.11 Tells the seller's people about a payout or their account (type commission.dues; service.dues for a provider of services without a shop, batch 23). One that fails undoes nothing. Added by hand (batch 16). */
final class PayoutNotices
{
    /** @param string $key lang seller_payout.notice.<key> @param string $subject what makes it another notice of the same kind @param array<string, int|string> $values an int is paisa */
    public static function tell(?Business $business, string $key, string $subject, array $values = []): void
    {
        if ($business === null) {
            return;
        }

        DB::afterCommit(function () use ($business, $key, $subject, $values) {
            $was = app()->getLocale();

            try {
                $texts = [];

                foreach (['bn', 'en'] as $locale) {
                    app()->setLocale($locale);
                    $fill = array_map(fn ($v) => is_int($v) ? Money::show($v) : $v, $values);

                    foreach (['title', 'body'] as $part) {
                        $texts[$part][$locale] = strtr((string) __('seller_payout.notice.'.$key.'.'.$part, $fill, $locale), '{}', '()');
                    }
                }

                Notify::send($business, null, CommissionNotices::type($business), $texts + ['_dedupe' => 'payout.'.$key.':'.md5($business->getKey().$subject)], route('panel.seller_payouts.index', absolute: false));
            } catch (Throwable $e) {
                Log::warning('payouts.notice failed', ['business_id' => $business->getKey(), 'error' => $e->getMessage()]);
            } finally {
                app()->setLocale($was);
            }
        });
    }
}
