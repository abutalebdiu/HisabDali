<?php

namespace App\Modules\FuelLogs\Support;

use App\Modules\Stock\Support\Num;

/**
 * M40.02 Quantity, rate and sum of a fill: any two give the third, in whole
 * thousandths of a litre and whole paisa. The sum is what was paid, so when
 * all three are typed it stays as typed; the other two only have to agree
 * with it as far as a pump rounds. Added by hand (batch 25).
 */
final class FuelSum
{
    /**
     * @param  ?int  $qty  thousandths
     * @param  ?int  $last  the rate used last, taken when only one number was typed
     * @param  bool  $free  the sum need not be known (the driver paid it)
     * @return array{qty: int, rate: int, amount: int, guessed: bool} guessed = with the last rate
     *
     * @throws FuelException two_of_three, no_agree, too_small
     */
    public static function of(?int $qty, ?int $rate, ?int $amount, ?int $last = null, bool $free = false): array
    {
        [$qty, $rate, $amount] = array_map(fn (?int $n) => $n === null || $n <= 0 ? null : $n, [$qty, $rate, $amount]);
        $guessed = false;

        if (count(array_filter([$qty, $rate, $amount], fn ($n) => $n !== null)) === 1 && $rate === null && $last !== null && $last > 0) {
            [$rate, $guessed] = [$last, true];
        }

        if ($qty !== null && $rate === null && $amount === null && $free) {
            return ['qty' => $qty, 'rate' => 0, 'amount' => 0, 'guessed' => false];
        }

        if ($qty !== null && $rate !== null && $amount !== null) {
            $off = abs(Num::mulDiv($qty, $rate, 1000) - $amount);

            if ($off > max((int) FuelSettings::get('agree_paisa'), Num::mulDiv((int) FuelSettings::get('agree_milli'), $rate, 1000))) {
                throw new FuelException('no_agree', [], 'amount');
            }

            return compact('qty', 'rate', 'amount', 'guessed');
        }

        if ($qty !== null && $rate !== null) {
            $amount = Num::mulDiv($qty, $rate, 1000);
        } elseif ($qty !== null && $amount !== null) {
            $rate = Num::mulDiv($amount, 1000, $qty);
        } elseif ($rate !== null && $amount !== null) {
            $qty = Num::mulDiv($amount, 1000, $rate);
        } else {
            throw new FuelException('two_of_three');
        }

        if ($qty <= 0 || $amount <= 0 || $rate <= 0) {
            throw new FuelException('too_small');
        }

        return compact('qty', 'rate', 'amount', 'guessed');
    }
}
