<?php

namespace App\Modules\ServiceProviders\Support;

use App\Modules\ServiceBookings\Models\ServiceBooking;
use App\Modules\ServiceCatalog\Support\ServiceSettings;
use App\Modules\ServiceCatalog\Support\Slots;
use App\Modules\ServiceChanges\Models\ServiceMove;
use App\Modules\ServiceProviders\Models\Provider;
use App\Modules\ServiceProviders\Models\ProviderDayOff;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * M81.04 When a provider is free: the slots of its week, less its days off,
 * less the slots that are full (at_once against bookings that wait or are
 * confirmed), and only from lead_hours from now to days_ahead. Reads only;
 * whoever books asks again under the lock of the provider's row. Days are
 * days in Bangladesh, "Y-m-d". Added by hand (batch 22).
 */
final class Availability
{
    /** Free slots of one day. @return list<string> */
    public static function free(Provider $p, string $day): array
    {
        return self::inWindow($day) ? self::slots($p, $day, self::facts([$p], $day, $day)) : [];
    }

    public static function isFree(Provider $p, string $day, string $slot): bool
    {
        return in_array($slot, self::free($p, $day), true);
    }

    /** The first free time from now. @return array{day: string, slot: string}|null */
    public static function next(Provider $p): ?array
    {
        return self::nextOf([$p])[(string) $p->getKey()];
    }

    /** The same for many, in two queries. @param iterable<Provider> $providers @return array<string, array{day: string, slot: string}|null> by provider id */
    public static function nextOf(iterable $providers): array
    {
        $facts = self::facts($providers, self::firstDay(), self::lastDay());
        $out = [];

        foreach ($providers as $p) {
            $out[(string) $p->getKey()] = self::firstOf($p, $facts);
        }

        return $out;
    }

    /** For a list: the next free time of each, and whether it is free at the day (and slot) that was asked. @param iterable<Provider> $providers @return array<string, array{next: array{day: string, slot: string}|null, free: bool}> by provider id */
    public static function look(iterable $providers, ?string $day = null, ?string $slot = null): array
    {
        $facts = self::facts($providers, self::firstDay(), self::lastDay());
        $out = [];

        foreach ($providers as $p) {
            $slots = $day === null || ! self::inWindow($day) ? [] : self::slots($p, $day, $facts);
            $out[(string) $p->getKey()] = ['next' => self::firstOf($p, $facts), 'free' => $day === null || ($slot === null ? $slots !== [] : in_array($slot, $slots, true))];
        }

        return $out;
    }

    /** Is there still room in the slot, whatever the week or the hour says now? $except is the booking that is being confirmed. */
    public static function hasRoom(Provider $p, string $day, string $slot, ?string $except = null): bool
    {
        return ServiceBooking::query()->holding()->where('service_provider_id', $p->getKey())->whereDate('day', $day)->where('slot', $slot)
            ->when($except !== null, fn ($q) => $q->whereKeyNot($except))->count()
            // M81.08 (batch 23): a new time that waits for a yes is taken too.
            + ServiceMove::query()->open()->where('service_provider_id', $p->getKey())->where('to_day', $day)->where('to_slot', $slot)->when($except !== null, fn ($q) => $q->where('service_booking_id', '!=', $except))->count() < $p->at_once;
    }

    /** The free slots of every day of these, in three queries (M81.08, batch 23). @return array<string, list<string>> only days with one */
    public static function freeDays(Provider $p): array
    {
        $facts = self::facts([$p], self::firstDay(), $last = self::lastDay());
        $out = [];

        for ($day = CarbonImmutable::parse(self::firstDay(), 'Asia/Dhaka'); ($at = $day->toDateString()) <= $last; $day = $day->addDay()) {
            if (($slots = self::slots($p, $at, $facts)) !== []) {
                $out[$at] = $slots;
            }
        }

        return $out;
    }

    public static function firstDay(): string
    {
        return CarbonImmutable::now('Asia/Dhaka')->toDateString();
    }

    public static function lastDay(): string
    {
        return CarbonImmutable::now('Asia/Dhaka')->addDays((int) ServiceSettings::get('days_ahead'))->toDateString();
    }

    public static function inWindow(string $day): bool
    {
        return preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $day, $m) === 1 && checkdate((int) $m[2], (int) $m[3], (int) $m[1]) && $day >= self::firstDay() && $day <= self::lastDay();
    }

    /**
     * Days off and taken slots of these providers.
     *
     * @param  iterable<Provider>  $providers
     * @return array{off: array<string, array<string, list<string>|null>>, held: array<string, int>}
     */
    private static function facts(iterable $providers, string $from, string $to): array
    {
        $ids = [];
        foreach ($providers as $p) {
            $ids[] = (string) $p->getKey();
        }

        $off = $held = [];

        if ($ids !== []) {
            foreach (ProviderDayOff::query()->whereIn('service_provider_id', $ids)->whereBetween('day', [$from, $to])->get() as $row) {
                $off[(string) $row->service_provider_id][$row->day->toDateString()] = $row->slots === null ? null : array_values($row->slots);
            }

            $rows = ServiceBooking::query()->holding()->whereIn('service_provider_id', $ids)->whereBetween('day', [$from, $to])->toBase()
                ->select(['service_provider_id', 'day', 'slot', DB::raw('count(*) as n')])->groupBy('service_provider_id', 'day', 'slot')->get();
            foreach ($rows as $row) {
                $held[$row->service_provider_id.'|'.substr((string) $row->day, 0, 10).'|'.$row->slot] = (int) $row->n;
            }
            // M81.08 (batch 23): new times that wait for a yes.
            foreach (ServiceMove::held($ids, $from, $to) as $key => $n) {
                $held[$key] = ($held[$key] ?? 0) + $n;
            }
        }

        return ['off' => $off, 'held' => $held];
    }

    /** @param array{off: array<string, array<string, list<string>|null>>, held: array<string, int>} $facts @return list<string> */
    private static function slots(Provider $p, string $day, array $facts): array
    {
        $id = (string) $p->getKey();
        $off = $facts['off'][$id] ?? [];

        if (array_key_exists($day, $off) && $off[$day] === null) {
            return [];
        }

        $week = (array) ($p->week[(string) CarbonImmutable::parse($day, 'Asia/Dhaka')->dayOfWeek] ?? []);
        $soonest = Carbon::now()->addHours((int) ServiceSettings::get('lead_hours'));

        return array_values(array_filter(Slots::all(), fn (string $slot) => in_array($slot, $week, true) && ! in_array($slot, $off[$day] ?? [], true)
            && ($facts['held'][$id.'|'.$day.'|'.$slot] ?? 0) < $p->at_once && Slots::starts($day, $slot)->gte($soonest)));
    }

    /** @param array{off: array<string, array<string, list<string>|null>>, held: array<string, int>} $facts @return array{day: string, slot: string}|null */
    private static function firstOf(Provider $p, array $facts): ?array
    {
        if ((array) $p->week === []) {
            return null;
        }

        $day = CarbonImmutable::parse(self::firstDay(), 'Asia/Dhaka');
        $last = self::lastDay();

        while (($at = $day->toDateString()) <= $last) {
            if (($slots = self::slots($p, $at, $facts)) !== []) {
                return ['day' => $at, 'slot' => $slots[0]];
            }
            $day = $day->addDay();
        }

        return null;
    }
}
