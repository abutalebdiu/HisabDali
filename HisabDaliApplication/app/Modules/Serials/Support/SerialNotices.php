<?php

namespace App\Modules\Serials\Support;

use App\Models\Business;
use App\Models\Voucher;
use App\Modules\Notifications\Support\Notify;
use Throwable;

/**
 * M63.01 A sale went out without the numbers of its goods (made without
 * internet, from the online shop): one notice in the app for each such sale,
 * with its number and nothing else. Added by hand (batch 38).
 */
final class SerialNotices
{
    public const TYPE = 'phone_shop.numbers';

    public static function waits(Voucher $sale): void
    {
        try {
            $business = Business::query()->where('status', 'active')->find($sale->business_id);
            $business === null || Notify::send($business, null, self::TYPE, self::words(['number' => $sale->number]) + ['_dedupe' => (string) $sale->getKey()], route('panel.serials.sale', $sale->getKey(), absolute: false));
        } catch (Throwable $e) {
            report($e); // the sale stands; the list says it too
        }
    }

    /** @param array<string, string> $values @return array{title: array<string, string>, body: array<string, string>} */
    private static function words(array $values): array
    {
        $out = [];

        foreach (['bn', 'en'] as $locale) {
            $out['title'][$locale] = (string) __('serials.notice.title', [], $locale);
            $out['body'][$locale] = (string) __('serials.notice.body', $values, $locale);
        }

        return $out;
    }
}
