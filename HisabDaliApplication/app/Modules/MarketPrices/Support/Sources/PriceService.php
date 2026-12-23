<?php

namespace App\Modules\MarketPrices\Support\Sources;

use App\Modules\MarketPrices\Models\PriceMarket;
use App\Modules\MarketPrices\Models\PriceSubject;
use App\Modules\MarketPrices\Support\PriceBook;
use App\Modules\MarketPrices\Support\PriceException;
use App\Modules\MarketPrices\Support\Prices;
use App\Modules\MarketPrices\Support\PriceSettings;
use App\Modules\MarketPrices\Support\PriceUnits;

/** M29.01 Asks the price service, when there is one and the admin has it on. A sum far from the usual is left out: nobody looked at it. Added by hand (batch 25). */
final class PriceService
{
    /** The service of config('hisabdali.market_prices.source'), or null. */
    public static function source(): ?PriceSource
    {
        $class = config('hisabdali.market_prices.source');

        return is_string($class) && is_subclass_of($class, PriceSource::class) ? app($class) : null;
    }

    /** @return array{saved: int, left: int}|null null = there is none, or it is off */
    public static function fetch(?string $day = null): ?array
    {
        if (! PriceSettings::get('service_on') || ($source = self::source()) === null) {
            return null;
        }

        $day ??= PriceBook::today();
        $out = ['saved' => 0, 'left' => 0];

        foreach ($source->prices($day) as $row) {
            $market = PriceMarket::query()->find($row['market_id']);
            $subject = PriceSubject::query()->firstWhere('key', $row['product']);

            try {
                if ($market === null || $subject === null || ! isset(PriceUnits::UNITS[$row['unit']])) {
                    throw new PriceException('gone');
                }

                $usual = Prices::usual($market, [$subject->getKey()], $day)[$subject->getKey().'|'.$row['kind']] ?? null;

                if ($usual !== null && (Prices::isFar(PriceUnits::toMilli($row['low'], $row['unit']), $usual) || Prices::isFar(PriceUnits::toMilli($row['high'], $row['unit']), $usual))) {
                    throw new PriceException('sum');
                }

                Prices::put($market, $subject, $row['kind'], $day, $row['low'], $row['high'], $row['unit'], 'service');
                $out['saved']++;
            } catch (PriceException) {
                $out['left']++;
            }
        }

        return $out;
    }
}
