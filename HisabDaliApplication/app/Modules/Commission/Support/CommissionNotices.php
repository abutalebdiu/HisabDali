<?php

namespace App\Modules\Commission\Support;

use App\Models\Business;
use App\Modules\Commission\Models\SellerAccount;
use App\Modules\Ledger\Support\Money;
use App\Modules\Notifications\Support\Notify;
use App\Support\Fields\CustomFields;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Lang;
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
            $parts = DuesParts::of($business);
            $texts = [];

            foreach (['bn', 'en'] as $locale) {
                $fill = array_map(fn ($v) => $v instanceof \Closure ? (string) $v($locale) : (is_int($v) ? self::money($v, $locale) : (string) $v), $values);

                if ($locale === 'bn' && isset($fill['date'])) {
                    $fill['date'] = strtr($fill['date'], array_combine(range(0, 9), ['০', '১', '২', '৩', '৪', '৫', '৬', '৭', '৮', '৯']));
                }

                // Batch 23: a provider of services loses new bookings, not products; one with a shop too hears both.
                $twice = Lang::has('seller_dues.notice_service.'.$key, $locale, false);
                $group = $twice && ! $parts['shop'] ? 'notice_service' : 'notice';

                foreach (['title', 'body'] as $part) {
                    $also = $part === 'body' && $twice && $parts['shop'] && $parts['service'] ? ' '.__('seller_dues.notice_service.also', [], $locale) : '';
                    $texts[$part][$locale] = strtr(__('seller_dues.'.$group.'.'.$key.'.'.$part, $fill, $locale).$also, '{}', '()');
                }
            }

            try {
                Notify::send($business, null, self::type($business), $texts + ['_dedupe' => 'commission.dues:'.$key.':'.md5($business->getKey().$subject)],
                    route('panel.seller_dues.index', absolute: false));
            } catch (Throwable $e) {
                Log::warning('commission.notice failed', ['business_id' => $business->getKey(), 'error' => $e->getMessage()]);
            }
        });
    }

    /** The people of a shop who see dues; without a shop (M15 off) those of a provider of services who see its money (M81.09, batch 23). */
    public static function type(Business $business): string
    {
        return in_array('M15', CustomFields::modulesOn($business), true) || ! in_array('M81', CustomFields::modulesOn($business), true) ? 'commission.dues' : 'service.dues';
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
