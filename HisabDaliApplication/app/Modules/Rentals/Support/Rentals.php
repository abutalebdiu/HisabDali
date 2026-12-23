<?php

namespace App\Modules\Rentals\Support;

use App\Models\Operation;
use App\Modules\Operations\Support\Operations;
use App\Modules\Rentals\Models\Rental;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * M39 The way of a rental: planned, active (the vehicle is out), returned
 * (it is back, the bill is still to be made or paid), completed (nobody owes
 * anything and the deposit is back), or cancelled before it went out. The
 * state stands on the operation and on the rental; both are changed here
 * only, under one lock: the operation's row, then the rental's.
 *
 *     Rentals::lock($rental)                 // first step of every change, inside a transaction
 *     Rentals::out($rental, $at, $userId)    // planned to active, at the real time (M39.02)
 *     Rentals::back($rental, $at, $userId)   // active to returned
 *     Rentals::undoOut / undoBack            // a wrong entry; not once the bill is made
 *     Rentals::settle($rental)               // after money moved: completed, or open again
 *
 * Booking, changing and cancelling: Bookings. Added by hand (batch 24).
 */
final class Rentals
{
    /** Fresh and locked, with its operation: call it inside a transaction, before anything else is locked. */
    public static function lock(Rental $rental): Rental
    {
        $operation = Operation::query()->withoutGlobalScope('business')->whereKey($rental->getKey())->lockForUpdate()->firstOrFail();

        return Rental::query()->withoutGlobalScope('business')->whereKey($rental->getKey())->lockForUpdate()->firstOrFail()->setRelation('operation', $operation);
    }

    /** The vehicle goes out. @throws RentalException state, future, still_out */
    public static function out(Rental $rental, CarbonImmutable $at, ?string $userId): Rental
    {
        return DB::transaction(function () use ($rental, $at) {
            $row = self::in($rental, Rental::PLANNED);
            self::notAhead($at, 'out_at');
            VehicleDays::lock($row->asset_id);
            self::alone($row);
            Operations::transition($row->operation, Rental::ACTIVE, min(self::day($at), RentalSettings::today()));

            return self::write($row, ['state' => Rental::ACTIVE, 'out_at' => $at->utc(), 'late_told_at' => null]);
        });
    }

    /** It is back. @throws RentalException state, future, before_out */
    public static function back(Rental $rental, CarbonImmutable $at, ?string $userId): Rental
    {
        return DB::transaction(function () use ($rental, $at) {
            $row = self::in($rental, Rental::ACTIVE);
            self::notAhead($at, 'back_at');

            if ($at->lessThan($row->out_at)) {
                throw new RentalException('before_out', ['time' => RentalWords::time($row->out_at)], 'back_at');
            }

            Operations::transition($row->operation, Rental::RETURNED, min(self::day($at), RentalSettings::today()));

            return self::write($row, ['state' => Rental::RETURNED, 'back_at' => $at->utc()]);
        });
    }

    /** It did not go out after all: planned again. @throws RentalException state */
    public static function undoOut(Rental $rental, ?string $userId): Rental
    {
        return DB::transaction(function () use ($rental) {
            $row = self::in($rental, Rental::ACTIVE);
            Operations::transition($row->operation, Rental::PLANNED);
            $row->operation->forceFill(['starts_on' => $row->operation->planned_start_on])->save();

            return self::write($row, ['state' => Rental::PLANNED, 'out_at' => null]);
        });
    }

    /** It is not back yet after all: out again; what the way back had added to the bill goes. @throws RentalException state, billed, still_out */
    public static function undoBack(Rental $rental, ?string $userId): Rental
    {
        return DB::transaction(function () use ($rental, $userId) {
            $row = self::in($rental, Rental::RETURNED);

            if ($row->isBilled()) {
                throw new RentalException('billed');
            }

            VehicleDays::lock($row->asset_id);
            self::alone($row);

            if ($row->charges()->where('source', 'handover')->exists()) {
                Charges::put($row, 'handover', [], $userId);
            }

            Operations::transition($row->operation, Rental::ACTIVE);

            return self::write($row, ['state' => Rental::ACTIVE, 'back_at' => null]);
        });
    }

    /**
     * After money moved or a voucher was reversed: a billed rental on which
     * nobody owes anything and whose deposit is back is completed; one where
     * something is open again goes back to returned. The caller holds the lock.
     */
    public static function settle(Rental $row): Rental
    {
        if (! in_array($row->state, [Rental::RETURNED, Rental::COMPLETED], true)) {
            return $row;
        }

        $money = RentalMoney::of($row);
        $to = $row->isBilled() && $money['owed'] === 0 && $money['deposit'] === 0 ? Rental::COMPLETED : Rental::RETURNED;

        if ($to !== $row->state) {
            // By itself, after the money: no reason is asked for opening it again.
            Operations::transition($row->operation, $to, $to === Rental::COMPLETED ? max(self::day($row->back_at), $row->operation->starts_on->toDateString()) : null, null, true);
            self::write($row, ['state' => $to]);
        }

        return $row;
    }

    // ------------------------------------------------------------------ steps

    /** Locked and in the state this step needs. @throws RentalException state */
    public static function in(Rental $rental, string ...$states): Rental
    {
        $row = self::lock($rental);

        if (! in_array($row->state, $states, true)) {
            throw new RentalException('state', ['state' => RentalWords::state($row->state)]);
        }

        return $row;
    }

    /** @param array<string, mixed> $values */
    public static function write(Rental $row, array $values): Rental
    {
        $row->forceFill($values)->save();

        return $row;
    }

    public static function day(\DateTimeInterface $at): string
    {
        return CarbonImmutable::instance($at)->setTimezone('Asia/Dhaka')->toDateString();
    }

    private static function notAhead(CarbonImmutable $at, string $field): void
    {
        // A minute or two of another clock does not matter.
        if ($at->greaterThan(CarbonImmutable::now()->addMinutes(5))) {
            throw new RentalException('future', [], $field);
        }
    }

    /** The vehicle is not out with somebody else. */
    private static function alone(Rental $row): void
    {
        $other = Rental::query()->withoutGlobalScope('business')->where('asset_id', $row->asset_id)->where('state', Rental::ACTIVE)->whereKeyNot($row->getKey())->with('operation')->first();

        if ($other !== null) {
            throw new RentalException('still_out', ['code' => Display::digits($other->code())]);
        }
    }
}
