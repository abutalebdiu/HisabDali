<?php

namespace App\Modules\MessPeople\Support;

use App\Models\Business;
use App\Modules\Mess\Models\MessMember;
use App\Modules\Mess\Models\MessSeat;
use App\Modules\Mess\Models\MessStay;
use App\Modules\Mess\Support\Mess;
use App\Modules\Mess\Support\MessException;
use App\Support\Audit\Audit;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M54.01 The only writer of mess_stays: who has which seat from when until
 * when. A seat has one person on a day and a person one seat; the day before
 * the move is the last on the old seat. Two people pressing at once wait for
 * Mess::lock, and an index holds it too. Added by hand (batch 33).
 */
final class Stays
{
    /**
     * From $from on the member has this seat, or none (null).
     *
     * @throws MessException seat, seat_taken, not_here, later_seat, closed
     */
    public static function put(Business $business, MessMember $member, ?string $seatId, string $from, string $userId, string $field = 'seat_id'): ?MessStay
    {
        return DB::transaction(function () use ($business, $member, $seatId, $from, $userId, $field) {
            Mess::lock($business);
            $member = Mess::member($business, (string) $member->getKey()) ?? throw new MessException('unknown_member');
            $seat = $seatId === null ? null : self::seat($business, $seatId, $field);

            if ($from > Mess::today()) {
                throw new MessException('day_later', 'from');
            }
            if (! $member->isHere($from)) {
                throw new MessException('not_here', 'from', ['name' => $member->name()]);
            }
            if ($member->left_on !== null) {
                throw new MessException('gone', 'from');
            }

            $now = self::query($business)->where('member_id', $member->getKey())->where(fn (Builder $q) => $q->whereNull('until_on')->orWhere('until_on', '>=', $from))->orderBy('from_on')->get();

            if ($now->count() > 1 || ($now->first()?->until_on !== null)) {
                throw new MessException('mess_people.errors.later_seat', 'from', ['name' => $member->name()]);
            }

            $old = $now->first();

            if ($old !== null && $seat !== null && (string) $old->seat_id === (string) $seat->getKey() && $old->from_on->toDateString() <= $from) {
                return $old;
            }
            if ($old === null && $seat === null) {
                return null;
            }
            if ($old !== null && $old->from_on->toDateString() > $from) {
                throw new MessException('mess_people.errors.later_seat', 'from', ['name' => $member->name()]);
            }

            Open::from($business, $from, field: 'from');
            $seat !== null && self::free($business, $seat, $from, $field, $old);
            // On that seat since the same day: the row was a slip and goes.
            $old !== null && ($old->from_on->toDateString() === $from ? $old->delete() : $old->forceFill(['until_on' => self::before($from)])->save());
            $stay = $seat === null ? null : tap(new MessStay, fn (MessStay $s) => $s->forceFill(['business_id' => $business->getKey(), 'seat_id' => $seat->getKey(), 'member_id' => $member->getKey(), 'from_on' => $from, 'created_by' => $userId])->save());
            Audit::record('home.mess.seat.'.($seat === null ? 'given_up' : 'taken'), $member, summary: __('mess_people.audit.'.($seat === null ? 'seat_given_up' : 'seat_taken'), [], 'bn'), business: $business);

            return $stay;
        });
    }

    /** The member leaves after this day: his seat is free from the next one. Inside the transaction of Members. */
    public static function end(Business $business, MessMember $member, string $day): void
    {
        self::query($business)->where('member_id', $member->getKey())->where('from_on', '>', $day)->delete();
        self::query($business)->where('member_id', $member->getKey())->where(fn (Builder $q) => $q->whereNull('until_on')->orWhere('until_on', '>', $day))->update(['until_on' => $day, 'updated_at' => now()]);
    }

    /** Leaving was a slip: the seat of the last day again, when nobody has it since. @return bool did he get a seat back or had he none */
    public static function reopen(Business $business, MessMember $member, string $lastDay): bool
    {
        $last = self::query($business)->where('member_id', $member->getKey())->where('until_on', $lastDay)->with('seat')->first();

        if ($last === null) {
            return true;
        }
        if ($last->seat->archived_at !== null || self::query($business)->where('seat_id', $last->seat_id)->where('from_on', '>', $lastDay)->exists()) {
            return false;
        }

        $last->forceFill(['until_on' => null])->save();

        return true;
    }

    /** The day of coming was put right: the first seat, taken on that day, begins with it. @throws MessException seat_taken, later_seat */
    public static function comeOn(Business $business, MessMember $member, string $old, string $new): void
    {
        $first = self::query($business)->where('member_id', $member->getKey())->with('seat')->orderBy('from_on')->first();

        if ($first === null) {
            return;
        }
        if ($first->from_on->toDateString() === $old && ($first->until_on === null || $first->until_on->toDateString() >= $new)) {
            $new < $old && self::free($business, $first->seat, $new, 'joined_on', $first);
            $first->forceFill(['from_on' => $new])->save();
        } elseif ($first->from_on->toDateString() < $new) {
            throw new MessException('mess_people.errors.later_seat', 'joined_on', ['name' => $member->name()]);
        }
    }

    /** Seats nobody has now, for a picker: id => "রুম ১, সিট ক". @return array<string, string> */
    public static function freeSeats(Business $business): array
    {
        return MessSeat::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->whereNull('archived_at')->whereDoesntHave('stays', fn (Builder $q) => $q->whereNull('until_on'))
            ->with('room')->get()->sortBy(fn (MessSeat $s) => $s->label(), SORT_NATURAL)->mapWithKeys(fn (MessSeat $s) => [(string) $s->getKey() => $s->label()])->all();
    }

    /** The seat of now of every member who has one: member id => stay with seat and room. @return Collection<string, MessStay> */
    public static function now(Business $business): Collection
    {
        return self::query($business)->whereNull('until_on')->with('seat.room')->get()->keyBy(fn (MessStay $s) => (string) $s->member_id)->toBase();
    }

    public static function query(Business $business): Builder
    {
        return MessStay::query()->withoutGlobalScope('business')->where('mess_stays.business_id', $business->getKey());
    }

    public static function before(string $day): string
    {
        return CarbonImmutable::parse($day)->subDay()->toDateString();
    }

    private static function seat(Business $business, string $id, string $field): MessSeat
    {
        $seat = Str::isUuid($id) ? MessSeat::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->whereNull('archived_at')->with('room')->find($id) : null;

        return $seat ?? throw new MessException('mess_people.errors.seat', $field);
    }

    /** @throws MessException seat_taken */
    private static function free(Business $business, MessSeat $seat, string $from, string $field, ?MessStay $but = null): void
    {
        $other = self::query($business)->where('seat_id', $seat->getKey())->when($but !== null, fn (Builder $q) => $q->whereKeyNot($but->getKey()))
            ->where(fn (Builder $q) => $q->whereNull('until_on')->orWhere('until_on', '>=', $from))->with('member.party')->orderByDesc('from_on')->first();

        if ($other !== null) {
            throw new MessException('mess_people.errors.'.($other->until_on === null ? 'seat_taken' : 'seat_taken_until'), $field, ['name' => (string) $other->member?->name(), 'seat' => $seat->label(), 'date' => Display::date($other->until_on)]);
        }
    }
}
