<?php

namespace App\Modules\Coupons\Support;

use App\Models\User;
use App\Modules\Coupons\Models\Coupon;
use App\Modules\Ledger\Support\Money;
use App\Modules\Listings\Models\OnlineListing;
use App\Modules\Stock\Support\Num;
use App\Modules\ShopOffers\Support\PromotionSettings;
use App\Support\BanglaInput;
use App\Support\Display;
use App\Support\Site\ShopCategories;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;

/**
 * M21.01 What the codes in a bag take off. The sum is spread over the lines
 * as less for one unit, in whole paisa, so the order, the sale, the VAT, the
 * commission, a smaller delivery and a return all go on from one real price
 * and nothing has to be shared out again later. What cannot be spread in
 * whole paisa is left with the seller, never more than the coupon says.
 *
 * One coupon for each shop's part: the shop's own first, HisabDali's for the
 * parts that have none. Never on a price agreed in a price offer (M16.05).
 * Added by hand (batch 18).
 */
final class CouponCount
{
    public const SESSION = 'shop.coupons';

    /** The codes this buyer typed. @return list<string> */
    public static function codes(): array
    {
        return array_values(array_filter((array) session(self::SESSION, []), is_string(...)));
    }

    public static function clean(mixed $code): string
    {
        return mb_strtoupper((string) preg_replace('/[\s-]+/u', '', (string) BanglaInput::digits(is_string($code) ? $code : '')));
    }

    /** @throws CouponException too_many_codes */
    public static function hold(string $code): void
    {
        $codes = self::codes();

        if (in_array($code, $codes, true)) {
            return;
        }

        if (count($codes) >= ($max = (int) PromotionSettings::get('codes_in_bag'))) {
            throw new CouponException('too_many_codes', ['max' => Display::number($max)]);
        }

        session([self::SESSION => [...$codes, $code]]);
    }

    /** @param list<string>|null $codes null takes all out */
    public static function drop(?array $codes = null): void
    {
        $left = $codes === null ? [] : array_values(array_diff(self::codes(), $codes));
        $left === [] ? session()->forget(self::SESSION) : session([self::SESSION => $left]);
    }

    /**
     * What each code does to this bag.
     *
     * @param  array<string, array<string, mixed>>  $groups  of ShopBag::make(), before coupons
     * @return array{groups: array<string, array{coupon: Coupon, off_paisa: int, units: array<string, int>}>, codes: array<string, array{ok: bool, text: string}>} units: bag line key => paisa less for one
     */
    public static function plan(array $groups): array
    {
        $codes = self::codes();
        $out = ['groups' => [], 'codes' => []];
        $live = array_filter($groups, fn (array $g) => $g['live'] && $g['error'] === null && $g['subtotal_paisa'] > 0);

        if ($codes === []) {
            return $out;
        }

        $found = Coupon::query()->whereIn('code', $codes)->with(['category', 'listings:id'])
            ->where(fn ($q) => $q->whereNull('business_id')->orWhereIn('business_id', array_map(fn (array $g) => (string) $g['business']->getKey(), array_values($live))))->get();
        $user = Auth::guard('web')->user();
        $user = $user instanceof User ? $user : null;
        $why = [];

        // A shop's own codes, the best one of each shop.
        foreach ($live as $key => $group) {
            foreach ($found->where('business_id', $group['business']->getKey()) as $coupon) {
                try {
                    $part = self::of($coupon, [$key => $group], $user)[$key];

                    if ($part['off_paisa'] > ($out['groups'][$key]['off_paisa'] ?? 0)) {
                        $out['groups'][$key] = $part;
                    }
                } catch (CouponException $e) {
                    $why[$coupon->code] = $e->userMessage();
                }
            }
        }

        // HisabDali's: one for all the parts that have none yet.
        $best = [];
        foreach ($found->whereNull('business_id') as $coupon) {
            try {
                $parts = self::of($coupon, array_diff_key($live, $out['groups']), $user);

                if (array_sum(array_column($parts, 'off_paisa')) > array_sum(array_column($best, 'off_paisa'))) {
                    $best = $parts;
                }
            } catch (CouponException $e) {
                $why[$coupon->code] = $e->userMessage();
            }
        }
        $out['groups'] += $best;

        foreach ($codes as $code) {
            $off = array_sum(array_map(fn (array $g) => $g['coupon']->code === $code ? $g['off_paisa'] : 0, $out['groups']));
            $out['codes'][$code] = $off > 0 ? ['ok' => true, 'text' => (string) __('coupon.bag.off', ['amount' => Money::show($off)])]
                : ['ok' => false, 'text' => $why[$code] ?? (string) __('coupon.errors.'.($found->contains('code', $code) ? 'other_better' : 'unknown'))];
        }

        return $out;
    }

    /**
     * One coupon over some parts.
     *
     * @param  array<string, array<string, mixed>>  $groups
     * @return array<string, array{coupon: Coupon, off_paisa: int, units: array<string, int>}>
     *
     * @throws CouponException
     */
    private static function of(Coupon $coupon, array $groups, ?User $user): array
    {
        CouponUses::mustBeGood($coupon, $user === null ? null : (string) $user->getKey(), $user?->mobile);
        $lines = [];

        foreach ($groups as $key => $group) {
            foreach ($group['lines'] as $line) {
                // A price agreed with the seller is already their last word.
                if ($line['ok'] && ($line['deal'] ?? null) === null && self::fits($coupon, $line['listing'])) {
                    $lines[] = ['group' => $key, 'key' => $line['key'], 'qty' => Num::parse((string) $line['qty'], Num::QTY), 'rate' => (int) $line['product']['price_paisa'], 'amount' => (int) $line['total_paisa']];
                }
            }
        }

        $sum = array_sum(array_column($lines, 'amount'));

        if ($sum < 1) {
            throw new CouponException($groups === [] ? 'other_better' : 'nothing_fits');
        }

        if ($sum < $coupon->min_items_paisa) {
            throw new CouponException('min', ['min' => Money::show((int) $coupon->min_items_paisa), 'more' => Money::show((int) $coupon->min_items_paisa - $sum)]);
        }

        $off = $coupon->kind === Coupon::PERCENT ? min(Num::mulDiv($sum, (int) $coupon->percent_bp, 10000), $coupon->max_off_paisa ?? PHP_INT_MAX) : (int) $coupon->off_paisa;
        // Never the whole price: a coupon is less to pay, not money.
        $off = min($off, intdiv($sum * (int) PromotionSettings::get('max_percent'), 100), $coupon->isPlatform() ? CouponUses::budgetLeft($coupon) : PHP_INT_MAX);
        $units = self::spread($lines, $sum, $off);
        $out = [];

        foreach ($lines as $i => $line) {
            if ($units[$i] < 1) {
                continue;
            }

            $out[$line['group']] ??= ['coupon' => $coupon, 'off_paisa' => 0, 'units' => []];
            $out[$line['group']]['off_paisa'] += self::less($line, $units[$i]);
            $out[$line['group']]['units'][$line['key']] = $units[$i];
        }

        if ($out === []) {
            throw new CouponException('nothing_fits');
        }

        return $out;
    }

    /**
     * Paisa less for one unit of each line: together as near to $off as whole paisa allow, never over it.
     *
     * @param  list<array{qty: int, rate: int, amount: int}>  $lines
     * @return list<int>
     */
    public static function spread(array $lines, int $sum, int $off): array
    {
        $units = array_map(fn (array $l) => max(0, min($l['rate'] - 1, intdiv($l['rate'] * $off, max(1, $sum)))), $lines);
        $left = $off - array_sum(array_map(self::less(...), $lines, $units));

        // Rounding of a line may have taken a paisa too much.
        while ($left < 0 && ($i = array_search(max($units), $units, true)) !== false && $units[$i] > 0) {
            $left += self::less($lines[$i], $units[$i]) - self::less($lines[$i], $units[$i] - 1);
            $units[$i]--;
        }

        // The rest goes where one paisa less for a unit costs least: the smallest quantities first.
        $order = array_keys($lines);
        usort($order, fn (int $a, int $b) => $lines[$a]['qty'] <=> $lines[$b]['qty']);

        foreach ($order as $i) {
            $more = min($lines[$i]['rate'] - 1 - $units[$i], intdiv($left * 1000, max(1, $lines[$i]['qty'])));

            for ($add = max(0, $more); $add > 0; $add--) {
                $cost = self::less($lines[$i], $units[$i] + $add) - self::less($lines[$i], $units[$i]);

                if ($cost <= $left) {
                    $units[$i] += $add;
                    $left -= $cost;
                    break;
                }
            }
        }

        return $units;
    }

    /** What a line costs less with so much off one unit. */
    private static function less(array $line, int $unit): int
    {
        return $line['amount'] - Num::mulDiv($line['rate'] - $unit, $line['qty'], 1000);
    }

    /** Is it for this product? */
    public static function fits(Coupon $coupon, OnlineListing $listing): bool
    {
        if ($listing->isBig() || ($coupon->business_id !== null && (string) $coupon->business_id !== (string) $listing->business_id)) {
            return false;
        }

        if ($coupon->scope === Coupon::LISTINGS && ! $coupon->listings->contains('id', $listing->getKey())) {
            return false;
        }

        return $coupon->category_id === null || in_array((string) $listing->category_id, array_map(strval(...), ShopCategories::idsOf((string) $coupon->category_id)), true);
    }

    /** @param array<string, mixed> $cart ShopBag::make() @return Collection<string, Coupon> the coupons it uses, by id */
    public static function used(array $cart): Collection
    {
        return collect($cart['groups'])->pluck('coupon.coupon')->filter()->keyBy(fn (Coupon $c) => (string) $c->getKey());
    }
}
