<?php

namespace App\Modules\PriceBoard\Support;

use App\Models\Business;
use App\Models\User;
use App\Modules\MarketPrices\Models\PriceMarket;
use App\Modules\MarketPrices\Models\PriceSubject;
use App\Modules\MarketPrices\Support\MarketNow;
use App\Modules\MarketPrices\Support\PriceBook;
use App\Modules\MarketPrices\Support\PriceNow;
use App\Modules\PriceBoard\Models\PriceWatch;
use App\Support\Display;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/** M29.02 The prices a person follows: the only writer of price_watches beside WatchNews. Added by hand (batch 25). */
final class Watches
{
    /** @return Collection<int, PriceWatch> */
    public static function mine(User $user, Business $business): Collection
    {
        return PriceWatch::query()->with(['subject', 'market.upazila', 'market.district'])->where('user_id', $user->getKey())->where('business_id', $business->getKey())->orderBy('created_at')->orderBy('id')->get();
    }

    /**
     * Follow a price, or change how: one row for a person, business, thing
     * and market. A price that stands beyond a typed one already is no news;
     * $standing says so.
     *
     * @param  array{news_on: bool, percent: int, above_milli: ?int, below_milli: ?int, unit: string}  $values
     * @return array{watch: PriceWatch, standing: bool}
     */
    public static function save(User $user, Business $business, PriceSubject $subject, ?PriceMarket $market, array $values): array
    {
        if (! $subject->is_active || ($market !== null && $market->state !== PriceMarket::ACTIVE)) {
            throw new WatchException('gone');
        }

        if ($values['above_milli'] !== null && $values['below_milli'] !== null && $values['below_milli'] >= $values['above_milli']) {
            throw new WatchException('order', field: 'below');
        }

        return DB::transaction(function () use ($user, $business, $subject, $market, $values) {
            // Two forms at once: the person first, so that the limit holds.
            User::query()->whereKey($user->getKey())->lockForUpdate()->first();
            $watch = PriceWatch::query()->where('user_id', $user->getKey())->where('business_id', $business->getKey())->where('price_subject_id', $subject->getKey())
                ->where('price_market_id', $market?->getKey())->first();

            if ($watch === null) {
                $max = BoardSettings::get('watches_max');

                if (PriceWatch::query()->where('user_id', $user->getKey())->count() >= $max) {
                    throw new WatchException('too_many', ['max' => Display::number($max)]);
                }

                $watch = new PriceWatch;
                $watch->forceFill(['user_id' => $user->getKey(), 'business_id' => $business->getKey(), 'price_subject_id' => $subject->getKey(), 'price_market_id' => $market?->getKey()]);
            }

            $watch->forceFill($values);
            $now = self::price($watch, $business);
            self::see($watch, $now);
            $watch->save();

            return ['watch' => $watch, 'standing' => $watch->above_hit || $watch->below_hit];
        });
    }

    public static function remove(User $user, Business $business, string $id): bool
    {
        return PriceWatch::query()->whereKey($id)->where('user_id', $user->getKey())->where('business_id', $business->getKey())->delete() > 0;
    }

    /** The account goes: what the person followed goes with it. */
    public static function forget(string $userId): void
    {
        PriceWatch::query()->where('user_id', $userId)->delete();
    }

    /** The price a watch looks at: at its market, else around the business. */
    public static function price(PriceWatch $watch, Business $business): PriceNow|MarketNow|null
    {
        $subject = (string) $watch->price_subject_id;

        if ($watch->price_market_id !== null) {
            $rows = PriceBook::atMarkets([$subject], [(string) $watch->price_market_id]);

            foreach ($watch->seen_kind === null ? ['wholesale', 'farm', 'retail'] : [$watch->seen_kind] as $kind) {
                if (isset($rows[$subject.'|'.$watch->price_market_id.'|'.$kind])) {
                    return $rows[$subject.'|'.$watch->price_market_id.'|'.$kind];
                }
            }

            return null;
        }

        $place = PriceBook::placeOf($business);

        return PriceBook::now($subject, $place['district_id'], $place['upazila_id'], $watch->seen_kind);
    }

    /** From now on the person knows this price. */
    public static function see(PriceWatch $watch, PriceNow|MarketNow|null $now): void
    {
        if ($now === null) {
            $watch->forceFill(['above_hit' => false, 'below_hit' => false]);

            return;
        }

        $watch->forceFill([
            'seen_kind' => $now->kind, 'seen_area' => self::area($now), 'seen_day' => $now->day, 'seen_milli' => $now->middle,
            'above_hit' => $watch->above_milli !== null && $now->middle >= $watch->above_milli, 'below_hit' => $watch->below_milli !== null && $now->middle <= $watch->below_milli,
        ]);
    }

    public static function area(PriceNow|MarketNow $now): string
    {
        return $now instanceof PriceNow ? $now->area : 'market';
    }
}
