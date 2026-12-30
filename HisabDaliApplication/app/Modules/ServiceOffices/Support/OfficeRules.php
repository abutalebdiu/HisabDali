<?php

namespace App\Modules\ServiceOffices\Support;

use App\Models\User;
use App\Modules\ServiceOffices\Models\OfficePerson;
use App\Modules\ServiceOffices\Models\ServiceOffice;

/**
 * M81.16 Fixed numbers of accounts of offices, config('hisabdali.services.offices.<key>') may say something else; and who may do what:
 *
 *     OfficeRules::person($userId, $officeId)       the active person of that office, or null (also what other modules ask)
 *     OfficeRules::must($user, $officeId, 'pay')    the same, or an OfficeException
 *
 * Added by hand (batch 48).
 */
final class OfficeRules
{
    private const FIXED = [
        // Offices one person can open; places and people of an office.
        'per_person' => 5,
        'places_max' => 100,
        'people_max' => 100,
        // An invite can be taken so many days; new ones of an office in a day.
        'invite_days' => 7,
        'invites_per_day' => 20,
        // Bookings of an office that are still ahead, new ones in a day, and requests that wait inside.
        'open_per_office' => 30,
        'per_day' => 30,
        'waiting_max' => 50,
        // A picture of a paper: file size, shortest and longest side.
        'paper_kb' => 6144,
        // Bills to be paid monthly are reminded of so many days before their day.
        'remind_days' => 3,
        'remind_time' => '09:40',
        'per_page' => 20,
        // Bills on one page of an account of a month, and in one Excel file.
        'bills_max' => 1000,
        // Headings of the own books for a bill of a service; the first that the business has.
        'expense_accounts' => ['5290'],
    ];

    public static function get(string $key): mixed
    {
        return config('hisabdali.services.offices.'.$key, self::FIXED[$key] ?? null);
    }

    public static function person(?string $userId, ?string $officeId): ?OfficePerson
    {
        return $userId === null || $officeId === null ? null : OfficePerson::query()->where('service_office_id', $officeId)->where('user_id', $userId)->where('state', OfficePerson::ACTIVE)->first();
    }

    /** @param string $right ask, approve, pay or manage; several with a comma: one of them is enough @throws OfficeException no_right */
    public static function must(User $user, string $officeId, string $right): OfficePerson
    {
        $person = self::person((string) $user->getKey(), $officeId);

        foreach ($person === null ? [] : explode(',', $right) as $one) {
            if ($person->may($one)) {
                return $person;
            }
        }

        throw new OfficeException('no_right');
    }

    /** The row, locked (no key update: a booking that only points at the office does not wait): everything that changes people, places or the office itself stands behind it. */
    public static function lock(string $officeId): ServiceOffice
    {
        return ServiceOffice::query()->whereKey($officeId)->lock('for no key update')->firstOrFail();
    }

    /** Ids of people of an office who may do this, for notices. @return list<string> */
    public static function who(string $officeId, string $right): array
    {
        return OfficePerson::query()->where('service_office_id', $officeId)->where('state', OfficePerson::ACTIVE)->where('can_'.$right, true)->whereNotNull('user_id')->pluck('user_id')->map(strval(...))->all();
    }
}
