<?php

namespace App\Modules\EduStudents\Support;

use App\Modules\Parties\Models\Party;
use App\Support\Access\Access;
use App\Support\BanglaInput;

/**
 * M73.01, M74.01 A mobile that is typed may stand with somebody else already:
 * a donor, a customer, the guardian of a student. The name is told only to who
 * finds this person anyway: in the list of parties (M10), or among the
 * guardians. Everybody else is asked or refused without it. Added by hand
 * (batch 43).
 */
final class WhoseMobile
{
    public static function told(mixed $typed): bool
    {
        $mobile = is_string($typed) ? BanglaInput::mobile($typed) : null;
        $party = blank($mobile) ? null : Party::query()->shown()->where('status', Party::ACTIVE)->where('mobile', $mobile)->with('roles')->first();

        return $party !== null && (Access::allows('core.party.party.view') || (in_array('guardian', $party->roleKeys(), true) && ! in_array('guardian', Party::hiddenRoles(), true)));
    }

    /** The words of a refusal that would name him. */
    public static function hidden(bool $ask = true): string
    {
        return (string) __($ask ? 'community_people.errors.mobile_hidden' : 'edu_students.errors.mobile_used');
    }
}
