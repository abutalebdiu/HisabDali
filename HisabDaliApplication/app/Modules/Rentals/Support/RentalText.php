<?php

namespace App\Modules\Rentals\Support;

use App\Models\Business;
use App\Modules\Ledger\Support\Money;
use App\Modules\Rentals\Models\Rental;
use App\Support\Display;

/** M39.03 A booking or a bill in a few lines for the customer, to send by hand. No link in it. Added by hand (batch 24). */
final class RentalText
{
    public static function of(Business $business, Rental $rental): string
    {
        $money = RentalMoney::of($rental);
        $t = fn (string $key, array $values = []): string => (string) __('rentals.text.'.$key, $values);

        if ($rental->state === Rental::CANCELLED) {
            $lines = [(string) $business->name, $t('cancelled', ['code' => Display::digits($rental->code())])];
            $money['owed'] < 0 && $lines[] = $t('to_back', ['amount' => Money::show($money['owed'])]);
        } else {
            $lines = [
                (string) $business->name, $t($rental->isBilled() ? 'bill' : 'booking', ['code' => Display::digits($rental->code())]),
                $t('vehicle', ['name' => RentalWords::vehicle($rental)]),
                $t('time', ['time' => RentalWords::span($rental->out_at ?? $rental->from_at, $rental->back_at ?? $rental->to_at)]),
                $rental->isBilled() || $rental->pickup === null ? null : $t('pickup', ['place' => $rental->pickup]),
                $t('sum', ['amount' => Money::show($money['bill'])]), $t('paid', ['amount' => Money::show(max(0, $money['paid']))]),
                $money['due'] >= 0 ? $t('due', ['amount' => Money::show($money['due'])]) : $t('to_back', ['amount' => Money::show($money['due'])]),
            ];
        }

        $money['deposit'] > 0 && $lines[] = $t('deposit', ['amount' => Money::show($money['deposit'])]);

        return implode("\n", array_filter($lines));
    }
}
