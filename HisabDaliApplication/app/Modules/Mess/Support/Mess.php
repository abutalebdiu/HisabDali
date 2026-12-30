<?php

namespace App\Modules\Mess\Support;

use App\Models\Business;
use App\Models\Membership;
use App\Modules\Mess\Models\MessMember;
use App\Modules\Mess\Models\MessStay;
use App\Support\Access\CurrentBusiness;
use App\Support\Fields\CustomFields;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * M54 What every part of a mess asks: is it one, what day and month is it,
 * who was here in a time and on which seat. Reading only; the writers are in
 * MessPeople, MessMeals and MessMoney. Whoever writes meals, money or people
 * of a mess waits for lock() first, inside the own transaction.
 *
 * Added by hand (batch 33).
 */
final class Mess
{
    public const TYPE = 'mess';

    /** The account of the members (one line for each party) and the other side of their parts. */
    public const ACCOUNT = '2230';

    public const SHARED = '4991';

    public const MEALS = ['breakfast', 'lunch', 'dinner'];

    public static function on(?Business $business): bool
    {
        return $business !== null && in_array('M54', CustomFields::modulesOn($business), true);
    }

    public static function today(): string
    {
        return CarbonImmutable::now('Asia/Dhaka')->toDateString();
    }

    /** "2026-12" */
    public static function thisMonth(): string
    {
        return substr(self::today(), 0, 7);
    }

    /** @return array{0: string, 1: string} first and last day of "2026-12" */
    public static function days(string $month): array
    {
        $first = CarbonImmutable::parse($month.'-01');

        return [$first->toDateString(), $first->endOfMonth()->toDateString()];
    }

    /** One writer at a time in a mess; inside the caller's transaction, before any row is locked. */
    public static function lock(Business $business): void
    {
        DB::select('SELECT pg_advisory_xact_lock(hashtext(?))', ['mess.'.$business->getKey()]);
    }

    /** Everybody here on at least one day of a time, by name, with the party. @return Collection<int, MessMember> */
    public static function here(Business $business, string $from, ?string $until = null): Collection
    {
        return MessMember::query()->withoutGlobalScope('business')->where('mess_members.business_id', $business->getKey())->between($from, $until ?? $from)
            ->with('party')->get()->sortBy(fn (MessMember $m) => mb_strtolower($m->name()))->values()->toBase();
    }

    /** A member of this mess, also one who left, or null. */
    public static function member(Business $business, ?string $id): ?MessMember
    {
        return $id !== null && \Illuminate\Support\Str::isUuid($id) ? MessMember::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->with('party')->find($id) : null;
    }

    /** The member behind the login that is signed in, here now or the last time; null = none. */
    public static function mine(?Membership $membership = null): ?MessMember
    {
        $membership ??= CurrentBusiness::membership();

        return $membership === null ? null : MessMember::query()->withoutGlobalScope('business')->where('business_id', $membership->business_id)->where('membership_id', $membership->getKey())
            ->with('party')->orderByRaw('left_on IS NOT NULL')->orderByDesc('left_on')->first();
    }

    /** Days a member was here within a time (both ends count), 0 when none. */
    public static function daysHere(MessMember $member, string $from, string $until): int
    {
        $a = max($from, $member->joined_on->toDateString());
        $b = min($until, $member->left_on?->toDateString() ?? $until);

        return $a > $b ? 0 : (int) CarbonImmutable::parse($a)->diffInDays(CarbonImmutable::parse($b)) + 1;
    }

    /**
     * Seats of each member in a time: member id => list of the seat, its rent for a month (null = none set) and the days it was his.
     * The rent is the one of the month the time ends in (batch 51).
     *
     * @return array<string, list<array{seat_id: string, label: string, rent_paisa: ?int, days: int}>>
     */
    public static function seats(Business $business, string $from, string $until): array
    {
        $out = [];

        foreach (MessStay::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('from_on', '<=', $until)
            ->where(fn ($q) => $q->whereNull('until_on')->orWhere('until_on', '>=', $from))->with(['seat.room', 'seat.rents'])->orderBy('from_on')->get() as $stay) {
            $a = max($from, $stay->from_on->toDateString());
            $b = min($until, $stay->until_on?->toDateString() ?? $until);
            $out[(string) $stay->member_id][] = ['seat_id' => (string) $stay->seat_id, 'label' => (string) $stay->seat?->label(), 'rent_paisa' => $stay->seat?->rentIn(substr($until, 0, 7)), 'days' => (int) CarbonImmutable::parse($a)->diffInDays(CarbonImmutable::parse($b)) + 1];
        }

        return $out;
    }

    /**
     * A sum divided by weights, together exactly the sum: the paisa that cannot be divided go one by one to the largest remainders.
     *
     * @param  array<string, int>  $weights
     * @return array<string, int>
     */
    public static function divide(int $paisa, array $weights): array
    {
        $weights = array_filter($weights, fn (int $w) => $w > 0);
        $all = array_sum($weights);

        if ($all === 0) {
            return [];
        }

        $sign = $paisa < 0 ? -1 : 1;
        $sum = (string) abs($paisa);
        $out = $rest = [];

        foreach ($weights as $id => $w) {
            $product = bcmul($sum, (string) $w);
            $out[$id] = (int) bcdiv($product, (string) $all, 0);
            $rest[$id] = (int) bcmod($product, (string) $all);
        }

        $left = abs($paisa) - array_sum($out);
        arsort($rest);

        foreach (array_keys($rest) as $id) {
            if ($left-- <= 0) {
                break;
            }
            $out[$id]++;
        }

        return array_map(fn (int $p) => $p * $sign, $out);
    }
}
