<?php

namespace App\Modules\FarmKnowledge\Support;

use App\Modules\FarmKnowledge\Models\KnowledgeTreatment;
use App\Support\Display;

/**
 * M27.03 "My land is so many decimals: how much medicine, how much water?" Worked out only from the dose of a checked
 * entry, only when its units fit a piece of land, and shown with the sum. Whole thousandths, multiplied before they are
 * divided; the result is cut to two places and never rounded up. A bigha in a dose is always the common one of
 * 33 decimals, whatever the business calls a bigha. Added by hand (batch 25).
 */
final class Reckoner
{
    /** Decimals (শতাংশ) in one, in thousandths. */
    private const DECIMALS = ['decimal' => 1000, 'bigha' => 33000, 'acre' => 100000, 'hectare' => 247105];

    /** The largest piece of land, dose and water that are taken; the sums stay far inside whole numbers. */
    public const AREA_MAX = 10000;

    public const DOSE_MAX = 10000;

    public const WATER_MAX = 5000;

    public static function fits(KnowledgeTreatment $t): bool
    {
        return $t->hasDose() && (isset(self::DECIMALS[$t->dose_per]) || ($t->dose_per === 'litre_water' && self::hasWater($t)));
    }

    /** @return array{amount: string, water: ?string, sums: list<string>}|null */
    public static function of(KnowledgeTreatment $t, string|float|null $area): ?array
    {
        if (! self::fits($t) || ! is_numeric($area) || $area <= 0 || $area > self::AREA_MAX) {
            return null;
        }

        $land = self::whole($area);
        $water = self::hasWater($t) ? self::cut(self::onLand($land, self::whole($t->water_litre), (string) $t->water_per)) : null;
        $litre = (string) __('farm_knowledge.units.litre');
        $landText = self::show($land).' '.__('farm_knowledge.per.decimal');
        $sums = [];

        if ($water !== null) {
            $sums[] = __('farm_knowledge.reckon.water').': '.self::landSum((string) $t->water_per, $landText).' × '.self::show(self::whole($t->water_litre)).' '.$litre.' = '.self::show($water).' '.$litre;
        }

        // Out of the water as it is shown, so that whoever works the sum out again gets the same.
        $inWater = $t->dose_per === 'litre_water';
        $of = fn (mixed $dose): int => self::cut($inWater ? intdiv((int) $water * self::whole($dose), 1000) : self::onLand($land, self::whole($dose), (string) $t->dose_per));
        $both = fn (int $from, ?int $to): string => self::show($from).($to === null ? '' : ' – '.self::show($to));
        $unit = (string) __('farm_knowledge.units.'.$t->dose_unit);
        $amount = $both($of($t->dose_from), $t->dose_to === null ? null : $of($t->dose_to)).' '.$unit;
        $sums[] = __('farm_knowledge.reckon.medicine').': '.($inWater ? self::show((int) $water).' '.$litre : self::landSum((string) $t->dose_per, $landText))
            .' × '.$both(self::whole($t->dose_from), $t->dose_to === null ? null : self::whole($t->dose_to)).' '.$unit.' = '.$amount;

        return ['amount' => $amount, 'water' => $water === null ? null : self::show($water).' '.$litre, 'sums' => $sums];
    }

    private static function hasWater(KnowledgeTreatment $t): bool
    {
        return $t->water_litre !== null && isset(self::DECIMALS[$t->water_per]);
    }

    private static function onLand(int $land, int $each, string $per): int
    {
        return intdiv($land * $each, self::DECIMALS[$per]);
    }

    private static function landSum(string $per, string $land): string
    {
        return $per === 'decimal' ? $land : '('.$land.' ÷ '.self::show(self::DECIMALS[$per]).')';
    }

    private static function whole(mixed $number): int
    {
        return (int) round((float) $number * 1000);
    }

    /** Two places from one upwards, three below. */
    private static function cut(int $thousandths): int
    {
        return $thousandths < 1000 ? $thousandths : intdiv($thousandths, 10) * 10;
    }

    private static function show(int $thousandths): string
    {
        return Display::quantity($thousandths / 1000);
    }
}
