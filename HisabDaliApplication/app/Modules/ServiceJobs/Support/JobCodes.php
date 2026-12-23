<?php

namespace App\Modules\ServiceJobs\Support;

use App\Models\User;
use App\Modules\ServiceBookings\Models\ServiceBooking;
use App\Modules\ServiceBookings\Support\BookingRules;
use App\Modules\ServiceBookings\Support\Bookings;
use App\Modules\ServiceCatalog\Support\ServiceSettings;
use App\Modules\ServiceJobs\Models\JobCode;
use App\Support\BanglaInput;
use Illuminate\Contracts\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M81.06 Two codes of four digits that only the buyer sees, on the own page
 * of the booking: one said at the door before the work begins, one when it is
 * done and right. The pattern is Delivery\Support\DoorCodes.
 *
 * - Asked for while the admin has codes_on. Nobody is ever stuck: with a
 *   reason in place of the code the step is taken too, and the buyer is told.
 * - Wrong tries are counted for good, outside the transaction of the step;
 *   after code_tries of them only a new code of the buyer (or a reason) helps.
 * - Encrypted in the database, gone when the step is done, and never on a
 *   page, in a notice, an export or the log of the provider.
 *
 * Added by hand (batch 23).
 */
final class JobCodes
{
    /** Why there is no code: words in lang service_job.without. */
    public const WITHOUT = ['no_phone', 'someone_else', 'no_code', 'other'];

    /** Is a code of this kind asked for now? */
    public static function needed(ServiceBooking $booking, string $kind): bool
    {
        return (bool) ServiceSettings::get('codes_on') && self::isWaiting($booking, $kind);
    }

    /** For the buyer's own page only: the code, or null when none is asked for now. */
    public static function forBuyer(ServiceBooking $booking, string $kind): ?string
    {
        // Made at the first look: codes were switched on later, or nobody pressed "on my way".
        return self::needed($booking, $kind) ? (string) (self::of($booking, $kind)?->code ?? self::make($booking, $kind)->code) : null;
    }

    /** The buyer takes another one: somebody heard the old one, or it was typed wrong too often. @throws JobException */
    public static function again(User $user, string $number, string $kind): void
    {
        DB::transaction(function () use ($user, $number, $kind) {
            $booking = Bookings::lock(Bookings::own($user, $number));
            self::needed($booking, $kind) || throw new JobException('code_gone');
            self::make($booking, $kind);
        });
    }

    public static function of(ServiceBooking $booking, string $kind): ?JobCode
    {
        return JobCode::query()->where('service_booking_id', $booking->getKey())->where('kind', $kind)->first();
    }

    /** Too many wrong ones. */
    public static function isLocked(?JobCode $row): bool
    {
        return $row !== null && $row->wrong_tries >= max(1, (int) ServiceSettings::get('code_tries'));
    }

    /** A fresh code in place of the old one. */
    public static function make(ServiceBooking $booking, string $kind): JobCode
    {
        // The page and a button may come at the same moment: one row for each kind.
        JobCode::query()->insertOrIgnore(['id' => (string) Str::uuid7(), 'service_booking_id' => $booking->getKey(), 'kind' => $kind, 'created_at' => now(), 'updated_at' => now()]);
        $row = JobCode::query()->where('service_booking_id', $booking->getKey())->where('kind', $kind)->firstOrFail();
        $old = (string) $row->code;

        do {
            $code = str_pad((string) random_int(0, 9999), 4, '0', STR_PAD_LEFT);
        } while ($code === $old);

        $row->forceFill(['code' => $code, 'wrong_tries' => 0, 'used_at' => null, 'skipped_key' => null, 'skipped_why' => null, 'skipped_by' => null])->save();

        return $row;
    }

    /**
     * Before the step, outside its transaction: a wrong code counts although the step does not happen.
     *
     * @param  array{code?: ?string, why?: ?string, words?: ?string}  $proof
     *
     * @throws JobException code_needed, code_wrong, code_locked, words
     */
    public static function check(string $businessId, string $number, string $kind, array $proof): void
    {
        $booking = ServiceBooking::query()->findOrFail(Bookings::asked($businessId, $number));

        // Somebody who was asked before must not use up the tries.
        if ((string) $booking->business_id !== $businessId || ! self::needed($booking, $kind)) {
            return;
        }

        $code = self::clean($proof['code'] ?? null);

        if ($code === '') {
            in_array($proof['why'] ?? null, self::WITHOUT, true) || throw new JobException('code_needed', field: 'code');
            $proof['why'] === 'other' && mb_strlen(trim((string) ($proof['words'] ?? ''))) < 3 && throw new JobException('words', field: 'words');

            return;
        }

        $row = self::of($booking, $kind);
        self::isLocked($row) && throw new JobException('code_locked', field: 'code');

        if ($row !== null && $row->code !== null && hash_equals((string) $row->code, $code)) {
            return;
        }
        if ($row !== null) {
            JobCode::query()->whereKey($row->getKey())->increment('wrong_tries');
            $row->refresh();
        }

        throw new JobException(self::isLocked($row) ? 'code_locked' : 'code_wrong', field: 'code');
    }

    /**
     * Inside the step's transaction, with the booking locked: how it was proved. The code itself is not needed any more.
     *
     * @param  array{code?: ?string, why?: ?string, words?: ?string}  $proof
     * @return string|null why there was no code; null = with the code, or none was asked for
     *
     * @throws JobException
     */
    public static function close(ServiceBooking $booking, string $kind, array $proof, User $by): ?string
    {
        if (! self::needed($booking, $kind)) {
            JobCode::query()->where('service_booking_id', $booking->getKey())->where('kind', $kind)->delete();

            return null;
        }

        $row = JobCode::query()->where('service_booking_id', $booking->getKey())->where('kind', $kind)->lockForUpdate()->first();
        $code = self::clean($proof['code'] ?? null);

        if ($code !== '') {
            // A new one was made between check() and here.
            $row !== null && ! self::isLocked($row) && hash_equals((string) $row->code, $code) || throw new JobException('code_wrong', field: 'code');
            $row->forceFill(['code' => null, 'used_at' => now()])->save();

            return null;
        }

        $why = (string) ($proof['why'] ?? '');
        in_array($why, self::WITHOUT, true) || throw new JobException('code_needed', field: 'code');
        $words = trim((string) ($proof['words'] ?? ''));
        $row ??= (new JobCode)->forceFill(['service_booking_id' => $booking->getKey(), 'kind' => $kind]);
        $row->forceFill(['code' => null, 'skipped_key' => $why, 'skipped_why' => $words === '' ? null : mb_substr($words, 0, 250), 'skipped_by' => $by->getKey()])->save();

        return $why;
    }

    /** Another provider will come, or nobody: the old codes are worth nothing. */
    public static function drop(ServiceBooking $booking): void
    {
        JobCode::query()->where('service_booking_id', $booking->getKey())->delete();
    }

    /** M01.05 The buyer's account is deleted. @param Builder|\Illuminate\Database\Eloquent\Builder $bookings a query for their ids */
    public static function forget(Builder $bookings): void
    {
        JobCode::query()->whereIn('service_booking_id', $bookings)->update(['code' => null, 'skipped_why' => null]);
    }

    /** The step this code stands for comes next. */
    private static function isWaiting(ServiceBooking $booking, string $kind): bool
    {
        return match ($kind) {
            JobCode::START => $booking->state === ServiceBooking::ON_THE_WAY || ($booking->state === ServiceBooking::CONFIRMED && $booking->starts_at->copy()->subMinutes((int) BookingRules::get('code_minutes'))->isPast()),
            JobCode::FINISH => $booking->state === ServiceBooking::STARTED,
            default => false,
        };
    }

    private static function clean(?string $code): string
    {
        return (string) preg_replace('/\D/', '', (string) BanglaInput::digits((string) $code));
    }
}
