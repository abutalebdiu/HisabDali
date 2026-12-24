<?php

namespace App\Modules\CoopSavings\Support;

use App\Models\Business;
use App\Models\Schedule;
use App\Modules\CoopMembers\Support\CoopException;
use App\Modules\CoopMembers\Support\Members;
use App\Modules\Parties\Models\Party;
use App\Modules\RegularDues\Support\DuePlans;
use App\Modules\RegularDues\Support\DuesException;
use App\Support\Audit\Audit;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * M49.02 How much each member saves, how often and from when: for one, or
 * the same for many in one press; the end of it; a week or month that need
 * not be paid, for one or for all. Written through RegularDues\Support\
 * DuePlans. Sums stay out of the change log. Added by hand (batch 30).
 */
final class Rates
{
    /**
     * The same main saving for many: who has none begins, who has another
     * sum or rhythm gets this one from that day on.
     *
     * @param  list<string>  $partyIds
     * @return int how many begin or change
     *
     * @throws CoopException|DuesException nobody
     */
    public static function many(Business $business, array $partyIds, int $sum, string $freq, string $from, string $userId): int
    {
        self::rhythm($freq);

        return DB::transaction(function () use ($business, $partyIds, $sum, $freq, $from, $userId) {
            Members::lock($business);
            $people = Members::active($business)->filter(fn (Party $p) => in_array((string) $p->getKey(), $partyIds, true))->sortBy(fn (Party $p) => (string) $p->getKey());
            $people->isEmpty() && throw Savings::no('nobody', [], 'pick');
            $plans = DuePlans::of($business, DuePlans::SAVING, $people->map(fn (Party $p) => (string) $p->getKey())->values()->all(), Savings::MAIN)->groupBy(fn (Schedule $s) => (string) $s->party_id);
            $n = 0;

            foreach ($people as $party) {
                $now = DuePlans::now($plans->get((string) $party->getKey(), collect())->values(), $from);

                if ($now === null) {
                    DuePlans::start($business, DuePlans::SAVING, $party, $sum, $freq, $from, $userId);
                } elseif ((int) $now->amount_paisa !== $sum || DuePlans::freq($now) !== $freq) {
                    DuePlans::change($now, $sum, $from, $userId, $freq);
                } else {
                    continue;
                }

                $n++;
            }

            $n > 0 && Audit::record('community.association.saving.rates', $business, summary: __('coop_savings.audit.rates', ['n' => Display::number($n), 'date' => Display::date(CarbonImmutable::parse($from))], 'bn'), meta: ['members' => $n, 'from' => $from], business: $business);

            return $n;
        });
    }

    /**
     * One member: begin, or another sum or rhythm from a day on.
     *
     * @param  array{sum: int, freq: string, from: string, opening?: ?int, name?: ?string}  $data  opening: what had not come before HisabDali, null = as it is; name: of the second kind
     *
     * @throws CoopException|DuesException not_member, series_name
     */
    public static function one(Business $business, Party $party, string $series, array $data, string $userId): Schedule
    {
        self::rhythm($data['freq']);

        return DB::transaction(function () use ($business, $party, $series, $data, $userId) {
            Members::lock($business);
            Members::isActive($party) || throw Savings::no('not_member', ['name' => (string) $party->name]);
            $all = DuePlans::of($business, DuePlans::SAVING, [(string) $party->getKey()], $series);
            $now = DuePlans::now($all, $data['from']);

            if ($now !== null) {
                ($data['opening'] ?? null) !== null && DuePlans::opening($all->first(), (int) $data['opening']);
                $plan = DuePlans::change($now, $data['sum'], $data['from'], $userId, $data['freq']);
            } else {
                $name = $series === Savings::MAIN ? null : (trim((string) ($data['name'] ?? '')) ?: (string) $all->last()?->title);
                $name === '' && throw Savings::no('series_name', [], 'name');
                $plan = DuePlans::start($business, DuePlans::SAVING, $party, $data['sum'], $data['freq'], $data['from'], $userId, ['series' => $series, 'opening_paisa' => (int) ($data['opening'] ?? 0), 'title' => $name]);
            }

            self::log('rate', $business, $party, ['series' => $series, 'from' => $data['from']]);

            return $plan;
        });
    }

    /** No more after a day. What had not come until then stays asked for. @throws CoopException no_plan */
    public static function stop(Business $business, Party $party, string $series, string $lastDay): void
    {
        DB::transaction(function () use ($business, $party, $series, $lastDay) {
            Members::lock($business);
            $plan = DuePlans::of($business, DuePlans::SAVING, [(string) $party->getKey()], $series)->last();
            $plan === null && throw Savings::no('no_plan', [], 'last_day');
            DuePlans::stop($plan, $lastDay);
            self::log('stopped', $business, $party, ['series' => $series, 'last_day' => $lastDay]);
        });
    }

    /** One due day of one member need not be paid; $why null takes that back. @throws CoopException no_plan */
    public static function letOff(Business $business, Party $party, string $series, string $day, ?string $why): void
    {
        DB::transaction(function () use ($business, $party, $series, $day, $why) {
            Members::lock($business);
            $plan = DuePlans::of($business, DuePlans::SAVING, [(string) $party->getKey()], $series)->first(fn (Schedule $s) => in_array($day, DuePlans::daysOf($s, $day), true));
            $plan === null && throw Savings::no('no_day', [], 'day');
            DuePlans::letOff($plan, $day, $why);
            self::log($why === null ? 'let_off_back' : 'let_off', $business, $party, ['day' => $day]);
        });
    }

    /**
     * Holidays: every due day of these days need not be paid, for everybody
     * or for a group. $why null takes it back, of any reason.
     *
     * @return int how many due days it was
     *
     * @throws CoopException no_days
     */
    public static function letOffAll(Business $business, string $from, string $until, ?string $why, ?string $groupId = null): int
    {
        return DB::transaction(function () use ($business, $from, $until, $why, $groupId) {
            Members::lock($business);
            $ids = $groupId === null ? null : Members::active($business)->filter(fn (Party $p) => (string) $p->member_group_id === $groupId)->map(fn (Party $p) => (string) $p->getKey())->values()->all();
            $n = 0;

            foreach (DuePlans::of($business, DuePlans::SAVING, $ids)->sortBy(fn (Schedule $s) => (string) $s->party_id) as $plan) {
                $off = (array) (((array) $plan->getAttribute('attributes'))['let_off'] ?? []);

                foreach (DuePlans::daysOf($plan, $until) as $day) {
                    if ($day >= $from && isset($off[$day]) === ($why === null)) {
                        DuePlans::letOff($plan, $day, $why);
                        $n++;
                    }
                }
            }

            $n === 0 && throw Savings::no($why === null ? 'no_days_back' : 'no_days', [], 'from');
            Audit::record('community.association.saving.'.($why === null ? 'holiday_back' : 'holiday'), $business, summary: __('coop_savings.audit.'.($why === null ? 'holiday_back' : 'holiday'), ['from' => Display::date(CarbonImmutable::parse($from)), 'until' => Display::date(CarbonImmutable::parse($until))], 'bn'), meta: ['from' => $from, 'until' => $until, 'days' => $n], business: $business);

            return $n;
        });
    }

    /** Members of now without an agreement, by number. @return Collection<int, Party> */
    public static function without(Business $business, string $day): Collection
    {
        $have = DuePlans::of($business, DuePlans::SAVING, null, Savings::MAIN)->filter(fn (Schedule $s) => $s->ends_on === null || $s->ends_on->toDateString() >= $day)->pluck('party_id')->map(strval(...))->flip();

        return Members::active($business)->reject(fn (Party $p) => $have->has((string) $p->getKey()))->values();
    }

    private static function rhythm(string $freq): void
    {
        in_array($freq, Savings::FREQS, true) || throw Savings::no('freq', [], 'freq');
    }

    /** @param array<string, mixed> $meta */
    private static function log(string $what, Business $business, Party $party, array $meta): void
    {
        Audit::record('community.association.saving.'.$what, $party, summary: __('coop_savings.audit.'.$what, ['name' => $party->name], 'bn'), meta: $meta, business: $business);
    }
}
