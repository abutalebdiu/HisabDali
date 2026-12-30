<?php

namespace App\Modules\ServiceMembers\Support;

use App\Models\User;
use App\Modules\ServiceBookings\Models\ServiceBooking;
use App\Modules\ServiceMembers\Models\ServiceMembership;
use App\Modules\ServiceOffices\Models\OfficePerson;
use App\Modules\ServiceOffices\Models\ServiceOffice;
use App\Modules\ServiceProviders\Models\Provider;
use App\Modules\Stock\Support\Num;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;

/**
 * M81.16 Who is a member, and what that changes on a booking. Reads only.
 *
 * The terms are frozen in the booking when it is given to a provider
 * (Bookings::give): the percent of that provider, the fee that falls away,
 * and whose membership it was. They hold until the bill, also when the
 * membership is over by then or the provider changed the percent. BillFigures
 * makes the line of the bill from them. A free visit under a warranty and a
 * visit of a yearly contract have none of it. Added by hand (batch 48).
 */
final class Members
{
    /** The membership that counts on this day (today when none is given): that of the office for work of an office, else the person's own. */
    public static function of(?User $user, ?string $officeId = null, CarbonInterface|string|null $day = null): ?ServiceMembership
    {
        if ($user === null && $officeId === null) {
            return null;
        }

        $day = $day instanceof CarbonInterface ? Carbon::instance($day)->timezone('Asia/Dhaka')->toDateString() : ($day ?? Carbon::now('Asia/Dhaka')->toDateString());

        return ServiceMembership::query()->ownedBy((string) $user?->getKey(), $officeId)->on($day)->orderBy('starts_on')->first();
    }

    /** Offices this person manages now: they may buy a membership for them and see what it saved. @return array<string, string> id => name */
    public static function officesOf(User $user): array
    {
        return OfficePerson::query()->where('user_id', $user->getKey())->where('state', OfficePerson::ACTIVE)->where('can_manage', true)->whereHas('office', fn ($q) => $q->where('state', ServiceOffice::ACTIVE))->with('office')->get()
            ->mapWithKeys(fn (OfficePerson $p) => [(string) $p->service_office_id => (string) $p->office->name])->sort()->all();
    }

    /** What this provider takes off for this membership, in hundredths of a percent of the labour. */
    public static function percent(?ServiceMembership $membership, Provider $provider): int
    {
        return $membership?->provider_off ? max(0, min(10000, (int) $provider->member_bp)) : 0;
    }

    /** Behind the figures of a price that the form sends back (Bookings::seen): nobody books with a smaller discount than the page showed. Nothing without one. */
    public static function mark(int $bp): string
    {
        return $bp > 0 ? '-m'.$bp : '';
    }

    /** @return array{0: ?string, 1: int} the figures without that mark, and the percent it promised */
    public static function unmark(?string $seen): array
    {
        return $seen !== null && preg_match('/^(.*)-m(\d{1,5})$/', $seen, $m) === 1 ? [$m[1], (int) $m[2]] : [$seen, 0];
    }

    /** What comes off a price that is known before the work. */
    public static function off(int $paisa, int $bp): int
    {
        return Num::mulDiv(max(0, $paisa), $bp, 10000);
    }

    /**
     * The terms of this booking for whoever is a member. One who was a member when it was booked stays one for it, also at a new pick.
     *
     * @param  array<string, int|string>  $terms  ServiceTerms::now()
     * @return array<string, int|string>
     */
    public static function terms(ServiceBooking $booking, Provider $provider, array $terms): array
    {
        $row = $booking->getAttributes();

        if (($row['user_id'] ?? null) === null || ($row['parent_id'] ?? null) !== null || ($row['service_contract_id'] ?? null) !== null) {
            return $terms;
        }

        $office = isset($row['service_office_id']) ? (string) $row['service_office_id'] : null;
        $user = User::query()->find($row['user_id']);
        $membership = self::of($user, $office) ?? ($booking->created_at === null ? null : self::of($user, $office, $booking->created_at));

        if ($membership === null) {
            return $terms;
        }

        $fee = $membership->no_fee ? max(0, (int) $terms['buyer_fee_paisa']) : 0;
        $bp = self::percent($membership, $provider);

        return $fee === 0 && $bp === 0 ? $terms : array_replace($terms, [
            'buyer_fee_paisa' => (int) $terms['buyer_fee_paisa'] - $fee, 'less_bp' => $bp, 'member_id' => (string) $membership->getKey(), 'member_fee_paisa' => $fee,
        ]);
    }
}
