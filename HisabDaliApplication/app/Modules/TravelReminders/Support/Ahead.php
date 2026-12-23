<?php

namespace App\Modules\TravelReminders\Support;

use App\Models\Business;
use App\Modules\TravelBookings\Models\TravelBooking;
use App\Modules\TravelBookings\Models\TravelBookingLine;
use App\Modules\TravelPackages\Models\TravelGroup;
use App\Modules\TravelPackages\Support\TravelSettings;
use App\Modules\Travellers\Models\Traveller;
use App\Modules\Travellers\Support\Travellers;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * M44.06 What is ahead of a travel agency, read from its groups, bookings
 * and travellers as they are now: who leaves, who comes back, whose papers
 * are not in order. The rules for papers are those of M44.02
 * (Travellers::papersFor). Added by hand (batch 28).
 */
final class Ahead
{
    /**
     * Groups that leave in the next days, the next one first; those whose day is over and that are still not set out come first.
     *
     * @return list<array{group: TravelGroup, left: int, people: int, lacking: int}> left below 0: the day is over
     */
    public static function leaving(Business $business, int $days): array
    {
        return self::rows($business, self::groups($business)->whereIn('state', [TravelGroup::PLANNED, TravelGroup::ACTIVE])->where('departs_on', '<=', self::day($days))->orderBy('departs_on')->orderBy('name')->get(), 'departs_on');
    }

    /** Groups on their way that come back in the next days, late ones first. @return list<array{group: TravelGroup, left: int, people: int, lacking: int}> */
    public static function returning(Business $business, int $days): array
    {
        return self::rows($business, self::groups($business)->where('state', TravelGroup::TRAVELLING)->where('returns_on', '<=', self::day($days))->orderBy('returns_on')->orderBy('name')->get(), 'returns_on', false);
    }

    /**
     * People whose papers are not in order, by group. Somebody without a name yet counts when the package needs papers at all.
     *
     * @param  iterable<TravelGroup>  $groups  with their package
     * @return array<string, array{people: int, lacking: int}>
     */
    public static function counts(Business $business, iterable $groups): array
    {
        $groups = collect($groups)->keyBy(fn (TravelGroup $g) => (string) $g->getKey());
        $out = $groups->map(fn () => ['people' => 0, 'lacking' => 0])->all();

        foreach ($out === [] ? [] : self::bookings($business, array_keys($out))->get() as $booking) {
            $booking->setRelation('group', $groups[(string) $booking->group_id]);
            $rows = self::people($business, $booking);
            $out[(string) $booking->group_id]['people'] += count($rows);
            $out[(string) $booking->group_id]['lacking'] += count(array_filter($rows, fn (array $r) => $r['lacking'] !== []));
        }

        return $out;
    }

    /**
     * What is still missing for whom in one group, booking by booking; only bookings with somebody in it.
     *
     * @return list<array{booking: TravelBooking, rows: list<array{line: TravelBookingLine, name: ?string, traveller: ?Traveller, lacking: list<array{kind: string, state: string, text: string}>}>}>
     */
    public static function missing(Business $business, TravelGroup $group): array
    {
        $out = [];

        foreach (self::bookings($business, [(string) $group->getKey()])->with(['party', 'operation'])->orderBy('created_at')->orderBy('id')->get() as $booking) {
            $booking->setRelation('group', $group);
            $rows = array_values(array_filter(self::people($business, $booking), fn (array $r) => $r['lacking'] !== []));
            $rows === [] || $out[] = ['booking' => $booking, 'rows' => $rows];
        }

        return $out;
    }

    /**
     * The people of one booking and what their papers lack.
     *
     * @param  TravelBooking  $booking  with group.package and lines.traveller
     * @return list<array{line: TravelBookingLine, name: ?string, traveller: ?Traveller, lacking: list<array{kind: string, state: string, text: string}>}>
     */
    public static function people(Business $business, TravelBooking $booking): array
    {
        $package = $booking->group->package;
        $needs = $package->needs_passport || $package->needs_visa || $package->needs_vaccine;
        $settings = TravelSettings::of($business);

        return $booking->lines->map(fn (TravelBookingLine $line) => [
            'line' => $line, 'name' => $line->who(), 'traveller' => $line->traveller,
            'lacking' => match (true) {
                $line->traveller !== null => Travellers::lacking($line->traveller, $booking->group, $settings),
                $needs => [['kind' => 'name', 'state' => 'missing', 'text' => (string) __('travel_reminders.no_name')]],
                default => [],
            },
        ])->values()->all();
    }

    /**
     * Something of this booking the customer has to bring. A visa the agency makes itself is not asked for.
     *
     * @param  array<string, mixed>  $set  ReminderSettings::of
     */
    public static function toBring(Business $business, TravelBooking $booking, array $set): bool
    {
        $package = $booking->group->package;
        $visa = (int) $set['visa_ours'] !== 1;

        if (! $package->needs_passport && ! $package->needs_vaccine && ! ($package->needs_visa && $visa)) {
            return false;
        }

        foreach (self::people($business, $booking) as $row) {
            foreach ($row['lacking'] as $paper) {
                if ($paper['kind'] !== 'visa' || $visa) {
                    return true;
                }
            }
        }

        return false;
    }

    /** Travellers whose passport or visa ends in the next days, the earliest first. @return Collection<int, Traveller> */
    public static function ending(Business $business, int $days, int $limit): Collection
    {
        [$from, $until] = [ReminderSettings::today(), self::day($days)];

        return $days < 1 ? collect() : Traveller::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->active()->with('party')
            ->where(fn ($q) => $q->whereBetween('passport_until', [$from, $until])->orWhereBetween('visa_until', [$from, $until]))
            ->orderByRaw('least(case when passport_until >= ? then passport_until end, case when visa_until >= ? then visa_until end)', [$from, $from])->orderBy('name')->limit($limit)->get();
    }

    public static function day(int $days): string
    {
        return ReminderSettings::now()->addDays($days)->toDateString();
    }

    /** Whole days from today; below 0 when it is over. */
    public static function left(\DateTimeInterface $day): int
    {
        return (int) CarbonImmutable::parse(ReminderSettings::today())->diffInDays(CarbonImmutable::parse($day->format('Y-m-d')), false);
    }

    /** Bookings that have their seats and have not left, with their people; who waits for a seat is not in it. @param list<string> $groupIds @return Builder<TravelBooking> */
    public static function bookings(Business $business, array $groupIds): Builder
    {
        return TravelBooking::query()->withoutGlobalScope('business')->where('travel_bookings.business_id', $business->getKey())->whereIn('group_id', $groupIds)
            ->where('state', TravelBooking::ACTIVE)->with('lines.traveller');
    }

    /** @return Builder<TravelGroup> */
    private static function groups(Business $business): Builder
    {
        return TravelGroup::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->with(['package', 'operation']);
    }

    /** @param Collection<int, TravelGroup> $groups @return list<array{group: TravelGroup, left: int, people: int, lacking: int}> */
    private static function rows(Business $business, Collection $groups, string $day, bool $papers = true): array
    {
        $counts = $papers ? self::counts($business, $groups) : [];

        return $groups->map(fn (TravelGroup $g) => ['group' => $g, 'left' => self::left($g->{$day})] + ($counts[(string) $g->getKey()] ?? ['people' => 0, 'lacking' => 0]))->values()->all();
    }
}
