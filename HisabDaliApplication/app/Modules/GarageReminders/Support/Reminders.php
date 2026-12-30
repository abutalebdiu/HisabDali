<?php

namespace App\Modules\GarageReminders\Support;

use App\Models\Business;
use App\Models\Schedule;
use App\Models\ScheduleOccurrence;
use App\Modules\CarePlans\Support\CareWords;
use App\Modules\GarageBills\Models\GarageBill;
use App\Modules\GarageJobs\Models\GarageJob;
use App\Modules\GarageReminders\Models\GarageReminder;
use App\Modules\GarageVehicles\Models\GarageVehicle;
use App\Modules\GarageVehicles\Support\Vehicles;
use App\Modules\Operations\Support\ScheduleEngine;
use App\Support\Audit\Audit;
use App\Support\Display;
use App\Support\FieldRules;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * M84.05 The next service of customers' vehicles. The only writer of
 * garage_reminders.
 *
 *  - What for, on a day (or in so many days) and/or at so many km (or after so
 *    many more): typed by a person, nothing proposed.
 *  - With km the day is worked out from the readings (Meters::likely): a
 *    guess, worked out anew every night; without readings there is none.
 *  - The first of the two days (look_on) is a schedule garage_service (M41.03),
 *    the way of VetVaccines\Support\Vaccines: closed when it is done or called
 *    off, resting while the vehicle is away.
 *  - Lock order: the vehicle, then its rows.
 *
 * For the bill page (GarageBills): @include('garage_reminders::partials.bill',
 * ['job' => $job]) shows reminder[rows][n][work|days|on|km] and
 * reminder[done][]; the FormRequest takes rules() and numericFields(), and in
 * its transaction the bill calls fromBill($bill, $validated, $userId). Taken
 * back: billGone (called by GarageWarranties\Support\Cover::billGone). Added
 * by hand (batch 47).
 */
final class Reminders
{
    public const TYPE = 'garage_service';

    /** Next services at one bill. */
    public const ROWS = 3;

    // ---------------------------------------------------------------- the form

    /** @return array<string, list<mixed>> */
    public static function rules(): array
    {
        $rules = ['reminder' => ['nullable', 'array'], 'reminder.rows' => ['nullable', 'array', 'max:'.self::ROWS], 'reminder.rows.*' => ['nullable', 'array'], 'reminder.done' => ['nullable', 'array', 'max:50'], 'reminder.done.*' => ['uuid']];

        foreach (self::rowRules() as $field => $list) {
            $rules['reminder.rows.*.'.$field] = $list;
        }

        return $rules;
    }

    /** One row: what for, in so many days or on a day, after so many km. @return array<string, list<mixed>> */
    public static function rowRules(): array
    {
        return ['work' => ['nullable', ...FieldRules::shortText(120)], 'days' => ['nullable', ...FieldRules::count(1, 3650)], 'on' => ['nullable', ...FieldRules::planDate(), 'after:'.self::today(), 'before_or_equal:'.CareWords::after(self::today(), 3650, 'day')], 'km' => ['nullable', ...FieldRules::count(1, 1000000)]];
    }

    /** @return list<string> */
    public static function numericFields(): array
    {
        return ['reminder.rows.*.days', 'reminder.rows.*.km'];
    }

    /** @return array<string, string> */
    public static function attributes(): array
    {
        return collect(['work', 'days', 'on', 'km'])->mapWithKeys(fn (string $f) => ['reminder.rows.*.'.$f => (string) __('garage_reminders.fields.'.$f)])->all();
    }

    // ------------------------------------------------------------- writing

    /**
     * A new one, or one that waits changed. The same form again gives the first one.
     *
     * @param  array<string, mixed>  $data  work; days or on; km (after so many more) or at_km (what the meter says then); form_key
     *
     * @throws ReminderException work, when, no_meter, km_past, past, not_open
     */
    public static function write(GarageVehicle $vehicle, array $data, string $userId, ?GarageReminder $row = null, ?GarageBill $bill = null): GarageReminder
    {
        return DB::transaction(function () use ($vehicle, $data, $userId, $row, $bill) {
            $vehicle = Vehicles::lock($vehicle);
            $key = Str::isUuid($data['form_key'] ?? null) ? (string) $data['form_key'] : (string) Str::uuid();

            if ($row === null && ($again = self::query($vehicle->business_id)->where('form_key', $key)->first()) !== null) {
                return $again;
            }

            $row = $row === null ? new GarageReminder : self::query($vehicle->business_id)->lockForUpdate()->findOrFail($row->getKey());
            $row->exists && ! $row->isOpen() && throw new ReminderException('not_open');
            $work = trim((string) preg_replace('/\s+/u', ' ', (string) ($data['work'] ?? '')));
            $work !== '' || throw new ReminderException('work', 'work');
            $last = Meters::last([(string) $vehicle->getKey()])[(string) $vehicle->getKey()]['km'] ?? null;
            $on = filled($data['on'] ?? null) ? (string) $data['on'] : (filled($data['days'] ?? null) ? CareWords::after(self::today(), (int) $data['days'], 'day') : null);
            $km = filled($data['at_km'] ?? null) ? (int) $data['at_km'] : null;

            if ($km === null && filled($data['km'] ?? null)) {
                $last !== null || throw new ReminderException('no_meter', 'km');
                $km = $last + (int) $data['km'];
            }

            ($on !== null || $km !== null) || throw new ReminderException('when', 'days');
            $on !== null && $on <= self::today() && $on !== $row->due_on?->toDateString() && throw new ReminderException('past', 'on');
            $km !== null && $last !== null && $km <= $last && $km !== $row->due_km && throw new ReminderException('km_past', 'at_km', ['km' => Display::quantity($last)]);
            $new = ! $row->exists;
            $row->forceFill(['work' => mb_substr($work, 0, 120), 'due_on' => $on, 'due_km' => $km]);
            $new && $row->forceFill(['state' => GarageReminder::OPEN, 'business_id' => $vehicle->business_id, 'vehicle_id' => $vehicle->getKey(), 'job_id' => $bill?->job_id, 'bill_id' => $bill?->getKey(), 'form_key' => $key, 'created_by' => $userId]);
            $row->setRelation('vehicle', $vehicle);
            self::plan($row);
            // With a bill the bill itself is in the log.
            $bill === null && Audit::record('service.garage.reminder.'.($new ? 'created' : 'updated'), $vehicle, summary: (string) __('garage_reminders.audit.'.($new ? 'created' : 'updated'), ['name' => $vehicle->label(), 'work' => $row->work], 'bn'), business: (string) $vehicle->business_id);

            return $row;
        });
    }

    /**
     * At the bill, in its transaction: next services written, and those that a person ticked as done with this job closed.
     *
     * @param  array<string, mixed>  $data  rows, done; or the form with them as 'reminder'
     *
     * @throws ValidationException
     */
    public static function fromBill(GarageBill $bill, array $data, string $userId): void
    {
        $data = array_key_exists('reminder', $data) ? (array) $data['reminder'] : $data;
        $vehicle = Vehicles::lock($bill->job->vehicle);

        foreach (self::query($bill->business_id)->where('vehicle_id', $vehicle->getKey())->where('state', GarageReminder::OPEN)->whereIn('id', array_values(array_filter((array) ($data['done'] ?? []), Str::isUuid(...))))->orderBy('id')->lockForUpdate()->get() as $row) {
            $row->setRelation('vehicle', $vehicle)->forceFill(['state' => GarageReminder::DONE, 'done_on' => $bill->given_on->toDateString(), 'done_bill_id' => $bill->getKey()]);
            self::plan($row);
        }

        foreach (array_slice((array) ($data['rows'] ?? []), 0, self::ROWS, true) as $n => $one) {
            $one = array_filter((array) $one, filled(...));

            if ($one === []) {
                continue;
            }

            try {
                self::write($vehicle, array_intersect_key($one, array_flip(['work', 'days', 'on', 'km'])), $userId, null, $bill);
            } catch (ReminderException $e) {
                throw ValidationException::withMessages(['reminder.rows.'.$n.'.'.($e->field === 'at_km' ? 'km' : $e->field) => $e->userMessage()]);
            }
        }

        // The meter was read for this job: the other guesses of the vehicle with it.
        self::refresh($vehicle);
    }

    /** The bill was taken back: what it wrote goes while it waits, what it closed waits again. */
    public static function billGone(GarageBill $bill): void
    {
        if (! self::query($bill->business_id)->where(fn ($q) => $q->where('done_bill_id', $bill->getKey())->orWhere('bill_id', $bill->getKey()))->exists()) {
            return;
        }

        Vehicles::lock($bill->job->vehicle);

        foreach (self::query($bill->business_id)->where('done_bill_id', $bill->getKey())->where('state', GarageReminder::DONE)->with('vehicle')->orderBy('id')->lockForUpdate()->get() as $row) {
            $row->forceFill(['state' => GarageReminder::OPEN, 'done_on' => null, 'done_bill_id' => null]);
            self::plan($row);
        }

        foreach (self::query($bill->business_id)->where('bill_id', $bill->getKey())->where('state', GarageReminder::OPEN)->with('vehicle')->orderBy('id')->lockForUpdate()->get() as $row) {
            $row->forceFill(['state' => GarageReminder::DROPPED]);
            self::plan($row);
        }
    }

    /** It was done without a bill here, or he does not want it any more. @throws ReminderException not_open */
    public static function close(GarageReminder $row, string $state): void
    {
        in_array($state, [GarageReminder::DONE, GarageReminder::DROPPED], true) || throw new ReminderException('not_open');
        self::move($row, GarageReminder::OPEN, ['state' => $state, 'done_on' => $state === GarageReminder::DONE ? self::today() : null], $state);
    }

    /** Pressed by mistake: it waits again. Not one that a bill closed: that goes with the bill. @throws ReminderException not_open */
    public static function reopen(GarageReminder $row): void
    {
        ($row->state !== GarageReminder::OPEN && $row->done_bill_id === null) || throw new ReminderException('not_open');
        self::move($row, $row->state, ['state' => GarageReminder::OPEN, 'done_on' => null], 'reopened');
    }

    /** Every night, or for one vehicle whose meter was read: guesses anew, and days of vehicles that are away rest. @return int rows looked at */
    public static function refresh(?GarageVehicle $vehicle = null): int
    {
        $n = 0;
        GarageReminder::query()->withoutGlobalScope('business')->where('state', GarageReminder::OPEN)->when($vehicle !== null, fn ($q) => $q->where('vehicle_id', $vehicle->getKey()))
            ->with('vehicle')->chunkById(200, function (Collection $rows) use (&$n) {
                foreach ($rows as $one) {
                    try {
                        DB::transaction(function () use ($one) {
                            $row = GarageReminder::query()->withoutGlobalScope('business')->whereKey($one->getKey())->where('state', GarageReminder::OPEN)->lockForUpdate()->first();
                            $row !== null && self::plan($row->setRelation('vehicle', $one->vehicle));
                        });
                        $n++;
                    } catch (\Throwable $e) {
                        // One that fails does not hold up the others.
                        report($e);
                    }
                }
            });

        return $n;
    }

    /** Told by a person or by SMS (GarageSms). */
    public static function told(GarageReminder $row, bool $yes = true): void
    {
        GarageReminder::query()->withoutGlobalScope('business')->whereKey($row->getKey())->update(['told_at' => $yes ? now() : null, 'updated_at' => now()]);
    }

    // ------------------------------------------------------------- reading

    /** @return Builder<GarageReminder> */
    public static function query(Business|string $business): Builder
    {
        return GarageReminder::query()->withoutGlobalScope('business')->where('garage_reminders.business_id', $business instanceof Business ? $business->getKey() : $business);
    }

    /** Those that wait, of vehicles that come here. @return Builder<GarageReminder> */
    public static function waiting(Business|string $business): Builder
    {
        return self::query($business)->where('garage_reminders.state', GarageReminder::OPEN)->whereHas('vehicle', fn ($q) => $q->withoutGlobalScope('business')->where('state', GarageVehicle::ON));
    }

    /** Of one vehicle, the first to come on top. @return Collection<int, GarageReminder> */
    public static function ofVehicle(GarageVehicle $vehicle): Collection
    {
        return self::query($vehicle->business_id)->where('vehicle_id', $vehicle->getKey())->where('state', GarageReminder::OPEN)->orderByRaw('look_on is null')->orderBy('look_on')->orderBy('due_km')->orderBy('id')->get()->each(fn (GarageReminder $r) => $r->setRelation('vehicle', $vehicle))->toBase();
    }

    /** What was written with the bill of a job, for the paper of the customer. @return list<string> */
    public static function words(GarageJob $job): array
    {
        return self::query($job->business_id)->where('job_id', $job->getKey())->where('state', GarageReminder::OPEN)->orderByRaw('look_on is null')->orderBy('look_on')->orderBy('id')->get()->map(fn (GarageReminder $r) => $r->work.': '.$r->dueText())->values()->all();
    }

    /** @return array{over: int, today: int, week: int, month: int} week = today and the six days after it, month = today and the 29 after it */
    public static function counts(Business $business, ?string $today = null): array
    {
        $today ??= self::today();
        $row = self::waiting($business)->selectRaw('count(*) filter (where look_on < ?) as over, count(*) filter (where look_on = ?) as today, count(*) filter (where look_on between ? and ?) as week, count(*) filter (where look_on between ? and ?) as month',
            [$today, $today, $today, CareWords::after($today, 6, 'day'), $today, CareWords::after($today, 29, 'day')])->toBase()->first();

        return ['over' => (int) $row->over, 'today' => (int) $row->today, 'week' => (int) $row->week, 'month' => (int) $row->month];
    }

    public static function today(): string
    {
        return CarbonImmutable::now('Asia/Dhaka')->toDateString();
    }

    /** The owner deletes the account: words about vehicles in the closed garages go. */
    public static function forget(string $userId): void
    {
        $closed = DB::table('businesses')->where('owner_id', $userId)->where('status', 'closed')->select('id');
        DB::table('garage_reminders')->whereIn('business_id', $closed)->delete();
    }

    // --------------------------------------------------------------- inside

    /** @param array<string, mixed> $values */
    private static function move(GarageReminder $row, string $from, array $values, string $what): void
    {
        DB::transaction(function () use ($row, $from, $values, $what) {
            $vehicle = Vehicles::lock($row->vehicle);
            $now = self::query($row->business_id)->lockForUpdate()->findOrFail($row->getKey());
            $now->state === $from || throw new ReminderException('not_open');
            $now->setRelation('vehicle', $vehicle)->forceFill($values);
            self::plan($now);
            Audit::record('service.garage.reminder.'.$what, $vehicle, summary: (string) __('garage_reminders.audit.'.$what, ['name' => $vehicle->label(), 'work' => $now->work], 'bn'), business: (string) $row->business_id);
        });
    }

    /** The guess, the day to look at and the schedule in line with the row; saves it. Nobody's name is in the schedule: others see the calendar too. */
    private static function plan(GarageReminder $row): void
    {
        if ($row->isOpen()) {
            $row->likely_on = $row->due_km === null ? null : Meters::likely($row->vehicle, $row->due_km);
            $row->look_on = collect([$row->due_on?->toDateString(), $row->likely_on?->toDateString()])->filter()->min();
        }

        $row->save();
        $wanted = $row->isOpen() && $row->look_on !== null && $row->vehicle->state === GarageVehicle::ON;
        $schedule = $row->schedule_id === null ? null : Schedule::query()->withoutGlobalScope('business')->find($row->schedule_id);

        if ($schedule === null && ! $wanted) {
            return;
        }

        $done = $row->state === GarageReminder::DONE;
        $day = $row->look_on?->toDateString() ?? ($schedule?->starts_on instanceof \DateTimeInterface ? $schedule->starts_on->format('Y-m-d') : self::today());
        $schedule ??= new Schedule;
        $schedule->forceFill([
            'business_id' => $row->business_id, 'schedule_type' => self::TYPE, 'title' => mb_substr((string) __('garage_reminders.schedule', ['work' => $row->work], 'bn'), 0, 120), 'rule' => ['freq' => 'once'], 'starts_on' => $day,
            'remind_before_days' => 0, 'attributes' => ['garage_reminder_id' => (string) $row->getKey(), 'generate_from' => $day], 'status' => $wanted ? Schedule::ACTIVE : ($done ? Schedule::COMPLETED : Schedule::CANCELLED),
        ]);
        $schedule->exists || $schedule->created_by = $row->created_by;
        $schedule->save();
        $row->schedule_id === null && $row->forceFill(['schedule_id' => $schedule->getKey()])->save();
        $dates = fn () => DB::table('schedule_occurrences')->where('schedule_id', $schedule->getKey());
        $open = [ScheduleOccurrence::PENDING, ScheduleOccurrence::MISSED];

        if ($wanted) {
            $dates()->where('due_on', '!=', $day)->delete();
            $dates()->where('due_on', $day)->whereNotIn('status', $open)->update(['status' => ScheduleEngine::reopenStatus($day), 'done_on' => null, 'updated_at' => now()]);
            ScheduleEngine::generate($schedule);

            return;
        }

        $done
            ? $dates()->whereIn('status', $open)->update(['status' => ScheduleOccurrence::DONE, 'done_on' => $row->done_on->toDateString(), 'updated_at' => now()])
            : $dates()->whereIn('status', $open)->delete();
        ScheduleEngine::refreshNextDue($schedule);
    }
}
