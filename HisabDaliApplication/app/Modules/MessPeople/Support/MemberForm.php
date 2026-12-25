<?php

namespace App\Modules\MessPeople\Support;

use App\Modules\Mess\Models\MessMember;
use App\Modules\Mess\Support\Mess;
use App\Support\Access\Access;
use App\Support\Display;

/** M54.01 What the forms and pages of members have in common: the steps of a meal, who may see or change what. Added by hand (batch 33). */
final class MemberForm
{
    /** Ordinary meals of one kind on a day, in hundredths. */
    public const STEPS = [0, 50, 100, 200];

    /** What stood before HisabDali: he had paid in, or he owed. */
    public const SIDES = ['paid', 'owes'];

    /** "০", "½", "১", "১½" */
    public static function meals(int $units): string
    {
        $whole = intdiv($units, 100);

        return $units % 100 === 50 ? ($whole === 0 ? '' : Display::number($whole)).'½' : Display::number($units / 100);
    }

    /** "সকাল ০ · দুপুর ১ · রাত ১" */
    public static function usual(MessMember $member): string
    {
        return implode(' · ', array_map(fn (string $meal) => __('mess.meals.'.$meal).' '.self::meals((int) ($member->usual[$meal] ?? 0)), Mess::MEALS));
    }

    /** May the page show mobiles? */
    public static function mobiles(): bool
    {
        return Access::allows('core.party.party.view');
    }

    /** May the reader change the name and number of a person in M10? */
    public static function renames(): bool
    {
        return Access::allows('core.party.party.update');
    }

    /** Sums that stood before HisabDali: only with the money of the mess, for whoever writes money and sees accounts. */
    public static function opens(): bool
    {
        return class_exists(\App\Modules\MessMoney\Support\Opening::class) && Access::allows('home.mess.cost.manage') && Access::allows('home.mess.account.view');
    }

    /** "01711000901" as people write it. */
    public static function mobile(?string $mobile): string
    {
        return \App\Modules\CommunityPeople\Support\PeopleList::mobile($mobile);
    }
}
