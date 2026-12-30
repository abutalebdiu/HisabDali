<?php

namespace App\Support\Site;

/**
 * Unions and pourashavas of each upazila (M03.03, batch 50), in the style of
 * Upazilas: the upazila by its district key and Bangla name, the union by its
 * Bangla name, which is what is stored. Out of the place tables, kept in the
 * cache per upazila (PlaceNames). An empty list where none are known yet and
 * under a city corporation. Added by hand.
 */
class Unions
{
    /** @return list<array{0: string, 1: string}> [Bangla, English], unions first, then pourashavas */
    public static function of(?string $district, ?string $upazila): array
    {
        return PlaceNames::unions($district, $upazila)['rows'];
    }

    /** @return list<string> Bangla names, as they are stored */
    public static function names(?string $district, ?string $upazila): array
    {
        return array_column(self::of($district, $upazila), 0);
    }

    /** On the upazila's list today, under its present name or a former one. */
    public static function valid(?string $district, ?string $upazila, ?string $union): bool
    {
        return PlaceNames::position(PlaceNames::unions($district, $upazila), $union) !== null;
    }

    /** The Bangla name of today of a stored name; a name that is on no list comes back as it is. */
    public static function current(?string $district, ?string $upazila, ?string $union): string
    {
        $list = PlaceNames::unions($district, $upazila);
        $i = PlaceNames::position($list, $union);

        return $i === null ? (string) $union : $list['rows'][$i][0];
    }

    /** Validation rule: the union must be on the chosen upazila's list. */
    public static function rule(mixed $district, mixed $upazila): \Closure
    {
        return function (string $attribute, mixed $value, \Closure $fail) use ($district, $upazila): void {
            if (! self::valid(is_string($district) ? $district : null, is_string($upazila) ? $upazila : null, is_string($value) ? $value : null)) {
                $fail(__('location.union_invalid'));
            }
        };
    }

    /** The name to show in the current language: today's name, or the old one of a place that is no longer in use. */
    public static function label(?string $district, ?string $upazila, ?string $union): string
    {
        $list = PlaceNames::unions($district, $upazila);
        $i = PlaceNames::position($list, $union);
        $en = app()->getLocale() === 'en';

        if ($i !== null) {
            return $list['rows'][$i][$en ? 1 : 0];
        }

        return $en ? ($list['gone'][$union] ?? (string) $union) : (string) $union;
    }
}
