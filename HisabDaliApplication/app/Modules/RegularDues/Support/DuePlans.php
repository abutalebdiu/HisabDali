<?php

namespace App\Modules\RegularDues\Support;

use App\Models\Asset;
use App\Models\Business;
use App\Models\Schedule;
use App\Modules\Parties\Models\Party;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * What somebody gives every week, month or year: the subscription of a donor
 * of a mosque (M48.02) and the savings of a member of an association
 * (M49.02). The plan (Plan 01, part ঙ২) makes a regular due a schedule of
 * M41.03 and no table of its own, so one agreement is one schedule: party,
 * amount, rule, first and last day.
 *
 * Its days are never written down: days() works them out, and state() lays
 * the money that came over them, the oldest first. So nobody has to say for
 * which month a payment is, and undoing a payment opens the right month again
 * by itself. The money is the caller's to count, from the ledger.
 *
 * Another amount from a day on ends the old schedule and begins a new one.
 * All schedules of one party, type and series belong together. In
 * schedules.attributes: series (a member may save in two ways), opening_paisa
 * (owed from before HisabDali), let_off (day => why it need not be paid).
 *
 * Batch 31: what a flat pays (M50.02, M50.04) belongs to the flat and not to
 * who lives there now, so those types (BY_ASSET) hang on the asset and have no
 * party; and once() writes one single due (a levy for the lift): an agreement
 * with one day. Several of those may stand side by side, so state() takes them
 * together and lays the money over all days by date.
 *
 * The type is one of OperationSettings schedule.no_days: no list of tasks, no
 * morning notice and no phone gets it, since it tells what somebody gives.
 *
 * The only writer of these schedules. Added by hand (batch 30).
 */
final class DuePlans
{
    public const SUBSCRIPTION = 'subscription';

    public const SAVING = 'saving';

    /** What a flat pays: the service charge, its part of the reserve fund, single dues. */
    public const CHARGE = 'flat_charge';

    public const RESERVE = 'flat_reserve';

    public const EXTRA = 'flat_extra';

    /** These belong to an asset, not to a person. */
    public const BY_ASSET = [self::CHARGE, self::RESERVE, self::EXTRA];

    public const FREQS = ['weekly', 'monthly', 'yearly'];

    /** Days worked out at most for one agreement (100 years of weeks). */
    private const MAX_DAYS = 5200;

    /** @return Collection<int, Schedule> the agreements of a business, oldest first; of some parties (or assets, for the types BY_ASSET) when given */
    public static function of(Business|string $business, string $type, ?array $ids = null, ?string $series = null): Collection
    {
        return Schedule::query()->withoutGlobalScope('business')->where('business_id', $business instanceof Business ? $business->getKey() : $business)
            ->where('schedule_type', $type)->where('status', '!=', Schedule::CANCELLED)
            ->when($ids !== null, fn ($q) => $q->whereIn(self::column($type), $ids))
            ->orderBy('starts_on')->orderBy('created_at')->orderBy('id')->get()
            ->when($series !== null, fn (Collection $c) => $c->filter(fn (Schedule $s) => self::series($s) === $series)->values());
    }

    public static function series(Schedule $plan): string
    {
        return (string) (self::more($plan)['series'] ?? 'main');
    }

    /** The agreement that counts on a day, or the next one to begin. @param Collection<int, Schedule> $plans of one party and series */
    public static function now(Collection $plans, string $day): ?Schedule
    {
        return $plans->first(fn (Schedule $s) => self::runs($s, $day));
    }

    /** Does it count on the day or later? One that was ended before it began (stop()) never does. */
    public static function runs(Schedule $plan, string $day): bool
    {
        return $plan->ends_on === null || $plan->ends_on->toDateString() >= max($day, $plan->starts_on->toDateString());
    }

    /**
     * A new agreement. One at a time for a party (or an asset), type and series.
     *
     * @param  array{series?: string, opening_paisa?: int, notes?: ?string, title?: ?string}  $more
     *
     * @throws DuesException amount, freq, there
     */
    public static function start(Business $business, string $type, Party|Asset $who, int $amount, string $freq, string $from, ?string $userId = null, array $more = []): Schedule
    {
        $amount > 0 || throw new DuesException('amount', [], 'amount');
        in_array($freq, self::FREQS, true) || throw new DuesException('freq', [], 'freq');
        $series = (string) ($more['series'] ?? 'main');

        return DB::transaction(function () use ($business, $type, $who, $amount, $freq, $from, $userId, $more, $series) {
            self::lock($business, $who, $type);
            $have = self::of($business, $type, [(string) $who->getKey()], $series);

            if ($have->contains(fn (Schedule $s) => self::runs($s, $from))) {
                throw new DuesException('there', [], self::column($type));
            }

            return self::make((string) $business->getKey(), $type, (string) $who->getKey(), $amount, $freq, $from, $userId, array_filter([
                'series' => $series, 'opening_paisa' => max(0, (int) ($more['opening_paisa'] ?? 0)) ?: null,
            ], fn ($v) => $v !== null), $more['title'] ?? null, $more['notes'] ?? null);
        });
    }

    /**
     * One single due on one day. Others of the same series may stand beside it.
     *
     * @param  array{series?: string, notes?: ?string}  $more
     *
     * @throws DuesException amount
     */
    public static function once(Business $business, string $type, Party|Asset $who, int $amount, string $day, string $title, ?string $userId = null, array $more = []): Schedule
    {
        $amount > 0 || throw new DuesException('amount', [], 'amount');

        return DB::transaction(function () use ($business, $type, $who, $amount, $day, $title, $userId, $more) {
            self::lock($business, $who, $type);

            return self::make((string) $business->getKey(), $type, (string) $who->getKey(), $amount, 'monthly', $day, $userId, ['series' => (string) ($more['series'] ?? 'main'), 'once' => true], $title, $more['notes'] ?? null, $day);
        });
    }

    /** Written by mistake: it never was. The caller looks first that no money was meant for it. */
    public static function cancel(Schedule $plan): Schedule
    {
        return DB::transaction(function () use ($plan) {
            $plan = self::fresh($plan);
            $plan->forceFill(['status' => Schedule::CANCELLED])->save();

            return $plan;
        });
    }

    /** A single due, not a regular one. */
    public static function isOnce(Schedule $plan): bool
    {
        return (bool) (self::more($plan)['once'] ?? false);
    }

    /**
     * Another amount (or rhythm) from the first due day on or after $from. The
     * days before it keep the old amount. Returns the agreement that counts then.
     *
     * @throws DuesException amount, freq, ended
     */
    public static function change(Schedule $plan, int $amount, string $from, ?string $userId = null, ?string $freq = null): Schedule
    {
        $amount > 0 || throw new DuesException('amount', [], 'amount');
        $freq ??= self::freq($plan);
        in_array($freq, self::FREQS, true) || throw new DuesException('freq', [], 'freq');

        return DB::transaction(function () use ($plan, $amount, $from, $userId, $freq) {
            $plan = self::fresh($plan);

            if ($plan->ends_on !== null && $plan->ends_on->toDateString() < $from) {
                throw new DuesException('ended', [], 'from');
            }

            $first = $freq === self::freq($plan) ? (self::next($plan, $from) ?? throw new DuesException('ended', [], 'from')) : max($from, $plan->starts_on->toDateString());
            $more = self::more($plan);

            // From its very first day: the agreement itself is put right, with what was owed before.
            if ($first <= $plan->starts_on->toDateString()) {
                $plan->forceFill(['amount_paisa' => $amount, 'rule' => self::rule($freq, $plan->starts_on->toDateString())])->save();

                return $plan;
            }

            $ends = $plan->ends_on?->toDateString();
            $later = array_filter((array) ($more['let_off'] ?? []), fn (string $day) => $day >= $first, ARRAY_FILTER_USE_KEY);
            $before = array_diff_key((array) ($more['let_off'] ?? []), $later);
            self::put($plan, ['let_off' => $before ?: null], ['ends_on' => CarbonImmutable::parse($first)->subDay()->toDateString(), 'status' => Schedule::COMPLETED]);

            // The day of the month stays that of the old one, also when this month is shorter (31 → 28).
            return self::make((string) $plan->business_id, $plan->schedule_type, self::whose($plan), $amount, $freq, $first, $userId,
                array_filter(['series' => $more['series'] ?? 'main', 'day' => $freq === self::freq($plan) ? self::day($plan) : null, 'let_off' => $later ?: null], fn ($v) => $v !== null), $plan->title, $plan->notes, $ends);
        });
    }

    /** No more after this day. What was owed until then stays. @throws DuesException ended */
    public static function stop(Schedule $plan, string $lastDay): Schedule
    {
        return DB::transaction(function () use ($plan, $lastDay) {
            $plan = self::fresh($plan);

            if ($plan->ends_on !== null && $plan->ends_on->toDateString() <= $lastDay) {
                throw new DuesException('ended', [], 'last_day');
            }

            // Ended before it began: it never counted, but for what was owed from before.
            $plan->forceFill(['ends_on' => max($lastDay, $plan->starts_on->subDay()->toDateString()), 'status' => Schedule::COMPLETED])->save();

            return $plan;
        });
    }

    /** What was owed from before HisabDali was written wrong: the first agreement holds it. */
    public static function opening(Schedule $plan, int $paisa): Schedule
    {
        return DB::transaction(fn () => self::put(self::fresh($plan), ['opening_paisa' => max(0, $paisa) ?: null]));
    }

    /** One due day need not be paid; null takes that back. @throws DuesException day */
    public static function letOff(Schedule $plan, string $day, ?string $why): Schedule
    {
        return DB::transaction(function () use ($plan, $day, $why) {
            $plan = self::fresh($plan);
            in_array($day, self::daysOf($plan, $day), true) || throw new DuesException('day', [], 'day');
            $off = (array) (self::more($plan)['let_off'] ?? []);

            if ($why === null) {
                unset($off[$day]);
            } else {
                $off[$day] = mb_substr($why, 0, 200);
            }

            ksort($off);

            return self::put($plan, ['let_off' => $off ?: null]);
        });
    }

    /**
     * Every due day up to $until, oldest first, and what was owed from before
     * HisabDali on the day the first agreement began.
     *
     * @param  Collection<int, Schedule>  $plans  of one party (or flat), oldest first; single dues may stand between
     * @return list<array{day: string, amount: int, plan: string, off: ?string, opening: bool, title: ?string}> title of a single due, else null
     */
    public static function days(Collection $plans, string $until): array
    {
        $out = [];

        foreach ($plans as $plan) {
            $more = self::more($plan);
            $title = ($more['once'] ?? false) ? (string) $plan->title : null;
            $off = (array) ($more['let_off'] ?? []);
            $start = $plan->starts_on->toDateString();

            if (($more['opening_paisa'] ?? 0) > 0 && $start <= $until) {
                $out[] = ['day' => $start, 'amount' => (int) $more['opening_paisa'], 'plan' => (string) $plan->getKey(), 'off' => null, 'opening' => true, 'title' => $title];
            }

            foreach (self::daysOf($plan, $until) as $day) {
                $out[] = ['day' => $day, 'amount' => (int) $plan->amount_paisa, 'plan' => (string) $plan->getKey(), 'off' => $off[$day] ?? null, 'opening' => false, 'title' => $title];
            }
        }

        // Agreements of one series follow each other; single dues lie between them. The sort keeps the order of one day.
        usort($out, fn (array $a, array $b) => $a['day'] <=> $b['day']);

        return $out;
    }

    /**
     * The money laid over the days, the oldest first.
     *
     * due: asked for up to $today; owed: of that not paid; ahead: paid more
     * than was asked for; unpaid: the days that are open, with what is left;
     * paid_until: the last day that is paid in full with every one before it
     * (into the days to come when somebody paid ahead); next: the next day
     * with something to pay.
     *
     * @param  Collection<int, Schedule>  $plans  of one party, type and series, oldest first
     * @return array{due: int, paid: int, owed: int, ahead: int, unpaid: list<array{day: string, amount: int, left: int, opening: bool, title: ?string, plan: string}>, paid_until: ?string, next: ?array{day: string, left: int}}
     */
    public static function state(Collection $plans, int $paid, string $today): array
    {
        $left = $paid;
        $due = 0;
        $unpaid = [];
        $until = $next = null;

        foreach (self::days($plans, $today) as $row) {
            if ($row['off'] !== null) {
                continue;
            }

            $due += $row['amount'];
            $take = max(0, min($left, $row['amount']));
            $left -= $take;

            if ($take < $row['amount']) {
                $unpaid[] = ['day' => $row['day'], 'amount' => $row['amount'], 'left' => $row['amount'] - $take, 'opening' => $row['opening'], 'title' => $row['title'], 'plan' => $row['plan']];
            } elseif ($unpaid === []) {
                $until = $row['day'];
            }
        }

        $ahead = max(0, $left);

        // The days to come: how far the money that is left reaches.
        foreach (self::coming($plans, $today) as [$day, $amount]) {
            if ($left >= $amount) {
                $left -= $amount;
                $until = $day;

                continue;
            }

            $next = ['day' => $day, 'left' => $amount - max(0, $left)];
            break;
        }

        return ['due' => $due, 'paid' => $paid, 'owed' => array_sum(array_column($unpaid, 'left')), 'ahead' => $ahead, 'unpaid' => $unpaid, 'paid_until' => $until, 'next' => $next];
    }

    /** weekly, monthly or yearly. */
    public static function freq(Schedule $plan): string
    {
        return (string) $plan->ruleValue('freq', 'monthly');
    }

    /** Due days of one agreement from its first one to $until; the same days as ScheduleRules, but quick for many people. @return list<string> */
    public static function daysOf(Schedule $plan, string $until): array
    {
        $end = $plan->ends_on === null ? $until : min($until, $plan->ends_on->toDateString());
        $out = [];

        for ($i = 0; $i < self::MAX_DAYS; $i++) {
            $day = self::nth($plan, $i);

            if ($day > $end) {
                break;
            }

            $out[] = $day;
        }

        return $out;
    }

    /** Two forms at once for one person or flat wait for each other; inside the caller's transaction. */
    public static function lock(Business|string $business, Party|Asset|string $who, string $type): void
    {
        $id = is_string($who) ? $who : $who->getKey();
        DB::select('select pg_advisory_xact_lock(hashtext(?))', ['regular.dues:'.$type.':'.$id]);
    }

    // ------------------------------------------------------------------ steps

    /** The n-th due day (0 is the first). */
    private static function nth(Schedule $plan, int $n): string
    {
        static $starts = [];
        $start = $plan->starts_on->format('Y-m-d');
        [$y, $m, $d] = $starts[$start] ??= array_map(intval(...), explode('-', $start));
        $freq = self::freq($plan);

        if ($freq === 'weekly') {
            return gmdate('Y-m-d', gmmktime(0, 0, 0, $m, $d + 7 * $n, $y));
        }

        $months = $m - 1 + ($freq === 'yearly' ? 12 : 1) * $n;
        $year = $y + intdiv($months, 12);
        $month = $months % 12 + 1;

        // The first day is what it is; later ones go back to the day of the month that was agreed.
        return sprintf('%04d-%02d-%02d', $year, $month, min($n === 0 ? $d : self::day($plan), (int) gmdate('t', gmmktime(0, 0, 0, $month, 1, $year))));
    }

    /** The day of the month that was agreed. */
    private static function day(Schedule $plan): int
    {
        return (int) (self::more($plan)['day'] ?? $plan->starts_on->format('j'));
    }

    /** The first due day on or after a day; null when the agreement ends before. */
    private static function next(Schedule $plan, string $from): ?string
    {
        for ($i = 0; $i < self::MAX_DAYS; $i++) {
            $day = self::nth($plan, $i);

            if ($plan->ends_on !== null && $day > $plan->ends_on->toDateString()) {
                return null;
            }

            if ($day >= $from) {
                return $day;
            }
        }

        return null;
    }

    /** Due days after today, one by one, over all agreements, the earliest first. @return \Generator<int, array{0: string, 1: int}> */
    private static function coming(Collection $plans, string $today): \Generator
    {
        $rows = $plans->map(fn (Schedule $plan) => self::later($plan, $today))->filter(fn (\Generator $g) => $g->valid())->all();

        while ($rows !== []) {
            $first = array_reduce(array_keys($rows), fn ($best, $k) => $best === null || $rows[$k]->current()[0] < $rows[$best]->current()[0] ? $k : $best);
            yield $rows[$first]->current();
            $rows[$first]->next();

            if (! $rows[$first]->valid()) {
                unset($rows[$first]);
            }
        }
    }

    /** Due days of one agreement after today. @return \Generator<int, array{0: string, 1: int}> */
    private static function later(Schedule $plan, string $today): \Generator
    {
        $off = (array) (self::more($plan)['let_off'] ?? []);

        if ($plan->ends_on !== null && $plan->ends_on->toDateString() <= $today) {
            return;
        }

        for ($i = 0; $i < self::MAX_DAYS; $i++) {
            $day = self::nth($plan, $i);

            if ($plan->ends_on !== null && $day > $plan->ends_on->toDateString()) {
                break;
            }

            if ($day > $today && ! isset($off[$day])) {
                yield [$day, (int) $plan->amount_paisa];
            }
        }
    }

    private static function column(string $type): string
    {
        return in_array($type, self::BY_ASSET, true) ? 'asset_id' : 'party_id';
    }

    /** The party or the asset of an agreement. */
    private static function whose(Schedule $plan): string
    {
        return (string) $plan->getAttribute(self::column((string) $plan->schedule_type));
    }

    /** @param array<string, mixed> $more */
    private static function make(string $businessId, string $type, string $whoId, int $amount, string $freq, string $from, ?string $userId, array $more, ?string $title, ?string $notes, ?string $ends = null): Schedule
    {
        $plan = new Schedule;
        $plan->forceFill([
            'business_id' => $businessId, 'schedule_type' => $type, self::column($type) => $whoId, 'title' => mb_substr($title ?: (string) __('regular_dues.titles.'.$type, [], 'bn'), 0, 120),
            'amount_paisa' => $amount, 'rule' => self::rule($freq, $from), 'starts_on' => $from, 'ends_on' => $ends, 'status' => Schedule::ACTIVE,
            'attributes' => $more === [] ? new \stdClass : $more, 'notes' => $notes, 'created_by' => $userId,
        ])->save();

        return $plan;
    }

    /** @return array<string, mixed> */
    private static function rule(string $freq, string $from): array
    {
        return ['freq' => $freq, 'interval' => 1] + ($freq === 'weekly' ? ['by_weekday' => [strtolower(CarbonImmutable::parse($from)->format('D'))]] : []);
    }

    /** @return array<string, mixed> */
    private static function more(Schedule $plan): array
    {
        return (array) $plan->getAttribute('attributes');
    }

    /** @param array<string, mixed> $more @param array<string, mixed> $columns */
    private static function put(Schedule $plan, array $more, array $columns = []): Schedule
    {
        $all = array_filter(array_replace(self::more($plan), $more), fn ($v) => $v !== null);
        $plan->forceFill($columns + ['attributes' => $all === [] ? new \stdClass : $all])->save();

        return $plan;
    }

    private static function fresh(Schedule $plan): Schedule
    {
        self::lock((string) $plan->business_id, self::whose($plan), (string) $plan->schedule_type);

        return Schedule::query()->withoutGlobalScope('business')->whereKey($plan->getKey())->lockForUpdate()->firstOrFail();
    }
}
