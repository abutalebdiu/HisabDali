<?php

namespace App\Modules\ServiceBooks\Support;

use App\Models\Business;
use App\Models\Operation;
use App\Modules\Operations\Support\Operations;
use App\Modules\Operations\Support\OperationSettings;
use App\Modules\Operations\Support\StatusFlow;
use App\Modules\ServiceBookings\Models\ServiceBooking;
use App\Modules\ServiceBooks\Models\JobBook;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M81.11, M41.01 The job card of a booking: an operation of the type job_card
 * (JC-…) of the provider that has it, made when it says yes, begun, completed
 * and cancelled with the booking. It gathers what the job brings in and
 * costs (operation_id in the ledger). Nobody moves it by hand. Added by hand
 * (batch 23).
 */
final class JobCards
{
    /** The steps from one state to another. A completed one never goes back. */
    private const STEPS = [
        JobBook::PLANNED => [JobBook::ACTIVE => [JobBook::ACTIVE], JobBook::COMPLETED => [JobBook::ACTIVE, JobBook::COMPLETED], JobBook::CANCELLED => [JobBook::CANCELLED]],
        JobBook::ACTIVE => [JobBook::COMPLETED => [JobBook::COMPLETED], JobBook::CANCELLED => [JobBook::CANCELLED], JobBook::PLANNED => [JobBook::CANCELLED, JobBook::PLANNED]],
        // The same provider is picked once more.
        JobBook::CANCELLED => [JobBook::PLANNED => [JobBook::PLANNED], JobBook::ACTIVE => [JobBook::PLANNED, JobBook::ACTIVE], JobBook::COMPLETED => [JobBook::PLANNED, JobBook::ACTIVE, JobBook::COMPLETED]],
    ];

    /** How the card of this business has to stand now. */
    public static function wanted(ServiceBooking $booking, string $businessId): string
    {
        return (string) $booking->business_id !== $businessId ? JobBook::CANCELLED : match ($booking->state) {
            ServiceBooking::CONFIRMED, ServiceBooking::ON_THE_WAY => JobBook::PLANNED,
            ServiceBooking::STARTED => JobBook::ACTIVE,
            ServiceBooking::DONE => JobBook::COMPLETED,
            default => JobBook::CANCELLED,
        };
    }

    /** Makes the card, or brings it to where the booking is. Null when there is nothing to keep (it never had this job). @param bool $needed a bill wants a card, whatever became of the booking */
    public static function follow(ServiceBooking $booking, Business $business, string $userId, bool $needed = false): ?JobBook
    {
        $id = (string) $business->getKey();
        $wanted = self::wanted($booking, $id);

        return DB::transaction(function () use ($booking, $business, $id, $wanted, $userId, $needed) {
            $book = self::lock($booking, $id);

            if ($book === null) {
                if ($wanted === JobBook::CANCELLED && ! $needed) {
                    return null;
                }

                DB::table('service_job_books')->insertOrIgnore(['id' => (string) Str::uuid7(), 'business_id' => $id, 'service_booking_id' => $booking->getKey(), 'state' => JobBook::PLANNED, 'created_at' => now(), 'updated_at' => now()]);
                $book = self::lock($booking, $id);
            }

            $card = $book->operation_id === null ? null : Operation::withoutGlobalScope('business')->find($book->operation_id);

            // Taken up again by the same provider; where the flow of the type is not seeded yet, on a new card.
            if ($card?->status === JobBook::CANCELLED && $wanted !== JobBook::CANCELLED && ! StatusFlow::for('operation', 'job_card')->allows(JobBook::CANCELLED, JobBook::PLANNED)) {
                $card = null;
            }

            if ($card === null) {
                $card = Operations::create($business, 'job_card', [
                    'title' => self::title($booking), 'planned_start_on' => $booking->day->toDateString(),
                    'attributes' => ['service_booking_id' => (string) $booking->getKey(), 'number' => (string) $booking->number],
                ], $userId);
                $book->forceFill(['operation_id' => $card->getKey(), 'state' => JobBook::PLANNED])->save();
            }

            foreach (self::STEPS[$card->status][$wanted] ?? [] as $to) {
                Operations::transition($card, $to, self::day($booking, $to), null, true);
            }

            if ($card->status === JobBook::PLANNED && $card->planned_start_on?->toDateString() !== $booking->day->toDateString()) {
                Operations::movePlannedStart($card, $booking->day->toDateString());
            }

            $book->state === $card->status || $book->forceFill(['state' => $card->status])->save();

            return $book->setRelation('operation', $card);
        });
    }

    public static function lock(ServiceBooking $booking, string $businessId): ?JobBook
    {
        return JobBook::query()->where('service_booking_id', $booking->getKey())->where('business_id', $businessId)->lockForUpdate()->first();
    }

    private static function title(ServiceBooking $booking): string
    {
        return mb_substr((string) (((array) $booking->service_name)['bn'] ?? ''), 0, 95).' · '.$booking->number;
    }

    /** The day of a step as people in Bangladesh count it; never after today. */
    private static function day(ServiceBooking $booking, string $to): string
    {
        $at = match ($to) {
            JobBook::ACTIVE => $booking->started_at ?? $booking->done_at,
            JobBook::COMPLETED => $booking->done_at,
            default => null,
        };

        return min(OperationSettings::today(), Carbon::parse($at ?? now())->setTimezone('Asia/Dhaka')->toDateString());
    }
}
