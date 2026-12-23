<?php

namespace App\Modules\TravelReminders\Support;

use App\Models\Business;
use App\Modules\TravelBookings\Models\TravelBooking;
use App\Modules\TravelBookings\Support\DueList;
use App\Modules\TravelPackages\Models\TravelGroup;
use App\Modules\TravelReminders\Models\TravelMessage;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * M44.06 "বলতে হবে": which customer has to be told what now, worked out from
 * the bookings as they are at this moment: the group leaves in a few days,
 * papers are still to be brought, an instalment is due soon. Each once for
 * the day it is about; a group on another day is told again. The page and
 * the job of the SMS read the same list. Added by hand (batch 28).
 */
final class Telling
{
    /** @return Collection<int, TellItem> what is nearest first */
    public static function of(Business $business, ?string $bookingId = null): Collection
    {
        $set = ReminderSettings::of($business);
        $found = [...self::journeys($business, $set, $bookingId), ...self::dues($business, $set, $bookingId)];

        if ($found === []) {
            return collect();
        }

        $told = [];

        foreach (self::rows($business)->whereIn('booking_id', array_unique(array_map(fn (TellItem $i) => (string) $i->booking->getKey(), $found)))->get(['booking_id', 'kind', 'about', 'state']) as $row) {
            $told[$row->booking_id.$row->kind.$row->about->toDateString()] = $row->state;
        }

        $list = collect($found)->filter(fn (TellItem $i) => in_array($told[$i->key()] ?? null, [null, TravelMessage::FAILED], true))
            ->sortBy(fn (TellItem $i) => [$i->days, array_search($i->kind, TravelMessage::KINDS, true), (string) $i->booking->party?->name, $i->key()])->values();
        $agreed = Consents::among($business, $list->map(fn (TellItem $i) => (string) $i->booking->party_id)->unique()->values()->all());

        return $list->each(function (TellItem $item) use ($business, $set, $agreed, $told) {
            $item->noSms = match (true) {
                (int) $set['sms'] !== 1 => 'off',
                $item->mobile() === null => 'no_mobile',
                (bool) $item->booking->party->sms_opt_out => 'opted_out',
                ! ($agreed[(string) $item->booking->party_id] ?? false) => 'not_agreed',
                // The words want the hour and the place, and they are not written on the group yet.
                $item->kind === TravelMessage::DEPARTURE && ! Gather::known($item->booking->group) && TellWords::saysWhere($business) => 'no_gather',
                isset($told[$item->key()]) => 'failed',
                default => null,
            };
        });
    }

    /** The same thing as it stands now, or null when it need not be said any more. */
    public static function find(Business $business, string $bookingId, string $kind, string $about): ?TellItem
    {
        return self::of($business, $bookingId)->first(fn (TellItem $i) => $i->kind === $kind && $i->about === $about);
    }

    /** @return Builder<TravelMessage> */
    public static function rows(Business $business): Builder
    {
        return TravelMessage::query()->withoutGlobalScope('business')->where('business_id', $business->getKey());
    }

    /** Departures and papers. @param array<string, mixed> $set @return list<TellItem> */
    private static function journeys(Business $business, array $set, ?string $bookingId): array
    {
        $days = max((int) $set['departure_days'], (int) $set['papers_days']);

        if ($days < 1) {
            return [];
        }

        $groups = TravelGroup::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('state', TravelGroup::ACTIVE)->whereBetween('departs_on', [ReminderSettings::today(), Ahead::day($days)])
            ->with(['package', 'operation'])->get()->keyBy(fn (TravelGroup $g) => (string) $g->getKey());
        $out = [];

        foreach ($groups->isEmpty() ? [] : Ahead::bookings($business, $groups->keys()->all())->when($bookingId, fn ($q) => $q->whereKey($bookingId))->with(['party', 'operation'])->get() as $booking) {
            $group = $groups[(string) $booking->group_id];
            $booking->setRelation('group', $group);
            [$about, $left] = [$group->departs_on->toDateString(), Ahead::left($group->departs_on)];

            if ($left <= (int) $set['departure_days'] && (int) $set['departure_days'] > 0 && ($group->gather_at === null || $group->gather_at->isFuture())) {
                $out[] = new TellItem($booking, TravelMessage::DEPARTURE, $about, $left);
            }

            if ($left > 0 && $left <= (int) $set['papers_days'] && Ahead::toBring($business, $booking, $set)) {
                $out[] = new TellItem($booking, TravelMessage::PAPERS, $about, $left);
            }
        }

        return $out;
    }

    /** Instalments that are due soon; what is late stands on the page of instalments. @param array<string, mixed> $set @return list<TellItem> */
    private static function dues(Business $business, array $set, ?string $bookingId): array
    {
        $span = [ReminderSettings::today(), Ahead::day((int) $set['due_days'])];

        // Most days there is none: then the ledger is not read at all.
        if ((int) $set['due_days'] < 1 || ! DB::table('travel_dues')->where('business_id', $business->getKey())->whereBetween('due_on', $span)->when($bookingId, fn ($q) => $q->where('booking_id', $bookingId))->exists()) {
            return [];
        }

        $groupId = $bookingId === null ? null : TravelBooking::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->whereKey($bookingId)->value('group_id');
        $sums = $bookings = [];

        foreach (DueList::open($business, $groupId) as $row) {
            $id = (string) $row['booking']->getKey();

            if ($row['due_on'] >= $span[0] && $row['due_on'] <= $span[1] && ($bookingId === null || $bookingId === $id)) {
                $bookings[$id] = $row['booking'];
                $sums[$id][$row['due_on']] = ($sums[$id][$row['due_on']] ?? 0) + $row['left'];
            }
        }

        $out = [];

        foreach ($sums as $id => $days) {
            foreach ($days as $day => $left) {
                $out[] = new TellItem($bookings[$id], TravelMessage::DUE, (string) $day, Ahead::left(new \DateTimeImmutable((string) $day)), $left);
            }
        }

        return $out;
    }
}
