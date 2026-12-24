<?php

namespace App\Modules\FlatCharges\Support;

use App\Models\Business;
use App\Models\Schedule;
use App\Modules\Flats\Models\Flat;
use App\Modules\Flats\Support\FlatException;
use App\Modules\Flats\Support\Flats;
use App\Modules\Flats\Support\FlatSettings;
use App\Modules\Ledger\Support\Money;
use App\Modules\RegularDues\Support\DuePlans;
use App\Modules\RegularDues\Support\DuesException;
use App\Support\Audit\Audit;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * M50.02 How much each flat pays every month, and how much of it into the
 * reserve fund: for many flats in one press, from a month on; the end of it;
 * a month (or a part of one) that need not be paid; what a flat owed before
 * HisabDali. Written through RegularDues\Support\DuePlans; every month falls
 * due on its first day. Sums stay out of the change log. Added by hand
 * (batch 31).
 */
final class Rates
{
    public const EQUAL = 'equal';

    public const SIZE = 'size';

    public const OWN = 'own';

    /** The same for every flat, by square foot, or a sum for each. */
    public const WAYS = [self::EQUAL, self::SIZE, self::OWN];

    /** The rest of a month of which a part was let off. */
    public const PART = 'part';

    /** What each flat would pay by a way. @param iterable<Flat> $flats @param array<string, ?int> $own flat id => paisa @return array<string, ?int> flat id => paisa; null = the size is not written */
    public static function sums(iterable $flats, string $way, ?int $paisa, array $own = []): array
    {
        $out = [];

        foreach ($flats as $flat) {
            $id = (string) $flat->getKey();
            $out[$id] = match ($way) {
                self::SIZE => $flat->sq_ft === null ? null : (int) $paisa * $flat->sq_ft,
                self::OWN => (int) ($own[$id] ?? 0),
                default => (int) $paisa,
            };
        }

        return $out;
    }

    /**
     * From a month on each of these flats pays so much. 0 = nothing any more
     * from that month; null = it stays as it is.
     *
     * @param  array<string, array{charge?: ?int, reserve?: ?int}>  $rows  flat id => paisa a month
     * @param  string  $month  YYYY-MM
     * @return int flats with a change
     *
     * @throws FlatException|DuesException nobody, not_flat, sum_max, month_before
     */
    public static function set(Business $business, array $rows, string $month, string $userId): int
    {
        return DB::transaction(function () use ($business, $rows, $month, $userId) {
            Flats::lock($business);
            $flats = Flats::active($business)->keyBy(fn (Flat $f) => (string) $f->getKey());
            $rows === [] && throw Charges::no('nobody', [], 'pick');
            $plans = Charges::plans((string) $business->getKey(), array_keys($rows));
            $n = 0;

            foreach ($rows as $id => $row) {
                $flat = $flats->get($id) ?? throw Charges::no('not_flat', [], 'pick');
                $changed = false;

                foreach ([Charges::CHARGE, Charges::RESERVE] as $kind) {
                    if (($row[$kind] ?? null) !== null) {
                        self::most($flat, (int) $row[$kind]);
                        $changed = self::one($business, $flat, $kind, self::main($plans[$id][$kind] ?? collect()), (int) $row[$kind], $month.'-01', $userId) || $changed;
                    }
                }

                $changed && $n++;
            }

            $n > 0 && Audit::record('community.building.charge.rates', $business, summary: __('flat_charges.audit.rates', ['n' => Display::number($n), 'month' => self::month($month, 'bn')], 'bn'), meta: ['flats' => $n, 'from' => $month], business: $business);

            return $n;
        });
    }

    /** The regular agreement that counts for a day (or begins next), by kind. @return array<string, ?Schedule> */
    public static function now(Flat $flat, ?string $day = null): array
    {
        return self::nows((string) $flat->business_id, [(string) $flat->getKey()], $day)[(string) $flat->getKey()] ?? [Charges::CHARGE => null, Charges::RESERVE => null];
    }

    /** @param list<string> $flatIds @return array<string, array<string, ?Schedule>> flat id => charge, reserve => agreement */
    public static function nows(string $businessId, array $flatIds, ?string $day = null): array
    {
        $day ??= FlatSettings::today();
        $out = [];

        foreach (Charges::plans($businessId, $flatIds) as $id => $kinds) {
            foreach ([Charges::CHARGE, Charges::RESERVE] as $kind) {
                $out[$id][$kind] = DuePlans::now(self::main($kinds[$kind] ?? collect()), $day);
            }
        }

        return $out;
    }

    /** What a flat owed before HisabDali was used; 0 takes it back. @throws FlatException no_charge, sum_max */
    public static function opening(Flat $flat, int $paisa): void
    {
        DB::transaction(function () use ($flat, $paisa) {
            Flats::lock(Business::query()->findOrFail($flat->business_id));
            self::most($flat, $paisa);
            $first = self::main(DuePlans::of((string) $flat->business_id, DuePlans::CHARGE, [(string) $flat->getKey()]))->first() ?? throw Charges::no('no_charge', ['flat' => $flat->label()], 'opening');
            DuePlans::opening($first, $paisa);
            self::log('opening', $flat);
        });
    }

    /**
     * One due day of an agreement (a month of the charge, a single due) need
     * not be paid, or only a part of it: then the rest stands as a single due
     * of the same day.
     *
     * @param  int  $left  what still has to be paid, 0 = nothing
     *
     * @throws FlatException|DuesException no_day, off_already, left, why
     */
    public static function letOff(Flat $flat, string $planId, string $day, int $left, string $why, string $userId): void
    {
        DB::transaction(function () use ($flat, $planId, $day, $left, $why, $userId) {
            $business = Business::query()->findOrFail($flat->business_id);
            Flats::lock($business);
            [$kind, $plan] = self::plan($flat, $planId);
            $why = trim($why);
            mb_strlen($why) >= 3 || throw Charges::no('why', [], 'why');
            in_array($day, DuePlans::daysOf($plan, $day), true) || throw Charges::no('no_day', [], 'day');
            isset(self::offs($plan)[$day]) && throw Charges::no('off_already', [], 'day');
            ($left >= 0 && $left < (int) $plan->amount_paisa) || throw Charges::no('left', ['sum' => Money::show((int) $plan->amount_paisa)], 'left');
            str_starts_with((string) $plan->notes, 'part:') && throw Charges::no('part_again', [], 'left');
            DuePlans::letOff($plan, $day, $why);

            if ($left > 0) {
                DuePlans::once($business, $plan->schedule_type, $flat->asset, $left, $day, $kind === Charges::EXTRA ? (string) $plan->title : self::month(substr($day, 0, 7), 'bn'), $userId,
                    ['series' => $kind === Charges::EXTRA ? DuePlans::series($plan) : self::PART, 'notes' => 'part:'.$plan->getKey().':'.$day]);
            }

            self::log('let_off', $flat, ['day' => $day, 'part' => $left > 0, 'reason' => $why]);
        });
    }

    /** It has to be paid after all. @throws FlatException no_day */
    public static function letOffBack(Flat $flat, string $planId, string $day): void
    {
        DB::transaction(function () use ($flat, $planId, $day) {
            Flats::lock(Business::query()->findOrFail($flat->business_id));
            [, $plan] = self::plan($flat, $planId);
            isset(self::offs($plan)[$day]) || throw Charges::no('no_day', [], 'day');
            DuePlans::letOff($plan, $day, null);
            $part = self::part(DuePlans::of((string) $flat->business_id, $plan->schedule_type, [(string) $flat->getKey()]), $plan, $day);
            $part === null || DuePlans::cancel($part);
            self::log('let_off_back', $flat, ['day' => $day]);
        });
    }

    /** What was let off of a flat, the newest first. @return Collection<int, object{plan: string, day: string, kind: string, title: ?string, amount: int, left: int, why: string}> */
    public static function letOffs(Flat $flat): Collection
    {
        $out = collect();

        foreach (Charges::plans((string) $flat->business_id, [(string) $flat->getKey()])[(string) $flat->getKey()] ?? [] as $kind => $plans) {
            foreach ($plans as $plan) {
                foreach (self::offs($plan) as $day => $why) {
                    if ($plan->ends_on !== null && $day > $plan->ends_on->toDateString()) {
                        continue; // The charge has ended before that month.
                    }

                    $out->push((object) ['plan' => (string) $plan->getKey(), 'day' => (string) $day, 'kind' => $kind, 'title' => DuePlans::isOnce($plan) ? $plan->title : null, 'amount' => (int) $plan->amount_paisa,
                        'left' => (int) self::part($plans, $plan, (string) $day)?->amount_paisa, 'why' => (string) $why]);
                }
            }
        }

        return $out->sortByDesc('day')->values();
    }

    /** For Flats::putAway(): nothing is owed or paid ahead, and the agreements end today. Inside the caller's transaction. @throws FlatException owes, ahead */
    public static function closing(Business $business, Flat $flat): void
    {
        $state = Charges::state($flat);
        $state['owed'] > 0 && throw new FlatException('owes', ['flat' => $flat->label(), 'sum' => Money::show($state['owed'])], 'reason');
        $state['ahead'] > 0 && throw new FlatException('ahead', ['flat' => $flat->label(), 'sum' => Money::show($state['ahead'])], 'reason');
        $today = FlatSettings::today();

        foreach (Charges::plans((string) $business->getKey(), [(string) $flat->getKey()])[(string) $flat->getKey()] ?? [] as $plans) {
            foreach ($plans as $plan) {
                if ($plan->starts_on->toDateString() > $today) {
                    DuePlans::cancel($plan);
                } elseif ($plan->ends_on === null || $plan->ends_on->toDateString() > $today) {
                    DuePlans::stop($plan, $today);
                }
            }
        }
    }

    /** "ডিসেম্বর ২০২৬" of 2026-12. */
    public static function month(string $month, ?string $locale = null): string
    {
        $day = CarbonImmutable::parse(substr($month, 0, 7).'-01')->locale($locale ?? app()->getLocale());

        return $day->translatedFormat('F').' '.($locale === null ? Display::digits($day->format('Y')) : ($locale === 'bn' ? strtr($day->format('Y'), array_combine(range(0, 9), ['০', '১', '২', '৩', '৪', '৫', '৬', '৭', '৮', '৯'])) : $day->format('Y')));
    }

    /** The regular agreements, without the rests of months let off. @param Collection<int, Schedule> $plans @return Collection<int, Schedule> */
    public static function main(Collection $plans): Collection
    {
        return $plans->filter(fn (Schedule $s) => DuePlans::series($s) === Charges::MAIN && ! DuePlans::isOnce($s))->values();
    }

    // ------------------------------------------------------------------ steps

    /** @param Collection<int, Schedule> $plans the regular ones of this flat and kind, oldest first */
    private static function one(Business $business, Flat $flat, string $kind, Collection $plans, int $sum, string $from, string $userId): bool
    {
        // One that was ended before it began stands in nobody's way.
        $plans = $plans->filter(fn (Schedule $s) => $s->ends_on === null || $s->ends_on >= $s->starts_on);
        $last = $plans->last();
        $before = CarbonImmutable::parse($from)->subDay()->toDateString();
        $begin = fn (array $more = []) => DuePlans::start($business, Charges::TYPES[$kind], $flat->asset, $sum, 'monthly', $from, $userId, $more);

        if ($last === null || ($last->ends_on !== null && $last->ends_on->toDateString() < $from)) {
            // Nothing runs then: begin, or it has ended already.
            $sum > 0 && $begin();

            return $sum > 0;
        }

        $start = $last->starts_on->toDateString();

        if ($from < $start) {
            // Earlier than was written: only the very first agreement moves, and only while it is as it was made.
            $plans->count() === 1 && self::offs($last) === [] && $sum > 0 || throw Charges::no('month_before', ['flat' => $flat->label(), 'month' => self::month($start)], 'month');
            $opening = (int) (((array) $last->getAttribute('attributes'))['opening_paisa'] ?? 0);
            DuePlans::cancel($last);
            $begin(['opening_paisa' => $opening]);

            return true;
        }

        if ($sum === 0 || $last->ends_on !== null) {
            DuePlans::stop($last, $before);
            // The rest of a month that was let off in part goes with the month.
            DuePlans::of($business, Charges::TYPES[$kind], [(string) $flat->getKey()], self::PART)->filter(fn (Schedule $s) => $s->starts_on->toDateString() >= $from)->each(fn (Schedule $s) => DuePlans::cancel($s));
            $sum > 0 && $begin();

            return true;
        }

        if ((int) $last->amount_paisa === $sum) {
            return false;
        }

        DuePlans::change($last, $sum, $from, $userId);

        return true;
    }

    /** @return array{0: string, 1: Schedule} kind and agreement of this flat */
    private static function plan(Flat $flat, string $planId): array
    {
        foreach (Charges::plans((string) $flat->business_id, [(string) $flat->getKey()])[(string) $flat->getKey()] ?? [] as $kind => $plans) {
            if (($plan = $plans->first(fn (Schedule $s) => (string) $s->getKey() === $planId)) !== null) {
                return [$kind, $plan];
            }
        }

        throw Charges::no('no_day', [], 'day');
    }

    /**
     * The rest of a due day that was let off in part. A month has one, whichever
     * agreement holds it now: another rate moves the month to a new agreement.
     *
     * @param  Collection<int, Schedule>  $plans  all of this flat and kind
     */
    private static function part(Collection $plans, Schedule $plan, string $day): ?Schedule
    {
        return $plans->first(fn (Schedule $s) => DuePlans::isOnce($plan) ? $s->notes === 'part:'.$plan->getKey().':'.$day : DuePlans::series($s) === self::PART && $s->starts_on->toDateString() === $day);
    }

    /** @return array<string, string> day => why */
    private static function offs(Schedule $plan): array
    {
        return (array) (((array) $plan->getAttribute('attributes'))['let_off'] ?? []);
    }

    public static function most(Flat $flat, int $paisa): void
    {
        $most = (int) FlatSettings::get('money_max') * 100;
        ($paisa >= 0 && $paisa <= $most) || throw Charges::no('sum_max', ['flat' => $flat->label(), 'most' => Money::show($most)], 'sum');
    }

    /** @param array<string, mixed> $meta */
    private static function log(string $what, Flat $flat, array $meta = []): void
    {
        Audit::record('community.building.charge.'.$what, $flat, summary: __('flat_charges.audit.'.$what, ['flat' => $flat->label()], 'bn'), meta: $meta, business: (string) $flat->business_id);
    }
}
