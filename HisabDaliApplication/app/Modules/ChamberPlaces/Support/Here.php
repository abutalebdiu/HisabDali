<?php

namespace App\Modules\ChamberPlaces\Support;

use App\Models\Business;
use App\Modules\ChamberPlaces\Models\ChamberPlace;
use Illuminate\Http\Request;

/**
 * M76.04 Which chamber somebody works in: ?place= of the address, else what
 * he chose last (session, by business), else the one where the doctor sits
 * now. "all" only on pages that say so. Always null for a doctor with one
 * chamber. It is a help for the eyes, no wall: who may see serials sees those
 * of every chamber. Added by hand (batch 45).
 */
final class Here
{
    public const ALL = 'all';

    /** A page on which "all chambers" makes sense; null = all of them. */
    public static function look(Request $request, Business $b): ?ChamberPlace
    {
        return self::choose($request, $b, true);
    }

    /** A page that is about one chamber. */
    public static function at(Request $request, Business $b): ?ChamberPlace
    {
        return self::choose($request, $b, false);
    }

    /** The one that is asked for in a form or an address, or null; nothing is remembered. */
    public static function given(Request $request, Business $b): ?ChamberPlace
    {
        return Places::on($b) && is_string($id = $request->input('place')) ? Places::find($b, $id) : null;
    }

    private static function choose(Request $request, Business $b, bool $all): ?ChamberPlace
    {
        if (! Places::on($b)) {
            return null;
        }

        $key = 'chamber_place.'.$b->getKey();
        $asked = $request->query('place');
        $found = is_string($asked) ? Places::find($b, $asked) : null;

        if ($found !== null || ($asked === self::ALL && $all)) {
            session()->put($key, $found === null ? self::ALL : (string) $found->getKey());

            return $found;
        }

        $kept = session()->get($key);
        $found = is_string($kept) ? Places::find($b, $kept) : null;

        if ($found !== null && $found->isActive()) {
            return $found;
        }

        return $all ? null : (Places::now($b) ?? Places::active($b)->first());
    }
}
