<?php

namespace App\Modules\Commission\Support;

use App\Models\Business;
use App\Modules\Commission\Models\SellerAccount;
use App\Modules\Ledger\Support\Money;
use App\Modules\Notifications\Support\Notify;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/** M18.09, M18.12 Tells the seller's people about their dues (type commission.dues). A notice that fails never undoes anything. Added by hand (batch 14). */
final class CommissionNotices
{
    /** @param string $key lang seller_dues.notice.<key> @param string $subject what makes it another notice of the same kind */
    public static function tell(SellerAccount|Business $to, string $key, string $subject = '', array $values = []): void
    {
        $business = $to instanceof Business ? $to : $to->business;

        if ($business === null) {
            return;
        }

        if ($to instanceof SellerAccount) {
            $values += ['balance' => max(0, $to->balance_paisa), 'limit' => $to->limit()];
        }

        DB::afterCommit(function () use ($business, $key, $subject, $values) {
            $texts = [];

            foreach (['bn', 'en'] as $locale) {
                $fill = array_map(fn ($v) => is_int($v) ? self::money($v, $locale) : (string) $v, $values);

                if ($locale === 'bn' && isset($fill['date'])) {
                    $fill['date'] = strtr($fill['date'], array_combine(range(0, 9), ['০', '১', '২', '৩', '৪', '৫', '৬', '৭', '৮', '৯']));
                }

                foreach (['title', 'body'] as $part) {
                    $texts[$part][$locale] = strtr((string) __('seller_dues.notice.'.$key.'.'.$part, $fill, $locale), '{}', '()');
                }
            }

            try {
                Notify::send($business, null, 'commission.dues', $texts + ['_dedupe' => 'commission.dues:'.$key.':'.md5($business->getKey().$subject)],
                    route('panel.seller_dues.index', absolute: false));
            } catch (Throwable $e) {
                Log::warning('commission.notice failed', ['business_id' => $business->getKey(), 'error' => $e->getMessage()]);
            }
        });
    }

    /** Taka in the digits of the reader, whatever language this request has. */
    private static function money(int $paisa, string $locale): string
    {
        $was = app()->getLocale();
        app()->setLocale($locale);

        try {
            return Money::show($paisa);
        } finally {
            app()->setLocale($was);
        }
    }
}
