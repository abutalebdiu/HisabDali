<?php

namespace App\Support\Site;

/**
 * M16.02 (batch 50) A union picked on a page: read the same way by the
 * filters of the shop and of the ads, the bar with the buyer's place and the
 * forms. Stored records may still hold a former name of their place; the
 * spellings say every name a record of that place can have. Added by hand.
 */
final class UnionPick
{
    /**
     * The Bangla name of today, or null when it is not on the upazila's list.
     *
     * @param  mixed  $of  the upazila whose unions the page showed (a hidden field); another one now means the union was not picked again
     */
    public static function read(?string $district, ?string $upazila, mixed $typed, mixed $of = null): ?string
    {
        if (! is_string($typed) || $typed === '' || $upazila === null || (is_string($of) && $of !== '' && Upazilas::current($district, $of) !== Upazilas::current($district, $upazila))) {
            return null;
        }

        return Unions::valid($district, $upazila, $typed) ? Unions::current($district, $upazila, $typed) : null;
    }

    /** @return list<string> the upazila's name and its former ones, as records may hold it */
    public static function upazilaSpellings(?string $district, string $upazila): array
    {
        return PlaceNames::spellings(PlaceNames::upazilas($district), $upazila);
    }

    /** @return list<string> */
    public static function unionSpellings(?string $district, ?string $upazila, string $union): array
    {
        return PlaceNames::spellings(PlaceNames::unions($district, $upazila), $union);
    }
}
