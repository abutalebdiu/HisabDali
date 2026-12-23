<?php

namespace App\Modules\MarketPrices\Support;

use App\Models\Upazila;
use App\Models\User;
use App\Modules\MarketPrices\Models\PriceMarket;
use App\Support\Audit\Audit;
use App\Support\Display;
use Illuminate\Support\Facades\DB;

/** M29.01 The only writer of price_markets: the admin's list, and markets that people propose. Added by hand (batch 25). */
final class Markets
{
    /** @param array<string, mixed> $data name_bn, name_en, type, upazila_id, days, state, position */
    public static function save(PriceMarket $market, array $data, ?array $subjectIds = null): PriceMarket
    {
        return DB::transaction(function () use ($market, $data, $subjectIds) {
            $new = ! $market->exists;
            self::place($market->fill($data));
            self::only($market);
            $changes = $new ? [] : Audit::compare(array_intersect_key($market->getOriginal(), $market->getDirty()), $market->getDirty());
            $market->save();

            if ($subjectIds !== null) {
                $market->subjects()->sync($subjectIds);
            }

            Audit::record('platform.price_market.'.($new ? 'created' : 'updated'), $market, summary: __('market_prices.audit.market_'.($new ? 'created' : 'updated'), ['name' => $market->name_bn], 'bn'), changes: $changes, business: false);

            return $market;
        });
    }

    /** Somebody knows a market that is not in the list: it waits for the admin. @param array<string, mixed> $data name_bn, type, upazila_id, days */
    public static function propose(User $user, array $data): PriceMarket
    {
        return DB::transaction(function () use ($user, $data) {
            DB::select('select pg_advisory_xact_lock(hashtextextended(?, 0))', ['market_prices:'.$user->getKey()]);

            if (! PriceSettings::get('reports_on')) {
                throw new PriceException('reports_off', [], 'name_bn');
            }

            $most = PriceSettings::get('markets_max');

            if (PriceMarket::query()->where('proposed_by', $user->getKey())->where('created_at', '>=', now()->subDays(30))->count() >= $most) {
                throw new PriceException('too_many_markets', ['max' => Display::number($most)], 'name_bn');
            }

            $market = self::place(new PriceMarket(array_intersect_key($data, ['name_bn' => 1, 'type' => 1, 'upazila_id' => 1, 'days' => 1])));
            self::only($market);
            $market->forceFill(['state' => PriceMarket::PROPOSED, 'proposed_by' => $user->getKey()])->save();

            return $market;
        });
    }

    /** The admin takes a proposal into the list, or not with a reason. */
    public static function decide(PriceMarket $market, bool $take, ?string $reason = null): PriceMarket
    {
        return DB::transaction(function () use ($market, $take, $reason) {
            $market = PriceMarket::query()->lockForUpdate()->findOrFail($market->getKey());

            if ($market->state !== PriceMarket::PROPOSED) {
                throw new PriceException('market_decided', [], 'market');
            }

            $market->forceFill(['state' => $take ? PriceMarket::ACTIVE : PriceMarket::REFUSED, 'reason' => $take ? null : $reason])->save();
            Audit::record('platform.price_market.'.($take ? 'approved' : 'refused'), $market, summary: __('market_prices.audit.market_'.($take ? 'approved' : 'refused'), ['name' => $market->name_bn], 'bn'), meta: array_filter(['reason' => $reason]), business: false);

            return $market;
        });
    }

    private static function place(PriceMarket $market): PriceMarket
    {
        $upazila = Upazila::query()->with('district')->findOrFail($market->upazila_id);

        return $market->forceFill(['district_id' => $upazila->district_id, 'division_id' => $upazila->district->division_id]);
    }

    /** One market of a name in an upazila; the upazila row is locked so two at once see each other. */
    private static function only(PriceMarket $market): void
    {
        Upazila::query()->whereKey($market->upazila_id)->lockForUpdate()->first();
        $there = PriceMarket::query()->where('upazila_id', $market->upazila_id)->where('state', '<>', PriceMarket::REFUSED)
            ->when($market->exists, fn ($q) => $q->whereKeyNot($market->getKey()))->pluck('name_bn')->map(self::plain(...));

        if ($market->state !== PriceMarket::REFUSED && $there->contains(self::plain($market->name_bn))) {
            throw new PriceException('market_there', ['name' => $market->name_bn], 'name_bn');
        }
    }

    /** "নয়া হাট" and "নয়াহাট" are one name. */
    private static function plain(string $name): string
    {
        return preg_replace('/[\s.,\-()]+/u', '', mb_strtolower($name)) ?? $name;
    }
}
