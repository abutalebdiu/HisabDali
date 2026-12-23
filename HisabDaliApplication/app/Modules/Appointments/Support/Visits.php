<?php

namespace App\Modules\Appointments\Support;

use App\Models\Business;
use App\Models\Operation;
use App\Modules\Appointments\Models\Appointment;
use App\Modules\Appointments\Models\AppointmentLine;
use App\Modules\Operations\Support\Operations;
use App\Modules\Operations\Support\StatusFlow;
use App\Modules\Parties\Models\Party;
use App\Modules\Parties\Support\PartyRoles;
use App\Modules\SalonServices\Models\SalonService;
use App\Modules\SalonServices\Models\SalonStaff;
use App\Modules\SalonServices\Support\SalonSettings;
use App\Modules\SalonServices\Support\Services;
use App\Modules\SalonServices\Support\Staff;
use App\Support\Audit\Audit;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M42.02 The only writer of appointments and appointment_lines: booking
 * before, the queue of who walks in, changes, and the steps came, in the
 * chair, done, did not come, called off.
 *
 *  - Nobody and no chair is promised twice: a time is looked for while the
 *    business and the day are locked (DayPlan), and the database refuses two
 *    promised times of one person that lie over each other.
 *  - What really happens is never refused because of a plan: who sits down
 *    sits down, also earlier, later or with somebody else.
 *  - Locks: business (bookings and changes), the day, the visit.
 *
 * Added by hand (batch 26).
 */
final class Visits
{
    // ------------------------------------------------------------ for other parts

    /** What the bill of a visit begins with. @return list<array{service_id: string, staff_id: ?string, price_paisa: ?int, line_id: string}> */
    public static function toBill(Appointment $visit): array
    {
        return $visit->lines()->get()->map(fn (AppointmentLine $l) => ['service_id' => (string) $l->service_id, 'staff_id' => $l->staff_id, 'price_paisa' => $l->price_paisa, 'line_id' => (string) $l->getKey()])->all();
    }

    /**
     * The bill is written; the visit is done, if nobody said so yet. Inside the transaction of the bill.
     *
     * @throws AppointmentException billed, not_to_bill
     */
    public static function billed(Appointment $visit, string $salonBillId): void
    {
        DB::transaction(function () use ($visit, $salonBillId) {
            $row = self::locked($visit);

            if ($row->salon_bill_id === $salonBillId) {
                return;
            }

            if ($row->isBilled()) {
                throw new AppointmentException('billed');
            }

            if (in_array($row->state, [Appointment::NO_SHOW, Appointment::CANCELLED], true) || $row->dayText() > VisitWords::today()) {
                throw new AppointmentException('not_to_bill', ['state' => VisitWords::state($row->state)]);
            }

            $row->state !== Appointment::COMPLETED && self::finish($row);
            $row->forceFill(['salon_bill_id' => $salonBillId, 'no_bill' => null])->save();
            $visit->setRawAttributes($row->getAttributes(), true);
        });
    }

    /** The bill was reversed: the visit waits for another one. */
    public static function unbilled(string $salonBillId): void
    {
        Appointment::query()->withoutGlobalScope('business')->where('salon_bill_id', $salonBillId)->update(['salon_bill_id' => null, 'updated_at' => now()]);
    }

    /** Visits of a customer, the latest first, with services and staff. @return Collection<int, Appointment> */
    public static function of(Business $business, string $partyId): Collection
    {
        return Str::isUuid($partyId) ? self::query($business)->where('party_id', $partyId)->orderByDesc('starts_at')->get() : new Collection;
    }

    /** With what a list shows, so it asks the database once. @return Builder<Appointment> */
    public static function query(Business $business): Builder
    {
        return Appointment::query()->withoutGlobalScope('business')->where('appointments.business_id', $business->getKey())->with(['operation', 'party', 'lines.service', 'lines.staff']);
    }

    // ------------------------------------------------------------------- writing

    /**
     * A time agreed before. The same form sent twice gives the first visit back. With weeks and times it is made again
     * every so many weeks; a day on which that time is not free is left out and told.
     *
     * @param  array<string, mixed>  $data  day, time ("10:30"), lines (list of service_id, staff_id or null), outside (also outside the hours of work),
     *                                      party_id or name and mobile, same_person, note, key, weeks, times
     * @return array{visit: Appointment, more: list<Appointment>, left_out: list<string>}
     *
     * @throws AppointmentException
     */
    public static function book(Business $business, array $data, ?string $userId): array
    {
        $key = self::key($data['key'] ?? null);

        return self::guarded(fn () => DB::transaction(function () use ($business, $data, $userId, $key) {
            self::lock($business);

            if (($before = self::before($business, $key)) !== null) {
                return ['visit' => $before, 'more' => $before->repeat_id === null ? [] : self::query($business)->where('repeat_id', $before->repeat_id)->whereKeyNot($before->getKey())->orderBy('day')->get()->all(), 'left_out' => []];
            }

            $wishes = self::wishes($business, $data['lines']);
            $party = self::customer($business, $data);
            $who = ['party_id' => $party->getKey(), 'customer_name' => $party->name, 'mobile' => $party->mobile, 'note' => self::text($data['note'] ?? null), 'created_by' => $userId, 'kind' => Appointment::BOOKING];
            $day = (string) $data['day'];
            self::dayAllowed($business, $day);
            self::notOver($day, (string) $data['time']);
            $chain = self::place($business, $day, (string) $data['time'], $wishes, (bool) ($data['outside'] ?? false));
            [$weeks, $times] = [(int) ($data['weeks'] ?? 0), min((int) ($data['times'] ?? 1), VisitWords::limit('repeat_max'))];
            $repeat = $weeks > 0 && $weeks <= VisitWords::limit('weeks_max') && $times > 1 ? (string) Str::uuid7() : null;
            $visit = self::write($business, $day, $wishes, $chain, $who + ['form_key' => $key, 'repeat_id' => $repeat], $userId);
            $out = ['visit' => $visit, 'more' => [], 'left_out' => []];

            for ($i = 1; $repeat !== null && $i < $times; $i++) {
                $next = CarbonImmutable::parse($day)->addWeeks($weeks * $i)->toDateString();
                self::lockDay($business, $next);
                $chain = DayPlan::of($business, $next)->chain($wishes, DayPlan::at($next, (string) $data['time']), (bool) ($data['outside'] ?? false));
                $chain === null ? $out['left_out'][] = $next : $out['more'][] = self::write($business, $next, $wishes, $chain, $who + ['repeat_id' => $repeat], $userId);
            }

            return $out;
        }));
    }

    /**
     * Somebody is here without a time: the next serial number, and a place at the first gap. Name and mobile only on wish.
     *
     * @param  array<string, mixed>  $data  lines, party_id or name or mobile, same_person, note, key
     *
     * @throws AppointmentException
     */
    public static function walkIn(Business $business, array $data, ?string $userId): Appointment
    {
        $key = self::key($data['key'] ?? null);

        return self::guarded(fn () => DB::transaction(function () use ($business, $data, $userId, $key) {
            self::lock($business);

            if (($before = self::before($business, $key)) !== null) {
                return $before;
            }

            $day = VisitWords::today();
            self::lockDay($business, $day);
            $wishes = self::wishes($business, $data['lines']);
            $party = filled($data['party_id'] ?? null) || filled($data['mobile'] ?? null) ? self::customer($business, $data) : null;
            $plan = DayPlan::of($business, $day);
            $now = CarbonImmutable::now()->startOfMinute()->getTimestamp();
            $chain = $plan->soonest($wishes, $now) ?? $plan->soonest($wishes, $now, true) ?? self::refuse($plan, $wishes, $now, true);

            return self::write($business, $day, $wishes, $chain, [
                'party_id' => $party?->getKey(), 'customer_name' => $party?->name ?? self::text($data['name'] ?? null, 100), 'mobile' => $party?->mobile, 'note' => self::text($data['note'] ?? null), 'created_by' => $userId,
                'kind' => Appointment::WALK_IN, 'form_key' => $key, 'serial' => self::nextSerial($business, $day), 'came_at' => now(),
            ], $userId);
        }));
    }

    /**
     * Another time, other services or staff, another note. A visit that is planned is looked for a time again; for
     * somebody who is here only the services, the staff and the note change.
     *
     * @param  array<string, mixed>  $data  as book(), without key, weeks and times
     *
     * @throws AppointmentException
     */
    public static function change(Appointment $visit, array $data): Appointment
    {
        return self::guarded(fn () => DB::transaction(function () use ($visit, $data) {
            $business = Business::query()->findOrFail($visit->business_id);
            self::lock($business);
            $row = self::locked($visit);
            $planned = $row->state === Appointment::PLANNED;

            if (! $row->isOpen()) {
                throw new AppointmentException('state', ['state' => VisitWords::state($row->state)]);
            }

            $row->load('lines.service');
            $day = $planned ? (string) $data['day'] : $row->dayText();
            collect([$row->dayText(), $day])->unique()->sort()->each(fn (string $d) => self::lockDay($business, $d));
            $wishes = self::wishes($business, $data['lines'], $row);
            $moved = $planned && ($day !== $row->dayText() || (string) $data['time'] !== VisitWords::clock($row->starts_at));

            if ($moved) {
                self::dayAllowed($business, $day);
                self::notOver($day, (string) $data['time']);
            }

            $before = ['day' => $row->dayText(), 'time' => VisitWords::clock($row->starts_at), 'services' => VisitWords::lines($row->load('lines.staff'))];

            if ($planned) {
                // The time it has may be outside the hours of work by now; only a new one is asked about.
                $chain = self::place($business, $day, (string) $data['time'], $wishes, (bool) ($data['outside'] ?? false) || ! $moved, (string) $row->getKey());
            } else {
                $from = $row->state === Appointment::ACTIVE ? $row->began_at->getTimestamp() : max($row->starts_at->getTimestamp(), CarbonImmutable::now()->startOfMinute()->getTimestamp());
                $chain = self::anyhow($business, $row, $wishes, $from);
            }

            if ($planned && (filled($data['party_id'] ?? null) || filled($data['mobile'] ?? null))) {
                $party = self::customer($business, $data);
                $row->forceFill(['party_id' => $party->getKey(), 'customer_name' => $party->name, 'mobile' => $party->mobile]);
            } elseif ($row->party_id === null && array_key_exists('name', $data)) {
                $row->forceFill(['customer_name' => self::text($data['name'], 100)]);
            }

            $row->forceFill(['note' => self::text($data['note'] ?? null), 'day' => $day] + ($moved ? ['booked_at' => self::utc($chain[0]['from'])] : []));
            self::lines($row, $wishes, $chain);
            $row->operation->forceFill(['title' => self::title($row), 'party_id' => $row->party_id] + ($planned ? ['planned_start_on' => $day, 'planned_end_on' => $day, 'starts_on' => $day] : []))->save();
            $row->load(['lines.service', 'lines.staff']);
            $changes = Audit::compare($before, ['day' => $row->dayText(), 'time' => VisitWords::clock($row->starts_at), 'services' => VisitWords::lines($row)]);

            if ($changes !== []) {
                Audit::record('service.salon.appointment.updated', $row->operation, summary: __('appointments.audit.changed', ['code' => $row->code()], 'bn'), changes: $changes, business: $business);
            }

            return $row;
        }));
    }

    // --------------------------------------------------------------------- steps

    /** The person is here and gets the next number of the day. @throws AppointmentException */
    public static function came(Appointment $visit): Appointment
    {
        return self::step($visit, function (Appointment $row, Business $business) {
            self::from($row, Appointment::PLANNED, Appointment::NO_SHOW);
            self::onItsDay($row);
            self::move($row, Appointment::WAITING);
            self::hold($row, false);
            $row->forceFill(['came_at' => $row->came_at ?? now(), 'serial' => $row->serial ?? self::nextSerial($business, $row->dayText())])->save();
        });
    }

    /**
     * The work begins now. Without staff it is done by whom the plan has now.
     *
     * @param  array<string, string>  $staff  line id => staff id
     *
     * @throws AppointmentException
     */
    public static function start(Appointment $visit, array $staff = []): Appointment
    {
        return self::step($visit, function (Appointment $row, Business $business) use ($staff) {
            self::from($row, Appointment::PLANNED, Appointment::WAITING);
            self::onItsDay($row);
            $row->load('lines.service');
            $plan = DayPlan::of($business, $row->dayText());
            $turn = $plan->turns[(string) $row->getKey()]['staff'] ?? [];
            $now = CarbonImmutable::now()->startOfMinute();
            self::move($row, Appointment::ACTIVE);
            $row->forceFill(['began_at' => $now, 'came_at' => $row->came_at ?? now(), 'serial' => $row->serial ?? self::nextSerial($business, $row->dayText()), 'starts_at' => $now]);
            $at = $now;

            foreach ($row->lines as $i => $line) {
                $id = $staff[(string) $line->getKey()] ?? ($line->any_staff ? ($turn[$i] ?? $line->staff_id) : $line->staff_id);

                if ($id !== null && ! isset($plan->staff[$id]) && $id !== $line->staff_id) {
                    throw new AppointmentException('staff', [], 'staff');
                }

                $end = $at->addMinutes($line->minutes);
                $line->forceFill(['staff_id' => $id, 'starts_at' => $at, 'ends_at' => $end, 'held' => false])->save();
                $at = $end;
            }

            $row->forceFill(['ends_at' => $at])->save();
        });
    }

    /** Done; also for somebody of whom nobody wrote that the work began. @throws AppointmentException */
    public static function done(Appointment $visit): Appointment
    {
        return self::step($visit, function (Appointment $row) {
            if ($row->dayText() > VisitWords::today()) {
                throw new AppointmentException('not_today', ['day' => Display::date($row->day)]);
            }

            self::finish($row);
        });
    }

    /** Nobody came. @throws AppointmentException */
    public static function noShow(Appointment $visit): Appointment
    {
        return self::step($visit, function (Appointment $row) {
            if ($row->starts_at->isFuture()) {
                throw new AppointmentException('too_early', ['time' => VisitWords::time($row->starts_at)]);
            }

            self::move($row, Appointment::NO_SHOW);
            self::hold($row, false);
        });
    }

    /** Called off by the customer or the salon, or written by mistake. @throws AppointmentException */
    public static function cancel(Appointment $visit, string $by): Appointment
    {
        return self::step($visit, function (Appointment $row) use ($by) {
            if (! in_array($by, Appointment::CANCELLED_BY, true)) {
                throw new AppointmentException('cancelled_by', [], 'by');
            }

            self::move($row, Appointment::CANCELLED, __('appointments.cancelled_by.'.$by, [], 'bn'));
            self::hold($row, false);
            $row->forceFill(['cancelled_by' => $by])->save();
        });
    }

    /** One step back, after a wrong press. @throws AppointmentException */
    public static function back(Appointment $visit): Appointment
    {
        return self::step($visit, function (Appointment $row, Business $business) {
            $to = self::backTo($row) ?? throw new AppointmentException('state', ['state' => VisitWords::state($row->state)]);

            if ($to === Appointment::PLANNED) {
                // The time that was promised; when somebody else got it by now, the database says so.
                $wishes = $row->load('lines.service')->lines->map(fn (AppointmentLine $l) => ['service' => $l->service, 'minutes' => $l->minutes, 'staff' => $l->staff_id, 'any' => $l->any_staff, 'price' => $l->price_paisa])->all();
                $chain = [];
                $from = $row->booked_at->getTimestamp();

                foreach ($wishes as $wish) {
                    $chain[] = ['staff' => $wish['staff'], 'from' => $from, 'to' => $from += $wish['minutes'] * 60];
                }

                self::move($row, $to);
                self::lines($row, $wishes, $chain);
                $row->forceFill(['came_at' => null])->save();

                return;
            }

            self::move($row, $to);
            $to === Appointment::WAITING && $row->forceFill(['began_at' => null, 'came_at' => $row->came_at ?? now(), 'serial' => $row->serial ?? self::nextSerial($business, $row->dayText())])->save();
            $to === Appointment::ACTIVE && $row->forceFill(['done_at' => null])->save();
        });
    }

    /** Where one step back leads, or null. */
    public static function backTo(Appointment $visit): ?string
    {
        $today = $visit->dayText() === VisitWords::today();

        return match (true) {
            ! $today => null,
            $visit->state === Appointment::WAITING && $visit->booked_at !== null => Appointment::PLANNED,
            $visit->state === Appointment::ACTIVE, $visit->state === Appointment::NO_SHOW => Appointment::WAITING,
            $visit->state === Appointment::COMPLETED && ! $visit->isBilled() && $visit->began_at !== null => Appointment::ACTIVE,
            default => null,
        };
    }

    /** Done, and no bill is needed: a second look, a gift. @throws AppointmentException */
    public static function noBill(Appointment $visit, ?string $why): Appointment
    {
        return self::step($visit, function (Appointment $row, Business $business) use ($why) {
            if ($row->state !== Appointment::COMPLETED || $row->isBilled()) {
                throw new AppointmentException($row->isBilled() ? 'billed' : 'state', ['state' => VisitWords::state($row->state)]);
            }

            $why = self::text($why, 120);
            $row->forceFill(['no_bill' => $why])->save();
            Audit::record('service.salon.appointment.no_bill', $row->operation, summary: __($why === null ? 'appointments.audit.bill_after_all' : 'appointments.audit.no_bill', ['code' => $row->code()], 'bn'), meta: array_filter(['reason' => $why]), business: $business);
        });
    }

    // ------------------------------------------------------------------- insides

    /** @param \Closure(Appointment, Business): void $do */
    private static function step(Appointment $visit, \Closure $do): Appointment
    {
        return self::guarded(fn () => DB::transaction(function () use ($visit, $do) {
            $business = Business::query()->findOrFail($visit->business_id);
            self::lockDay($business, $visit->dayText());
            $row = self::locked($visit);

            if ($row->dayText() !== $visit->dayText()) {
                throw new AppointmentException('changed');
            }

            $do($row, $business);

            return $row;
        }));
    }

    /** The list of the operation knows ways back too; a step goes only forward. @throws AppointmentException state */
    private static function from(Appointment $row, string ...$states): void
    {
        if (! in_array($row->state, $states, true)) {
            throw new AppointmentException('state', ['state' => VisitWords::state($row->state)]);
        }
    }

    /** From any open state to done, by the steps in between. */
    private static function finish(Appointment $row): void
    {
        self::from($row, ...Appointment::OPEN);
        $past = $row->dayText() < VisitWords::today();

        if ($row->state !== Appointment::ACTIVE) {
            self::move($row, Appointment::ACTIVE);
        }

        self::move($row, Appointment::COMPLETED);
        self::hold($row, false);
        // Written on a later day: nobody knows the time, so the planned end stands.
        $row->forceFill(['done_at' => $past ? $row->ends_at : now()])->save();
    }

    /** The operation takes the step (its own list says which are allowed) and the visit says the same. */
    private static function move(Appointment $row, string $to, ?string $reason = null): void
    {
        if (! StatusFlow::for('operation', Operation::APPOINTMENT)->allows($row->state, $to)) {
            throw new AppointmentException('state', ['state' => VisitWords::state($row->state)]);
        }

        Operations::transition($row->operation, $to, min($row->dayText(), VisitWords::today()), $reason, true);
        $row->forceFill(['state' => $to])->save();
    }

    private static function hold(Appointment $row, bool $on): void
    {
        AppointmentLine::query()->withoutGlobalScope('business')->where('appointment_id', $row->getKey())->update(['held' => $on, 'updated_at' => now()]);
    }

    /**
     * @param  list<array<string, mixed>>  $wishes
     * @param  list<array{staff: ?string, from: int, to: int}>  $chain
     * @param  array<string, mixed>  $more
     */
    private static function write(Business $business, string $day, array $wishes, array $chain, array $more, ?string $userId): Appointment
    {
        $row = new Appointment;
        $row->forceFill($more + ['business_id' => $business->getKey(), 'day' => $day, 'state' => Appointment::PLANNED]);
        $operation = Operations::create($business, Operation::APPOINTMENT, ['title' => self::title($row), 'planned_start_on' => $day, 'planned_end_on' => $day, 'party_id' => $row->party_id], $userId);
        $row->forceFill(['id' => $operation->getKey(), 'operation_id' => $operation->getKey()])->setRelation('operation', $operation);

        if ($row->isBooking()) {
            $row->forceFill(['booked_at' => self::utc($chain[0]['from'])]);
        } else {
            Operations::transition($operation, Appointment::WAITING, $day, null, true);
            $row->forceFill(['state' => Appointment::WAITING]);
        }

        self::lines($row, $wishes, $chain);
        Audit::record('service.salon.appointment.created', $operation, summary: __('appointments.audit.'.$row->kind, ['code' => $operation->code, 'day' => Display::date(CarbonImmutable::parse($day)), 'time' => VisitWords::clock($row->starts_at)], 'bn'), business: $business);

        return $row->load(['lines.service', 'lines.staff']);
    }

    /** The lines new, one after the other, and the visit's beginning and end. */
    private static function lines(Appointment $row, array $wishes, array $chain): void
    {
        $row->forceFill(['starts_at' => self::utc($chain[0]['from']), 'ends_at' => self::utc($chain[count($chain) - 1]['to']), 'outside' => array_filter(array_column($chain, 'out')) !== []])->save();
        AppointmentLine::query()->withoutGlobalScope('business')->where('appointment_id', $row->getKey())->delete();

        foreach ($wishes as $i => $wish) {
            $line = new AppointmentLine;
            $line->forceFill([
                'appointment_id' => $row->getKey(), 'business_id' => $row->business_id, 'position' => $i, 'service_id' => $wish['service']->getKey(), 'staff_id' => $chain[$i]['staff'],
                'any_staff' => $wish['any'], 'starts_at' => self::utc($chain[$i]['from']), 'ends_at' => self::utc($chain[$i]['to']), 'minutes' => $wish['minutes'], 'price_paisa' => $wish['price'], 'held' => $row->state === Appointment::PLANNED,
            ])->save();
        }

        $row->unsetRelation('lines');
    }

    /**
     * Services and wishes for staff, checked. What a visit has already keeps its price and its minutes.
     *
     * @param  list<array{service_id: string, staff_id: ?string}>  $given
     * @return list<array{service: SalonService, minutes: int, staff: ?string, prefer: ?string, any: bool, price: ?int}>
     *
     * @throws AppointmentException no_service, too_many, service, staff, cannot
     */
    private static function wishes(Business $business, array $given, ?Appointment $had = null): array
    {
        if ($given === [] || count($given) > VisitWords::limit('lines_max')) {
            throw new AppointmentException($given === [] ? 'no_service' : 'too_many', ['most' => Display::number(VisitWords::limit('lines_max'))], 'lines');
        }

        $services = Services::active($business)->keyBy(fn (SalonService $s) => (string) $s->getKey());
        $people = Staff::active($business)->keyBy(fn (SalonStaff $s) => (string) $s->getKey());
        $old = $had?->lines->all() ?? [];
        $out = [];

        foreach (array_values($given) as $one) {
            $at = array_key_first(array_filter($old, fn (AppointmentLine $l) => (string) $l->service_id === (string) $one['service_id']));
            $line = $at === null ? null : $old[$at];
            unset($old[$at]);
            $service = $services[(string) $one['service_id']] ?? $line?->service ?? throw new AppointmentException('service', [], 'lines');
            $staff = filled($one['staff_id'] ?? null) ? (string) $one['staff_id'] : null;

            if ($staff !== null && $staff !== $line?->staff_id) {
                $person = $people[$staff] ?? throw new AppointmentException('staff', [], 'lines');
                Staff::can($person, $service) || throw new AppointmentException('cannot', ['staff' => $person->name, 'service' => $service->label()], 'lines');
            }

            // Somebody who is in the chair stays with the same person, also when anybody was fine.
            $out[] = ['service' => $service, 'minutes' => (int) ($line?->minutes ?? $service->minutes), 'staff' => $staff ?? ($had?->state === Appointment::ACTIVE ? $line?->staff_id : null), 'prefer' => $line?->staff_id, 'any' => $staff === null, 'price' => $line !== null ? $line->price_paisa : $service->price_paisa];
        }

        return $out;
    }

    /** The promised time, or words of what is in the way and what is free near it. @throws AppointmentException */
    private static function place(Business $business, string $day, string $time, array $wishes, bool $outside, ?string $exceptId = null): array
    {
        self::lockDay($business, $day);
        $plan = DayPlan::of($business, $day, $exceptId);
        $from = DayPlan::at($day, $time);

        return $plan->chain($wishes, $from, $outside) ?? self::refuse($plan, $wishes, $from, $outside);
    }

    /** @throws AppointmentException */
    private static function refuse(DayPlan $plan, array $wishes, int $from, bool $outside): never
    {
        [$reason, $values] = $plan->why($wishes, $from, $outside);
        $near = collect($plan->starts($wishes))->sortBy(fn (int $t) => abs($t - $from))->take(VisitWords::limit('near'))->sort()->map(fn (int $t) => VisitWords::time($t));

        throw new AppointmentException($reason, $values + ['near' => $near->isEmpty() ? (string) __('appointments.errors.near_none') : (string) __('appointments.errors.near', ['times' => $near->implode(', ')])], 'time');
    }

    /** For somebody who is here: with whom was asked for, whatever the plan says; anybody = who is free first. */
    private static function anyhow(Business $business, Appointment $row, array $wishes, int $from): array
    {
        $plan = DayPlan::of($business, $row->dayText(), (string) $row->getKey());

        if ($row->state === Appointment::WAITING && ($chain = $plan->soonest($wishes, $from) ?? $plan->soonest($wishes, $from, true)) !== null) {
            return $chain;
        }

        $out = [];

        foreach ($wishes as $wish) {
            $to = $from + $wish['minutes'] * 60;
            $chain = $plan->chain([$wish], $from, true) ?? $plan->soonest([$wish], $from, true) ?? [['staff' => isset($plan->staff[$wish['staff']]) ? $wish['staff'] : null]];
            $out[] = ['staff' => $wish['staff'] !== null && isset($plan->staff[$wish['staff']]) ? $wish['staff'] : $chain[0]['staff'], 'from' => $from, 'to' => $to];
            $from = $to;
        }

        return $out;
    }

    /**
     * The customer: one picked, one with this mobile, or a new one with the role customer. A mobile that stands under
     * another name is asked about once.
     *
     * @throws AppointmentException customer, same_person
     */
    private static function customer(Business $business, array $data): Party
    {
        $parties = Party::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('status', Party::ACTIVE);

        if (filled($data['party_id'] ?? null)) {
            $party = (Str::isUuid($data['party_id']) ? $parties->find($data['party_id']) : null) ?? throw new AppointmentException('customer', [], 'party_id');
        } else {
            [$name, $mobile] = [self::text($data['name'] ?? null, 100), $data['mobile'] ?? null];
            $party = blank($mobile) ? throw new AppointmentException('customer', [], 'mobile') : $parties->where('mobile', $mobile)->first();

            if ($party !== null && $name !== null && ! ($data['same_person'] ?? false) && self::flat($party->name) !== self::flat($name)) {
                throw new AppointmentException('same_person', ['name' => $party->name], 'same_person');
            }

            if ($party === null) {
                $party = new Party(['name' => $name ?? throw new AppointmentException('name', [], 'name'), 'mobile' => $mobile]);
                $party->forceFill(['business_id' => $business->getKey()])->save();
                Audit::record('core.party.party.created', $party, summary: __('appointments.audit.party', ['name' => $party->name], 'bn'), meta: ['roles' => ['customer']], business: $business);
            }
        }

        PartyRoles::open($party, 'customer');

        return $party;
    }

    /** Today or later, and not further than the salon books ahead. */
    private static function dayAllowed(Business $business, string $day): void
    {
        $ahead = (int) SalonSettings::of($business)['ahead_days'];

        if ($day < VisitWords::today()) {
            throw new AppointmentException('past', [], 'day');
        }

        if ($day > CarbonImmutable::now('Asia/Dhaka')->addDays($ahead)->toDateString()) {
            throw new AppointmentException('far', ['days' => Display::number($ahead)], 'day');
        }
    }

    /** Not a time of today that is over: often 3 is typed for 15. */
    private static function notOver(string $day, string $time): void
    {
        if (DayPlan::at($day, $time) < CarbonImmutable::now()->subMinutes(5)->getTimestamp()) {
            throw new AppointmentException('time_over', ['time' => Display::digits($time)], 'time');
        }
    }

    private static function onItsDay(Appointment $row): void
    {
        if ($row->dayText() !== VisitWords::today()) {
            throw new AppointmentException('not_today', ['day' => Display::date($row->day)]);
        }
    }

    private static function nextSerial(Business $business, string $day): int
    {
        return 1 + (int) Appointment::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('day', $day)->max('serial');
    }

    private static function before(Business $business, string $key): ?Appointment
    {
        return self::query($business)->where('form_key', $key)->first();
    }

    private static function locked(Appointment $visit): Appointment
    {
        return Appointment::query()->withoutGlobalScope('business')->whereKey($visit->getKey())->lockForUpdate()->firstOrFail()->load('operation');
    }

    private static function lock(Business $business): void
    {
        Business::query()->whereKey($business->getKey())->lockForUpdate()->first();
    }

    private static function lockDay(Business $business, string $day): void
    {
        DB::select('SELECT pg_advisory_xact_lock(hashtext(?))', ['appointments.'.$business->getKey().'.'.$day]);
    }

    /** The database has the last word on two promised times: then in the same words as the plan. */
    private static function guarded(\Closure $do): mixed
    {
        try {
            $done = $do();
            $row = is_array($done) ? $done['visit'] : $done;
            DB::afterCommit(fn () => DayBoard::forgetClashes((string) $row->business_id));

            return $done;
        } catch (QueryException $e) {
            throw str_contains($e->getMessage(), 'appointment_lines_no_double') ? new AppointmentException('taken_now', [], 'time') : $e;
        }
    }

    private static function title(Appointment $row): string
    {
        return mb_substr(filled($row->customer_name) ? (string) $row->customer_name : __('appointments.serial_name', ['n' => (string) $row->serial], 'bn'), 0, 120);
    }

    private static function utc(int $at): CarbonImmutable
    {
        return CarbonImmutable::createFromTimestamp($at, 'UTC');
    }

    private static function text(mixed $value, int $max = 250): ?string
    {
        $value = trim((string) $value);

        return $value === '' ? null : mb_substr($value, 0, $max);
    }

    private static function flat(string $name): string
    {
        return mb_strtolower((string) preg_replace('/[\s.\-]+/u', '', $name));
    }

    /** @throws AppointmentException form */
    private static function key(mixed $key): string
    {
        return is_string($key) && Str::isUuid($key) ? strtolower($key) : throw new AppointmentException('form');
    }
}
