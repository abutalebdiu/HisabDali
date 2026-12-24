<?php

namespace App\Modules\CommunityPeople\Support;

use Illuminate\Http\Request;

/**
 * Whose list a page of PeopleController shows: that of a mosque
 * (panel.mosque_members.*, panel.mosque_donors.*) or of a club
 * (panel.club_members.*, panel.club_donors.*). It follows from the route, and
 * with it the permissions and the words. Added by hand (batch 31).
 */
final class PeoplePages
{
    public const MOSQUE = 'mosque';

    public const CLUB = 'club';

    public static function house(Request $request): string
    {
        return $request->routeIs('panel.club_*') ? self::CLUB : self::MOSQUE;
    }

    public static function kind(Request $request): string
    {
        return $request->routeIs('panel.mosque_donors.*', 'panel.club_donors.*') ? People::DONOR : People::MEMBER;
    }

    /** "community.club.member.manage". */
    public static function permission(string $house, string $kind, string $ending): string
    {
        return 'community.'.$house.'.'.$kind.'.'.$ending;
    }

    /** "panel.club_members.index". */
    public static function route(string $house, string $kind, string $page): string
    {
        return 'panel.'.$house.'_'.$kind.'s.'.$page;
    }
}
