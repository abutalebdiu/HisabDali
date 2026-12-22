<?php

namespace App\Modules\OrderMessages\Support;

use App\Modules\Ledger\Support\Money;
use App\Modules\SellerOrders\Models\SellerOrder;

/**
 * M22.04 The words of a notice: the admin's own, else the starting ones of
 * the language files. A place to fill is written {number}; what may be
 * filled is known for each notice, so a mistyped one is refused when saved.
 * Added by hand (batch 15).
 */
final class OrderTexts
{
    /** Known for every notice. */
    public const COMMON = ['number', 'seller', 'total'];

    /** The starting words with {places}; null when there are none. @param string $part title, body or sms */
    public static function start(string $side, string $key, string $part, string $locale): ?string
    {
        $names = $part === 'sms' ? ['order_messages.sms.'.$key]
            : ['seller_order.'.($side === OrderEvents::BUYER ? 'buyer_notice' : 'notice').'.'.$key.'.'.$part, 'order_messages.'.$side.'_notice.'.$key.'.'.$part];

        foreach ($names as $name) {
            $text = __($name, [], $locale);

            if (is_string($text) && $text !== $name) {
                return (string) preg_replace('/:([a-z_]+)/', '{$1}', $text);
            }
        }

        return null;
    }

    /** The words that count now, with {places}. */
    public static function now(string $side, string $key, string $part, string $locale): ?string
    {
        return OrderMessageSettings::text($side, $key, $part, $locale) ?? self::start($side, $key, $part, $locale);
    }

    /** @param array<string, mixed> $values */
    public static function make(string $side, string $key, string $part, string $locale, array $values): ?string
    {
        $text = self::now($side, $key, $part, $locale);

        return $text === null ? null : trim((string) preg_replace_callback('/\{([a-z_]+)\}/', fn (array $m) => (string) ($values[$m[1]] ?? ''), $text));
    }

    /** What may stand in {} in this notice. @return list<string> */
    public static function places(string $side, string $key): array
    {
        $found = self::COMMON;

        foreach (['title', 'body', 'sms'] as $part) {
            preg_match_all('/\{([a-z_]+)\}/', (string) self::start($side, $key, $part, 'bn'), $m);
            $found = [...$found, ...$m[1]];
        }

        return array_values(array_unique($side === OrderEvents::SELLER ? [...$found, 'buyer'] : $found));
    }

    /** What every notice about this order can say. @return array<string, string> */
    public static function values(SellerOrder $order, string $locale): array
    {
        $order->loadMissing('business');

        return [
            'number' => (string) $order->number,
            'seller' => (string) $order->business?->name,
            'buyer' => (string) $order->buyer_name,
            'reason' => (string) $order->close_reason,
            'total' => self::money((int) $order->total_paisa, $locale),
        ];
    }

    /** Taka in the digits of the reader, whatever language this request has. */
    public static function money(int $paisa, string $locale): string
    {
        $was = app()->getLocale();
        app()->setLocale($locale);

        try {
            return Money::show($paisa);
        } finally {
            app()->setLocale($was);
        }
    }

    /** A made-up order, for the preview and the cost of an SMS. @return array<string, string> */
    public static function example(string $locale, ?string $seller = null): array
    {
        $bn = $locale === 'bn';

        return [
            'number' => 'SO-26-000123', 'seller' => $seller ?? ($bn ? 'রহিম স্টোর' : 'Rahim Store'), 'buyer' => $bn ? 'করিম মিয়া' : 'Karim Mia', 'total' => self::money(60000, $locale),
            'reason' => $bn ? 'পণ্য শেষ' : 'Out of stock', 'day' => $bn ? '২৫-১২-২০২৬' : '25-12-2026', 'return' => 'RT-26-000012', 'answer' => $bn ? 'কুরিয়ারে পাঠান' : 'Send it by courier',
            'amount' => self::money(60000, $locale), 'complaint' => 'CT-26-000004',
        ];
    }
}
