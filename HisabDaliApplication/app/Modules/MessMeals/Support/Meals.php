<?php

namespace App\Modules\MessMeals\Support;

use App\Models\Business;
use App\Modules\Mess\Models\MessMember;
use App\Modules\Mess\Support\Mess;
use App\Modules\Mess\Support\MessException;
use App\Modules\Mess\Support\MessSettings;
use App\Modules\MessMeals\Models\MessDay;
use App\Modules\MessMeals\Models\MessMeal;
use App\Support\Audit\Audit;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M54.02 The meals of a mess: the only writer of mess_days and mess_meals.
 * A row on a day nobody has checked is what somebody wants to eat; it counts
 * (totals, rate, accounts) once the day is checked. Meals are hundredths:
 * 1 meal = 100, half a meal = 50.
 *
 * Added by hand (batch 33).
 */
final class Meals
{
    public const STEP = 50;

    /**
     * Meals of a month by the count of each kind, from the checked days only.
     *
     * @return array{members: array<string, array{own: int, guest: int, units: int}>, units: int, open_days: list<string>}
     */
    public static function totals(Business $business, string $month): array
    {
        [$from, $until] = Mess::days($month);
        $counts = Counts::of($business, $month);
        $members = [];
        $all = 0;

        foreach (self::checkedRows($business, $from, $until)->selectRaw('mess_meals.member_id, '.collect(Mess::MEALS)->map(fn (string $k) => "SUM(mess_meals.{$k}) as {$k}, SUM(mess_meals.guest_{$k}) as guest_{$k}")->implode(', '))->groupBy('mess_meals.member_id')->toBase()->get() as $row) {
            $own = $guest = 0;

            foreach ($counts as $kind => $count) {
                $own += intdiv((int) $row->{$kind} * $count, 100);
                $guest += intdiv((int) $row->{'guest_'.$kind} * $count, 100);
            }

            if ($own + $guest > 0) {
                $members[(string) $row->member_id] = ['own' => $own, 'guest' => $guest, 'units' => $own + $guest];
                $all += $own + $guest;
            }
        }

        return ['members' => $members, 'units' => $all, 'open_days' => self::openDays($business, $from, $until)];
    }

    /**
     * Days up to today that nobody has checked although somebody who eats was here.
     *
     * @return list<string>
     */
    public static function openDays(Business $business, string $from, string $until): array
    {
        $until = min($until, Mess::today());

        if ($from > $until) {
            return [];
        }

        $eaters = MessMember::query()->withoutGlobalScope('business')->where('mess_members.business_id', $business->getKey())->where('eats', true)->between($from, $until)->get(['id', 'joined_on', 'left_on']);
        $checked = array_flip(self::checkedDays($business, $from, $until));
        $out = [];

        for ($day = CarbonImmutable::parse($from); ($d = $day->toDateString()) <= $until; $day = $day->addDay()) {
            if (! isset($checked[$d]) && $eaters->contains(fn (MessMember $m) => $m->isHere($d))) {
                $out[] = $d;
            }
        }

        return $out;
    }

    /** @return list<string> */
    public static function checkedDays(Business $business, string $from, string $until): array
    {
        return MessDay::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->whereBetween('day', [$from, $until])->orderBy('day')->pluck('day')->map(fn ($d) => $d->toDateString())->all();
    }

    /** Is the month closed (MessMoney)? */
    public static function closed(Business $business, string $month): bool
    {
        return class_exists(\App\Modules\MessMoney\Support\Months::class) && \App\Modules\MessMoney\Support\Months::isClosed($business, $month);
    }

    // ------------------------------------------------------------- reading

    /**
     * Everybody and every written meal of a time, read once for a sheet, a grid or a paper.
     *
     * @return array{members: Collection<int, MessMember>, rows: array<string, array<string, MessMeal>>, checked: array<string, MessDay>} rows: day => member id => row
     */
    public static function range(Business $business, string $from, string $until): array
    {
        $rows = [];

        foreach (MessMeal::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->whereBetween('day', [$from, $until])->get() as $row) {
            $rows[$row->day->toDateString()][(string) $row->member_id] = $row;
        }

        return ['members' => Mess::here($business, $from, $until), 'rows' => $rows,
            'checked' => MessDay::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->whereBetween('day', [$from, $until])->get()->keyBy(fn (MessDay $d) => $d->day->toDateString())->all()];
    }

    /**
     * What stands or is proposed for one member on one day: what is written, else his ordinary meals.
     *
     * @param  list<string>  $kinds  the kinds this mess has
     * @return array{own: array<string, int>, guest: array<string, int>, from: string} from: self, sheet, usual, none (does not eat here)
     */
    public static function proposal(MessMember $member, ?MessMeal $row, array $kinds, bool $checked = false): array
    {
        if ($row !== null) {
            return $row->kinds() + ['from' => $row->by_self ? 'self' : 'sheet'];
        }

        $own = $guest = array_fill_keys(Mess::MEALS, 0);

        // A checked day without a row: he had nothing.
        if ($checked || ! $member->eats) {
            return ['own' => $own, 'guest' => $guest, 'from' => $member->eats ? 'sheet' : 'none'];
        }

        foreach ($kinds as $kind) {
            $own[$kind] = self::halves((int) ($member->usual[$kind] ?? 0));
        }

        return ['own' => $own, 'guest' => $guest, 'from' => 'usual'];
    }

    /** What meals count together, in hundredths. @param array{own: array<string, int>, guest: array<string, int>} $meal @param array<string, int> $counts @return array{own: int, guest: int, units: int} */
    public static function units(array $meal, array $counts): array
    {
        $own = $guest = 0;

        foreach ($counts as $kind => $count) {
            $own += intdiv(($meal['own'][$kind] ?? 0) * $count, 100);
            $guest += intdiv(($meal['guest'][$kind] ?? 0) * $count, 100);
        }

        return ['own' => $own, 'guest' => $guest, 'units' => $own + $guest];
    }

    /** Written meals of one member in a time, by day. @return Collection<string, MessMeal> */
    public static function of(MessMember $member, string $from, string $until): Collection
    {
        return MessMeal::query()->withoutGlobalScope('business')->where('member_id', $member->getKey())->whereBetween('day', [$from, $until])->orderBy('day')->get()->keyBy(fn (MessMeal $m) => $m->day->toDateString())->toBase();
    }

    /** The last checked day on which a member had a meal, or null (nobody leaves before it). */
    public static function lastDay(MessMember $member): ?string
    {
        $day = self::checkedRows($member->business_id, '1900-01-01', '2999-12-31')->where('mess_meals.member_id', $member->getKey())->whereRaw('(breakfast + lunch + dinner + guest_breakfast + guest_lunch + guest_dinner) > 0')->max('mess_meals.day');

        return $day === null ? null : substr((string) $day, 0, 10);
    }

    /** The earliest day whose meals may still be written. */
    public static function firstDay(): string
    {
        return CarbonImmutable::parse(Mess::today())->subDays((int) MessSettings::get('back_days'))->toDateString();
    }

    // ------------------------------------------------------------- the manager

    /**
     * The meals of a day as the sheet says, and the day is checked.
     *
     * @param  array<string, array{own?: array<string, int>, guest?: array<string, int>}>  $said  member id => meals; a kind that is not there stays as it stands
     * @param  array<string, array{own?: array<string, int>, guest?: array<string, int>}>  $was  what the sheet showed: where nothing was touched, what the member has written meanwhile holds
     */
    public static function check(Business $business, string $day, array $said, array $was, ?string $userId): MessDay
    {
        return self::checkMany($business, [$day => $said], [$day => $was], $userId)[$day];
    }

    /**
     * Several days in one go, all or none. A day with [] takes what is written, else the ordinary meals of everybody.
     *
     * @param  array<string, array<string, array{own?: array<string, int>, guest?: array<string, int>}>>  $days
     * @param  array<string, array<string, array{own?: array<string, int>, guest?: array<string, int>}>>  $was
     * @return array<string, MessDay>
     */
    public static function checkMany(Business $business, array $days, array $was, ?string $userId): array
    {
        ksort($days);

        return DB::transaction(function () use ($business, $days, $was, $userId) {
            Mess::lock($business);
            array_map(fn (string $day) => self::mayCheck($business, $day), array_keys($days));

            if ($days === []) {
                return [];
            }

            $have = self::range($business, array_key_first($days), array_key_last($days));
            $out = [];

            foreach ($days as $day => $said) {
                $out[$day] = self::checkOne($business, $day, $said, $was[$day] ?? [], $have, $userId);
            }

            return $out;
        });
    }

    /** @param array<string, mixed> $said @param array<string, mixed> $was @param array<string, mixed> $have */
    private static function checkOne(Business $business, string $day, array $said, array $was, array $have, ?string $userId): MessDay
    {
        $kinds = Counts::kinds($business, substr($day, 0, 7));
        $checked = $have['checked'][$day] ?? null;
        $write = [];
        $changed = 0;
        $here = $have['members']->filter(fn (MessMember $m) => $m->isHere($day))->keyBy(fn (MessMember $m) => (string) $m->getKey());

        if (array_diff_key($said, $here->all()) !== []) {
            throw new MessException('unknown_member');
        }

        foreach ($here as $id => $member) {
            $row = $have['rows'][$day][$id] ?? null;
            $now = self::proposal($member, $row, $kinds, $checked !== null);
            $new = ['own' => $now['own'], 'guest' => $now['guest']];

            foreach (['own', 'guest'] as $part) {
                foreach ($kinds as $kind) {
                    $units = $said[$id][$part][$kind] ?? null;

                    // Not on the sheet, or left as it was shown: what stands now holds.
                    if ($units !== null && $units !== ($was[$id][$part][$kind] ?? null)) {
                        $new[$part][$kind] = self::sound($units, $member);
                    }
                }
            }

            $same = $new['own'] === $now['own'] && $new['guest'] === $now['guest'];

            if ($row === null && array_sum($new['own']) + array_sum($new['guest']) === 0 && ! $member->eats) {
                continue;
            }

            if ($row !== null && $same) {
                continue;
            }

            $same && $row === null || $changed++;
            $write[] = self::line($business, $id, $day, $new, $userId, false, $row);
        }

        self::put($write);

        // Somebody whose days in the mess were put right meanwhile leaves no meal behind on a day he was not here.
        if (($stray = array_diff_key($have['rows'][$day] ?? [], $here->all())) !== []) {
            MessMeal::query()->withoutGlobalScope('business')->whereKey(array_map(fn (MessMeal $m) => $m->getKey(), array_values($stray)))->delete();
        }

        $again = $checked !== null;
        $checked ??= new MessDay;

        if (! $again || $changed > 0) {
            $checked->forceFill(['business_id' => $business->getKey(), 'day' => $day, 'checked_at' => now(), 'checked_by' => $userId])->save();
            Audit::record($again ? 'home.mess.meal.changed' : 'home.mess.meal.checked', $checked, summary: __('mess_meals.audit.'.($again ? 'changed' : 'checked'), ['day' => $day, 'n' => $again ? $changed : $here->count()], 'bn'), meta: ['day' => $day, 'rows' => $again ? $changed : $here->count()], business: $business);
        }

        return $checked;
    }

    private static function mayCheck(Business $business, string $day): void
    {
        match (true) {
            $day > Mess::today() => throw new MessException('mess_meals.errors.day_later', 'day'),
            $day < self::firstDay() => throw new MessException('mess_meals.errors.day_old', 'day', ['days' => \App\Support\Display::number(MessSettings::get('back_days'))]),
            self::closed($business, substr($day, 0, 7)) => throw new MessException('mess_meals.errors.closed', 'day'),
            default => null,
        };
    }

    // ------------------------------------------------------------- the member himself

    /** May a member write his own meals of a day now? null = yes, else the key of the reason. */
    public static function whyNot(Business $business, MessMember $member, string $day): ?string
    {
        $set = MessSettings::of($business);
        $today = Mess::today();

        return match (true) {
            ! $set['own_meals'] => 'own_off',
            ! $member->isHere($day) => 'not_here',
            $day < $today => 'own_past',
            $day > CarbonImmutable::parse($today)->addDays((int) MessSettings::get('back_days'))->toDateString() => 'own_far',
            self::closed($business, substr($day, 0, 7)) => 'closed',
            MessDay::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('day', $day)->exists() => 'own_checked',
            $set['own_until'] !== null && now()->greaterThanOrEqualTo(self::ownUntil($day, (int) $set['own_until'])) => 'own_late',
            default => null,
        };
    }

    /** The moment until which a member may write a day himself: an hour of the day before. */
    public static function ownUntil(string $day, int $hour): CarbonImmutable
    {
        return CarbonImmutable::parse($day, 'Asia/Dhaka')->subDay()->setTime($hour, 0);
    }

    /** @param array<string, int> $own @param array<string, int> $guest */
    public static function own(Business $business, MessMember $member, string $day, array $own, array $guest, ?string $userId): void
    {
        DB::transaction(function () use ($business, $member, $day, $own, $guest, $userId) {
            Mess::lock($business);
            self::ownMay($business, $member, $day);
            $row = self::row($member, $day);
            $now = self::proposal($member, $row, $kinds = Counts::kinds($business, substr($day, 0, 7)));

            foreach ($kinds as $kind) {
                $now['own'][$kind] = self::sound($own[$kind] ?? $now['own'][$kind], $member);
                $now['guest'][$kind] = self::sound($guest[$kind] ?? $now['guest'][$kind], $member);
            }

            self::put([self::line($business, (string) $member->getKey(), $day, $now, $userId, true, $row)]);
        });
    }

    /** No meals from a day until a day. Days that may not be written any more are passed over. @return int days */
    public static function off(Business $business, MessMember $member, string $from, string $until, ?string $userId): int
    {
        if ($until < $from) {
            throw new MessException('mess_meals.errors.until_before', 'until');
        }

        return DB::transaction(function () use ($business, $member, $from, $until, $userId) {
            Mess::lock($business);
            $last = CarbonImmutable::parse(Mess::today())->addDays((int) MessSettings::get('back_days'))->toDateString();

            if ($until > $last) {
                throw new MessException('mess_meals.errors.own_far', 'until', ['days' => \App\Support\Display::number(MessSettings::get('back_days'))]);
            }

            $rows = self::of($member, $from, $until);
            $write = [];
            $why = null;

            for ($day = CarbonImmutable::parse(max($from, Mess::today())); ($d = $day->toDateString()) <= $until; $day = $day->addDay()) {
                if (($not = self::whyNot($business, $member, $d)) !== null) {
                    $why ??= $not;

                    continue;
                }

                $none = array_fill_keys(Mess::MEALS, 0);
                $write[] = self::line($business, (string) $member->getKey(), $d, ['own' => $none, 'guest' => $none], $userId, true, $rows[$d] ?? null);
            }

            if ($write === []) {
                self::refuse($why ?? 'own_past', $member, 'from');
            }

            self::put($write);

            return count($write);
        });
    }

    /** Back to the ordinary meals: what he wrote himself for these days goes, as far as he may still write them. @return int days */
    public static function usualAgain(Business $business, MessMember $member, string $from, string $until): int
    {
        return DB::transaction(function () use ($business, $member, $from, $until) {
            Mess::lock($business);
            $ids = self::of($member, max($from, Mess::today()), $until)->filter(fn (MessMeal $m, string $day) => $m->by_self && self::whyNot($business, $member, $day) === null)->map(fn (MessMeal $m) => $m->getKey())->values()->all();

            return $ids === [] ? 0 : MessMeal::query()->withoutGlobalScope('business')->whereKey($ids)->delete();
        });
    }

    /** The member sets his own ordinary meals: they hold from the next day he may still write; days gone by that nobody has checked keep the old ones. @param array<string, int> $usual */
    public static function ownUsual(Business $business, MessMember $member, array $usual, ?string $userId): void
    {
        DB::transaction(function () use ($business, $member, $usual, $userId) {
            Mess::lock($business);
            $today = Mess::today();

            if (! MessSettings::of($business)['own_meals'] || ! $member->isHere($today)) {
                self::refuse(! MessSettings::of($business)['own_meals'] ? 'own_off' : 'not_here', $member);
            }

            self::pinUsual($business, $member, $userId);
            $row = MessMember::query()->withoutGlobalScope('business')->whereKey($member->getKey())->lockForUpdate()->firstOrFail();
            $row->forceFill(['usual' => array_replace((array) $row->usual, array_map(fn (int $u) => self::sound($u, $member), array_intersect_key($usual, array_flip(Counts::kinds($business, Mess::thisMonth())))))])->save();
            $member->setAttribute('usual', $row->usual);
        });
    }

    /** Called by MessPeople before it saves "eats" or the ordinary meals of a member: when they change, days gone by keep what held then. @param array<string, mixed> $data */
    public static function beforeChange(Business $business, MessMember $member, array $data, ?string $userId): void
    {
        $eats = (bool) ($data['eats'] ?? $member->eats);
        $usual = array_replace((array) $member->usual, array_intersect_key((array) ($data['usual'] ?? []), array_flip(Mess::MEALS)));

        if ($eats !== (bool) $member->eats || ($eats && $usual != (array) $member->usual)) {
            self::pinUsual($business, $member, $userId);
        }
    }

    /** Before the ordinary meals of a member change: days until now that nobody has checked keep the old ones, as written rows. Inside the caller's transaction, after Mess::lock. */
    public static function pinUsual(Business $business, MessMember $member, ?string $userId): void
    {
        $until = min($member->left_on?->toDateString() ?? '2999-12-31', CarbonImmutable::parse(Mess::today())->addDay()->toDateString());
        $from = max(self::firstDay(), $member->joined_on->toDateString());

        if ($from > $until) {
            return;
        }

        $checked = array_flip(self::checkedDays($business, $from, $until));
        $rows = self::of($member, $from, $until);
        $write = [];

        for ($day = CarbonImmutable::parse($from); ($d = $day->toDateString()) <= $until; $day = $day->addDay()) {
            if (! isset($checked[$d]) && ! isset($rows[$d]) && ($d < Mess::today() || self::whyNot($business, $member, $d) !== null)) {
                $kinds = array_flip(Counts::kinds($business, substr($d, 0, 7)));
                $write[] = self::line($business, (string) $member->getKey(), $d, ['own' => $member->eats ? array_intersect_key(array_map(fn ($u) => self::halves((int) $u), (array) $member->usual), $kinds) : [], 'guest' => []], $userId, false, null);
            }
        }

        self::put($write);
    }

    /** Somebody left (or never came): meals he wrote for later days and turns that begin later go. Called by MessPeople after the day is set. */
    public static function left(Business $business, MessMember $member): void
    {
        if ($member->left_on === null) {
            return;
        }

        MessMeal::query()->withoutGlobalScope('business')->where('member_id', $member->getKey())->where('day', '>', $member->left_on->toDateString())->delete();
        \App\Modules\MessMeals\Models\MessTurn::query()->withoutGlobalScope('business')->where('member_id', $member->getKey())->whereNull('done_at')->where('from_on', '>', $member->left_on->toDateString())->delete();
    }

    // ------------------------------------------------------------- inside

    private static function ownMay(Business $business, MessMember $member, string $day): void
    {
        $why = self::whyNot($business, $member, $day);
        $why === null || self::refuse($why, $member);
    }

    private static function refuse(string $why, MessMember $member, string $field = 'form'): never
    {
        throw $why === 'not_here' ? new MessException('not_here', $field, ['name' => $member->name()])
            : new MessException('mess_meals.errors.'.$why, $field, ['days' => \App\Support\Display::number(MessSettings::get('back_days'))]);
    }

    private static function row(MessMember $member, string $day): ?MessMeal
    {
        return MessMeal::query()->withoutGlobalScope('business')->where('member_id', $member->getKey())->where('day', $day)->first();
    }

    /** A typed number of meals: from 0 to the most one may have, by halves. */
    private static function sound(int $units, MessMember $member): int
    {
        if ($units < 0 || $units > (int) MessSettings::get('meals_max') || $units % self::STEP !== 0) {
            throw new MessException('mess_meals.errors.meals', 'form', ['name' => $member->name(), 'max' => \App\Support\Display::number(intdiv((int) MessSettings::get('meals_max'), 100))]);
        }

        return $units;
    }

    private static function halves(int $units): int
    {
        return max(0, min((int) MessSettings::get('meals_max'), intdiv($units, self::STEP) * self::STEP));
    }

    /** @param array{own: array<string, int>, guest: array<string, int>} $meal @return array<string, mixed> */
    private static function line(Business $business, string $memberId, string $day, array $meal, ?string $userId, bool $self, ?MessMeal $row): array
    {
        $line = ['id' => (string) ($row?->getKey() ?? Str::uuid7()), 'business_id' => (string) $business->getKey(), 'member_id' => $memberId, 'day' => $day, 'written_by' => $userId, 'by_self' => $self, 'created_at' => $row?->created_at ?? now(), 'updated_at' => now()];

        foreach (Mess::MEALS as $kind) {
            $line[$kind] = $meal['own'][$kind] ?? 0;
            $line['guest_'.$kind] = $meal['guest'][$kind] ?? 0;
        }

        return $line;
    }

    /** @param list<array<string, mixed>> $lines */
    private static function put(array $lines): void
    {
        foreach (array_chunk($lines, 200) as $some) {
            DB::table('mess_meals')->upsert($some, ['member_id', 'day'], [...Mess::MEALS, ...array_map(fn (string $k) => 'guest_'.$k, Mess::MEALS), 'written_by', 'by_self', 'updated_at']);
        }
    }

    /** Meal rows of checked days in a time. */
    private static function checkedRows(Business|string $business, string $from, string $until): \Illuminate\Database\Eloquent\Builder
    {
        return MessMeal::query()->withoutGlobalScope('business')->where('mess_meals.business_id', $business instanceof Business ? $business->getKey() : $business)->whereBetween('mess_meals.day', [$from, $until])
            ->whereExists(fn ($q) => $q->selectRaw('1')->from('mess_days')->whereColumn('mess_days.business_id', 'mess_meals.business_id')->whereColumn('mess_days.day', 'mess_meals.day'));
    }
}
