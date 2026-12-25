<?php

namespace App\Modules\MessMeals\Support;

use App\Models\Business;
use App\Modules\Mess\Models\MessMember;
use App\Modules\Mess\Support\Mess;
use App\Modules\Mess\Support\MessException;
use App\Modules\MessMeals\Models\MessMeal;
use App\Modules\MessMeals\Models\MessTurn;
use App\Support\Audit\Audit;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * M54.03 Whose turn the bazar is: the only writer of mess_turns. Turns of a
 * mess never lie over each other. Planning gives each in turn n days, in the
 * order of the list; who has left or has stopped his meals for all of these
 * days is passed. Added by hand (batch 33).
 */
final class Turns
{
    /** The longest time that is planned at once, and the longest turn, in days. */
    public const PLAN_DAYS = 92;

    public const LONGEST = 31;

    /** Who shops on a day by the plan, or null (nobody planned, or he is not in the mess on that day). */
    public static function shopperOn(Business $business, string $day): ?MessMember
    {
        $member = self::on($business, $day)?->member;

        return $member !== null && $member->isHere($day) ? $member : null;
    }

    public static function on(Business $business, string $day): ?MessTurn
    {
        return self::query($business)->where('from_on', '<=', $day)->where('until_on', '>=', $day)->with('member.party')->orderByDesc('from_on')->first();
    }

    /** Turns that touch a time, by day. @return Collection<int, MessTurn> */
    public static function between(Business $business, string $from, string $until): Collection
    {
        return self::query($business)->where('from_on', '<=', $until)->where('until_on', '>=', $from)->with('member.party')->orderBy('from_on')->get()->toBase();
    }

    /** The turn planned farthest ahead, or null. */
    public static function last(Business $business): ?MessTurn
    {
        return self::query($business)->orderByDesc('until_on')->first();
    }

    /** The next turn of a member that is not over, also one that runs now. */
    public static function next(MessMember $member): ?MessTurn
    {
        return MessTurn::query()->withoutGlobalScope('business')->where('member_id', $member->getKey())->whereNull('done_at')->where('until_on', '>=', Mess::today())->orderBy('from_on')->first();
    }

    /**
     * Plan a time: each in turn for n days.
     *
     * @param  list<string>  $order  member ids, the first one begins
     * @param  bool  $replace  turns of this time that are not done yet may go
     * @return array{made: int, passed: list<string>} passed = names of who was away in his turn
     */
    public static function plan(Business $business, string $from, string $until, int $days, array $order, bool $replace, ?string $userId): array
    {
        $order = array_values(array_unique($order));
        $length = $until < $from ? 0 : (int) CarbonImmutable::parse($from)->diffInDays(CarbonImmutable::parse($until)) + 1;

        match (true) {
            $length === 0 => throw new MessException('mess_turns.errors.until_before', 'until'),
            $length > self::PLAN_DAYS => throw new MessException('mess_turns.errors.plan_long', 'until', ['days' => \App\Support\Display::number(self::PLAN_DAYS)]),
            $from < Mess::today() => throw new MessException('mess_turns.errors.plan_past', 'from'),
            $order === [] => throw new MessException('mess_turns.errors.nobody', 'order'),
            $days < 1 || $days > self::LONGEST => throw new MessException('mess_turns.errors.long', 'days', ['days' => \App\Support\Display::number(self::LONGEST)]),
            default => null,
        };

        return DB::transaction(function () use ($business, $from, $until, $days, $order, $replace, $userId) {
            Mess::lock($business);
            $members = Mess::here($business, $from, $until)->keyBy(fn (MessMember $m) => (string) $m->getKey());

            if (array_diff($order, $members->keys()->all()) !== []) {
                throw new MessException('unknown_member', 'order');
            }

            $there = self::between($business, $from, $until);

            if ($there->isNotEmpty() && ! $replace) {
                throw new MessException('mess_turns.errors.planned', 'replace', ['n' => \App\Support\Display::number($there->count())]);
            }

            // Only a turn that is not done and begins in this time goes; one that runs already stays and is planned around.
            [$goes, $stays] = $there->partition(fn (MessTurn $t) => $t->done_at === null && $t->from_on->toDateString() >= $from);
            self::query($business)->whereKey($goes->map->getKey()->all())->delete();
            $away = self::away($business, $from, $until);
            $made = $at = 0;
            $passed = [];

            for ($day = CarbonImmutable::parse($from); ($d = $day->toDateString()) <= $until;) {
                if ($kept = $stays->first(fn (MessTurn $t) => $t->from_on->toDateString() <= $d && $t->until_on->toDateString() >= $d)) {
                    $day = CarbonImmutable::parse($kept->until_on->toDateString())->addDay();

                    continue;
                }

                $before = $stays->first(fn (MessTurn $t) => $t->from_on->toDateString() > $d)?->from_on->toDateString();
                $end = min($day->addDays($days - 1)->toDateString(), $until, $before === null ? $until : CarbonImmutable::parse($before)->subDay()->toDateString());
                $who = null;

                for ($i = 0; $i < count($order) && $who === null; $i++) {
                    $member = $members[$order[$at % count($order)]];
                    $at++;

                    if (! $member->isHere($d) || ! $member->isHere($end) || self::awayAll($away[(string) $member->getKey()] ?? [], $d, $end)) {
                        $passed[(string) $member->getKey()] = $member->name();

                        continue;
                    }

                    $who = $member;
                }

                if ($who !== null) {
                    self::make($business, $who, $d, $end, $userId);
                    $made++;
                }

                $day = CarbonImmutable::parse($end)->addDay();
            }

            if ($made === 0) {
                throw new MessException('mess_turns.errors.nobody_here', 'order');
            }

            Audit::record('home.mess.turn.planned', $business, summary: __('mess_turns.audit.planned', ['from' => $from, 'until' => $until], 'bn'), meta: ['from' => $from, 'until' => $until, 'rows' => $made], business: $business);

            return ['made' => $made, 'passed' => array_values($passed)];
        });
    }

    public static function add(Business $business, string $memberId, string $from, string $until, ?string $userId): MessTurn
    {
        return DB::transaction(function () use ($business, $memberId, $from, $until, $userId) {
            Mess::lock($business);
            $member = self::sound($business, $memberId, $from, $until);

            return self::make($business, $member, $from, $until, $userId);
        });
    }

    public static function change(Business $business, MessTurn $turn, string $memberId, string $from, string $until): void
    {
        DB::transaction(function () use ($business, $turn, $memberId, $from, $until) {
            Mess::lock($business);
            $turn = self::fresh($business, $turn);
            $member = self::sound($business, $memberId, $from, $until, $turn);
            $moved = (string) $turn->member_id !== (string) $member->getKey() || $turn->from_on->toDateString() !== $from;
            $turn->forceFill(['member_id' => $member->getKey(), 'from_on' => $from, 'until_on' => $until] + ($moved ? ['told_at' => null] : []))->save();
        });
    }

    /** Two turns change their people; the days stay. */
    public static function swap(Business $business, MessTurn $a, string $otherId): void
    {
        DB::transaction(function () use ($business, $a, $otherId) {
            Mess::lock($business);
            $a = self::fresh($business, $a);
            $b = \Illuminate\Support\Str::isUuid($otherId) ? self::query($business)->find($otherId) : null;

            if ($b === null || $a->is($b)) {
                throw new MessException('mess_turns.errors.other', 'other');
            }

            if ($a->done_at !== null || $b->done_at !== null) {
                throw new MessException('mess_turns.errors.done', 'other');
            }

            foreach ([[$a, $b], [$b, $a]] as [$turn, $from]) {
                self::here($from->member()->with('party')->first(), $turn->from_on->toDateString(), $turn->until_on->toDateString(), 'other');
            }

            [$one, $two] = [$a->member_id, $b->member_id];
            $a->forceFill(['member_id' => $two, 'told_at' => null])->save();
            $b->forceFill(['member_id' => $one, 'told_at' => null])->save();
        });
    }

    public static function done(Business $business, MessTurn $turn, bool $done, ?string $userId): void
    {
        DB::transaction(function () use ($business, $turn, $done, $userId) {
            Mess::lock($business);
            $turn = self::query($business)->findOrFail($turn->getKey());

            if ($done && $turn->from_on->toDateString() > Mess::today()) {
                throw new MessException('mess_turns.errors.not_yet');
            }

            $turn->forceFill($done ? ['done_at' => $turn->done_at ?? now(), 'done_by' => $turn->done_by ?? $userId] : ['done_at' => null, 'done_by' => null])->save();
        });
    }

    public static function drop(Business $business, MessTurn $turn): void
    {
        DB::transaction(function () use ($business, $turn) {
            Mess::lock($business);
            self::fresh($business, $turn)->delete();
        });
    }

    // ------------------------------------------------------------- inside

    private static function query(Business $business): \Illuminate\Database\Eloquent\Builder
    {
        return MessTurn::query()->withoutGlobalScope('business')->where('business_id', $business->getKey());
    }

    private static function make(Business $business, MessMember $member, string $from, string $until, ?string $userId): MessTurn
    {
        return tap(new MessTurn, fn (MessTurn $t) => $t->forceFill(['business_id' => $business->getKey(), 'member_id' => $member->getKey(), 'from_on' => $from, 'until_on' => $until, 'created_by' => $userId])->save());
    }

    /** The turn as it stands now; a done one is not changed. */
    private static function fresh(Business $business, MessTurn $turn): MessTurn
    {
        $turn = self::query($business)->findOrFail($turn->getKey());

        if ($turn->done_at !== null) {
            throw new MessException('mess_turns.errors.done');
        }

        return $turn;
    }

    private static function sound(Business $business, string $memberId, string $from, string $until, ?MessTurn $self = null): MessMember
    {
        $member = Mess::member($business, $memberId) ?? throw new MessException('unknown_member', 'member_id');

        if ($until < $from) {
            throw new MessException('mess_turns.errors.until_before', 'until_on');
        }

        if (CarbonImmutable::parse($from)->diffInDays(CarbonImmutable::parse($until)) >= self::LONGEST) {
            throw new MessException('mess_turns.errors.long', 'until_on', ['days' => \App\Support\Display::number(self::LONGEST)]);
        }

        self::here($member, $from, $until, 'member_id');
        $other = self::query($business)->where('from_on', '<=', $until)->where('until_on', '>=', $from)->when($self !== null, fn ($q) => $q->whereKeyNot($self->getKey()))->with('member.party')->orderBy('from_on')->first();

        if ($other !== null) {
            throw new MessException('mess_turns.errors.taken', 'from_on', ['name' => (string) $other->member?->name(), 'from' => \App\Support\Display::date($other->from_on), 'until' => \App\Support\Display::date($other->until_on)]);
        }

        return $member;
    }

    private static function here(?MessMember $member, string $from, string $until, string $field): void
    {
        if ($member === null || ! $member->isHere($from) || ! $member->isHere($until)) {
            throw new MessException('not_here', $field, ['name' => (string) $member?->name()]);
        }
    }

    /** Days on which somebody has written that he does not eat. @return array<string, array<string, true>> */
    private static function away(Business $business, string $from, string $until): array
    {
        $out = [];

        foreach (MessMeal::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->whereBetween('day', [$from, $until])->whereRaw('(breakfast + lunch + dinner + guest_breakfast + guest_lunch + guest_dinner) = 0')->where('by_self', true)->get(['member_id', 'day']) as $row) {
            $out[(string) $row->member_id][$row->day->toDateString()] = true;
        }

        return $out;
    }

    /** @param array<string, true> $away */
    private static function awayAll(array $away, string $from, string $until): bool
    {
        for ($day = CarbonImmutable::parse($from); ($d = $day->toDateString()) <= $until; $day = $day->addDay()) {
            if (! isset($away[$d])) {
                return false;
            }
        }

        return true;
    }
}
