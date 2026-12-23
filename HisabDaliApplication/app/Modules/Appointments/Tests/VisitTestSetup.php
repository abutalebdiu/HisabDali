<?php

namespace App\Modules\Appointments\Tests;

use App\Modules\Appointments\Models\Appointment;
use App\Modules\Appointments\Support\AppointmentException;
use App\Modules\Appointments\Support\DayPlan;
use App\Modules\Appointments\Support\Visits;
use App\Modules\Appointments\Support\VisitWords;
use App\Modules\SalonServices\Models\SalonService;
use App\Modules\SalonServices\Models\SalonStaff;
use App\Modules\SalonServices\Tests\SalonSetup;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/** M42.02 A salon with bookings, for the tests; it is Tuesday 22 December 2026, 12:00. Names and mobiles are invented. Added by hand (batch 26). */
trait VisitTestSetup
{
    use SalonSetup;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        $this->setUpSalon();
    }

    /** @return array{service_id: string, staff_id: ?string} */
    protected function line(SalonService $service, ?SalonStaff $staff = null): array
    {
        return ['service_id' => (string) $service->getKey(), 'staff_id' => $staff === null ? null : (string) $staff->getKey()];
    }

    /** সালমা, hair cut with শিরিন. @param array<string, mixed> $more @return array<string, mixed> */
    protected function booking(string $time, array $more = [], string $day = '2026-12-22'): array
    {
        return $more + ['day' => $day, 'time' => $time, 'lines' => [$this->line($this->haircut, $this->shirin)], 'party_id' => (string) $this->salma->getKey(), 'key' => (string) Str::uuid()];
    }

    /** @param array<string, mixed> $more */
    protected function book(string $time, array $more = [], string $day = '2026-12-22'): Appointment
    {
        return Visits::book($this->salon, $this->booking($time, $more, $day), (string) $this->salonOwner->getKey())['visit'];
    }

    /** @param array<string, mixed> $more */
    protected function walkIn(?SalonStaff $staff = null, array $more = []): Appointment
    {
        return Visits::walkIn($this->salon, $more + ['lines' => [$this->line($this->haircut, $staff)], 'key' => (string) Str::uuid()], (string) $this->salonOwner->getKey());
    }

    /** When somebody who waits is expected to have the turn, "12:20". */
    protected function turn(Appointment $visit): ?string
    {
        $turn = DayPlan::of($this->salon->fresh(), '2026-12-22')->turns[(string) $visit->getKey()] ?? null;

        return $turn === null ? null : VisitWords::clock($turn['from']);
    }

    /** "12:00-12:20 শিরিন আক্তার" of each line. @return list<string> */
    protected function linesOf(Appointment $visit): array
    {
        return $visit->lines()->with('staff')->get()->map(fn ($l) => VisitWords::clock($l->starts_at).'-'.VisitWords::clock($l->ends_at).' '.$l->staff?->name)->all();
    }

    protected function assertRefused(string $reason, \Closure $do): AppointmentException
    {
        try {
            $do();
        } catch (AppointmentException $e) {
            $this->assertSame($reason, $e->reason);
            $this->assertStringNotContainsString('appointments.errors', $e->userMessage());

            return $e;
        }

        $this->fail('Not refused: '.$reason);
    }

    protected function stateOf(Appointment $visit): string
    {
        $row = $visit->fresh(['operation']);
        // The operation and the visit always say the same.
        $this->assertSame($row->operation->status, $row->state);

        return $row->state;
    }
}
