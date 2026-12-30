<?php

namespace App\Support\Site;

use App\Modules\OnlinePayments\Support\Gateways;
use App\Modules\Settings\ShopRules;
use App\Support\Display;

/**
 * What the shop's texts say about charges, returns and paying, as the admin
 * has it today: ":district" and the like in lang site.shop.perks and
 * site.shop.delivery_lines are filled in here, so no number stands fixed in a
 * text. Paying online is named only while a gateway is on. Added by hand.
 */
final class ShopFacts
{
    /** @return array<string, string> ":days" => "৭", ":pay" => how a buyer pays, ":district" => "৳৫০" */
    public static function words(): array
    {
        $words = [':days' => Display::number(self::returnDays()), ':pay' => self::pay()];

        foreach (['district', 'division', 'country'] as $tier) {
            $words[':'.$tier] = '৳'.Display::number(ShopRules::charge($tier));
        }

        return $words;
    }

    /** Lines of a list whose text is still true: none about returns while there are no days for them. @param list<array<string, string>> $lines @return list<array<string, string>> */
    public static function lines(array $lines): array
    {
        $words = self::words();
        $lines = array_filter($lines, fn (array $l) => self::returnDays() > 0 || ! str_contains($l['text'], ':days'));

        return array_values(array_map(fn (array $l) => array_replace($l, ['text' => strtr($l['text'], $words)]), $lines));
    }

    /** Days in which wrong or damaged goods can be sent back (M17.04); 0 = not at all. */
    public static function returnDays(): int
    {
        return (int) ShopRules::get('wrong_days');
    }

    /** "পণ্য বুঝে পেয়ে তারপর টাকা দিন", with the online ways that are on now. */
    public static function pay(): string
    {
        $ways = array_map(fn (string $key) => (string) __('site.checkout.payments.'.$key.'.title'), array_diff(Gateways::forOrder(), [Gateways::TEST]));

        return (string) ($ways === [] ? __('site.shop.pay.door') : __('site.shop.pay.online', ['ways' => implode(', ', $ways)]));
    }
}
