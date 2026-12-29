<?php

namespace App\Modules\EventGears\Support;

use App\Models\Business;
use App\Modules\EventBookings\Models\EventBooking;
use App\Modules\EventBookings\Support\Bookings;
use App\Modules\EventBookings\Support\EventException;
use App\Modules\EventGears\Models\EventGear;
use App\Modules\EventGears\Models\EventGearUse;
use App\Support\Audit\Audit;
use App\Support\Display;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** M68.05 What of the own things goes along to an own event: asked, out, back with what is broken or missing. The only writer of event_gear_uses. No money: a customer pays for the event, not for the chairs. Locks: the booking, then the things. Added by hand (batch 41). */
final class GearUses
{
    /**
     * What goes along, all at once: a thing that is not named stays, zero takes it off.
     *
     * @param  array<string, array{qty: ?int, note?: ?string}>  $wanted  by the id of the thing
     * @param  string|null  $short  his word when more is asked than is free that day
     *
     * @throws EventException state, amount, gone_already, short, short_words
     */
    public static function plan(EventBooking $booking, array $wanted, bool $yes, ?string $short, string $userId): void
    {
        DB::transaction(function () use ($booking, $wanted, $yes, $short, $userId) {
            $row = Bookings::lock($booking);
            $row->isOpen() || throw new EventException('event_bookings.state', ['state' => $row->stateLabel()], 'gears');
            $business = Business::query()->findOrFail($row->business_id);
            $gears = Gears::lock($business, array_map(strval(...), array_keys($wanted)));
            $there = self::of($row)->keyBy('gear_id');
            $day = $row->event_on->toDateString();
            $free = Gears::free($business, $day, $day, null, (string) $row->getKey());
            $changed = false;

            foreach ($gears as $id => $gear) {
                $use = $there->get($id);
                $qty = (int) ($wanted[$id]['qty'] ?? 0);
                $note = blank($wanted[$id]['note'] ?? null) ? null : mb_substr(trim((string) $wanted[$id]['note']), 0, 200);

                if ($qty === (int) $use?->qty && ($qty === 0 || $note === $use->note)) {
                    continue;
                }

                $use?->out_at === null || throw new EventException('event_gears.gone_already', ['name' => $gear->name], "gears.$id.qty");
                $qty >= 0 && $qty <= (int) GearSettings::get('qty_max') || throw new EventException('event_gears.amount', [], "gears.$id.qty");
                $changed = true;

                if ($qty === 0) {
                    $use?->delete();

                    continue;
                }

                $gear->isActive() || throw new EventException('event_gears.away', ['name' => $gear->name], "gears.$id.qty");
                $over = $qty > ($free[$id] ?? 0);
                $over && $qty > (int) $use?->qty && self::short($gear, $qty, $free[$id] ?? 0, $yes, $short);
                ($use ?? (new EventGearUse)->forceFill(['booking_id' => $row->getKey(), 'business_id' => $business->getKey(), 'gear_id' => $id, 'created_by' => $userId]))
                    ->forceFill(['qty' => $qty, 'note' => $note, 'short_words' => $over ? (blank($short) ? $use?->short_words : mb_substr(trim((string) $short), 0, 200)) : null])->save();
            }

            $changed && Audit::record('service.events.gear.planned', $row->operation, summary: (string) __('event_gears.audit.planned', ['code' => $row->code()], 'bn'), business: $business);
        });
    }

    /** More is asked than is free: said, and only on his yes with a word. Used by a hire too. @throws EventException short, short_words */
    public static function short(EventGear $gear, int $qty, int $free, bool $yes, ?string $words): void
    {
        $yes || throw new EventException('event_gears.short', ['name' => $gear->name, 'n' => Display::number($qty), 'free' => Display::number(max(0, $free))], 'short');
        mb_strlen(trim((string) $words)) >= 3 || throw new EventException('event_gears.short_words', [], 'short_words');
    }

    /** Everything that is written went out. @throws EventException nothing, state */
    public static function out(EventBooking $booking): void
    {
        self::step($booking, function (EventBooking $row, Collection $uses) {
            $row->isStanding() || throw new EventException('event_bookings.state', ['state' => $row->stateLabel()], 'gears');
            $go = $uses->whereNull('out_at');
            $go->isEmpty() && throw new EventException('event_gears.nothing', [], 'gears');
            $go->each(fn (EventGearUse $u) => $u->forceFill(['out_at' => now()])->save());
        }, 'went');
    }

    /**
     * It is back: what is broken or missing is typed, the rest came whole.
     *
     * @param  array<string, array{broken?: ?int, missing?: ?int}>  $counts  by the id of the use
     *
     * @throws EventException nothing, more_than_out
     */
    public static function back(EventBooking $booking, array $counts, string $userId): void
    {
        self::step($booking, function (EventBooking $row, Collection $uses) use ($counts, $userId) {
            $home = $uses->whereNotNull('out_at')->whereNull('back_at');
            $home->isEmpty() && throw new EventException('event_gears.nothing', [], 'gears');

            foreach ($home as $use) {
                $id = (string) $use->getKey();
                [$broken, $missing] = [max(0, (int) ($counts[$id]['broken'] ?? 0)), max(0, (int) ($counts[$id]['missing'] ?? 0))];
                $broken + $missing > $use->qty && throw new EventException('event_gears.more_than_out', ['name' => $use->gear->name, 'n' => Display::number($use->qty)], "counts.$id.broken");
                $use->forceFill(['back_at' => now(), 'came' => $use->qty - $broken - $missing, 'broken' => $broken, 'missing' => $missing])->save();
                self::write($use, $row, -1, $userId);
            }
        }, 'came');
    }

    /** The last step was a mistake: what came back is out again, or what went out is only written. @throws EventException nothing */
    public static function undo(EventBooking $booking, string $userId): void
    {
        self::step($booking, function (EventBooking $row, Collection $uses) use ($userId) {
            if (($came = $uses->whereNotNull('back_at'))->isNotEmpty()) {
                foreach ($came as $use) {
                    self::write($use, $row, 1, $userId);
                    $use->forceFill(['back_at' => null, 'came' => 0, 'broken' => 0, 'missing' => 0])->save();
                }
            } elseif (($gone = $uses->whereNotNull('out_at'))->isNotEmpty()) {
                $gone->each(fn (EventGearUse $u) => $u->forceFill(['out_at' => null])->save());
            } else {
                throw new EventException('event_gears.nothing', [], 'gears');
            }
        }, 'undone');
    }

    /** @return Collection<int, EventGearUse> with their things */
    public static function of(EventBooking $booking): Collection
    {
        return EventGearUse::query()->withoutGlobalScope('business')->where('booking_id', $booking->getKey())->with('gear')->orderBy('created_at')->orderBy('id')->get();
    }

    /**
     * For the page of a booking.
     *
     * @return array{uses: Collection<int, EventGearUse>, gears: Collection<int, EventGear>, free: array<string, int>, open: bool} free = without what this event takes
     */
    public static function page(EventBooking $booking): array
    {
        $business = Business::query()->findOrFail($booking->business_id);
        $uses = self::of($booking);
        $open = $booking->isOpen();
        $day = $booking->event_on->toDateString();

        return ['uses' => $uses, 'gears' => $open ? Gears::all($business) : collect(), 'free' => $open ? Gears::free($business, $day, $day, null, (string) $booking->getKey()) : [], 'open' => $open];
    }

    /** @param \Closure(EventBooking, Collection<int, EventGearUse>): void $do */
    private static function step(EventBooking $booking, \Closure $do, string $what): void
    {
        DB::transaction(function () use ($booking, $do, $what) {
            $row = Bookings::lock($booking);
            Gears::lock(Business::query()->findOrFail($row->business_id), self::of($row)->pluck('gear_id')->map(strval(...))->all());
            $do($row, self::of($row));
            Audit::record('service.events.gear.'.$what, $row->operation, summary: (string) __('event_gears.audit.'.$what, ['code' => $row->code()], 'bn'), business: $row->business_id);
        });
    }

    /** Broken and missing ones off the number, or on it again. */
    private static function write(EventGearUse $use, EventBooking $row, int $side, string $userId): void
    {
        foreach (['broken' => $use->broken, 'lost' => $use->missing] as $reason => $n) {
            $n > 0 && Gears::log($use->gear, $side * $n, $reason, GearSettings::today(), $userId, (string) __($side < 0 ? 'event_gears.log.event' : 'event_gears.log.undone', ['code' => $row->code()], 'bn'), ['booking_id' => (string) $row->getKey()]);
        }
    }
}
