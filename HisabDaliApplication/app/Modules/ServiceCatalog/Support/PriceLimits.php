<?php

namespace App\Modules\ServiceCatalog\Support;

use App\Modules\Ledger\Support\Money;
use App\Modules\ServiceCatalog\Models\ServiceItem;
use App\Modules\ServiceCatalog\Models\ServiceOption;

/**
 * M81.02 What a provider may ask, while the admin has the limits switched on:
 * the numbers of the option, else those of its kind. Off = every price is
 * right. A price that stood before the limits came stays until it is saved
 * again. Added by hand (batch 22).
 */
final class PriceLimits
{
    /** Why this price will not do, in words for the provider; null = it is fine. */
    public static function refuse(ServiceItem $item, ?ServiceOption $option, int $paisa, bool $visit = false): ?string
    {
        if ($visit) {
            $most = self::visitMost($item);

            return $most !== null && $paisa > $most ? __('service_catalog.limits.visit', ['most' => Money::show($most)]) : null;
        }

        [$least, $most] = self::range($item, $option);

        return match (true) {
            $least !== null && $paisa < $least => __('service_catalog.limits.low', ['least' => Money::show($least)]),
            $most !== null && $paisa > $most => __('service_catalog.limits.high', ['most' => Money::show($most)]),
            default => null,
        };
    }

    /** The least and the most, in paisa; null = no limit. @return array{0: ?int, 1: ?int} */
    public static function range(ServiceItem $item, ?ServiceOption $option): array
    {
        if (! ServiceSettings::get('limits_on')) {
            return [null, null];
        }

        // An option with a number of its own goes by its own numbers alone.
        $of = $option !== null && ($option->min_paisa !== null || $option->max_paisa !== null) ? $option : $item->category;

        return [$of?->min_paisa, $of?->max_paisa];
    }

    /** The most for coming and looking; null = no limit. */
    public static function visitMost(ServiceItem $item): ?int
    {
        if (! ServiceSettings::get('visit_limit_on')) {
            return null;
        }

        $most = $item->category?->visit_max_paisa ?? ServiceSettings::get('visit_max_paisa');

        return $most === null ? null : (int) $most;
    }

    /** The admin's hint of a price for this option, in paisa; null = none, or hints are off. */
    public static function hint(ServiceOption $option): ?int
    {
        return ServiceSettings::get('suggest_on') ? $option->suggest_paisa : null;
    }
}
