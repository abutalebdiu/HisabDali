<?php

namespace App\Modules\GarageJobs\Support;

use App\Models\Business;
use App\Models\Operation;
use App\Modules\GarageBills\Models\GarageBill;
use App\Modules\GarageBills\Models\GarageOutsidePart;
use App\Modules\GarageBills\Support\JobMoney;
use App\Modules\GarageJobs\Models\GarageJob as J;
use App\Modules\GarageJobs\Models\GarageJobLine;
use App\Modules\GarageJobs\Models\GarageJobProblem;
use App\Modules\GarageVehicles\Models\GarageVehicle;
use App\Modules\GarageVehicles\Support\GarageVehicleException;
use App\Modules\GarageVehicles\Support\Vehicles;
use App\Modules\Operations\Support\Operations;
use App\Modules\TailorMeasures\Support\TailorException;
use App\Support\Audit\Audit;
use App\Support\BanglaInput;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M84.02 The only writer of garage_jobs when a vehicle is taken in, its facts
 * are changed, it is handed back and the card is called off. The steps are
 * Steps, the lines Lines, the yes Consents, the money GarageBills.
 *
 *  - The customer of the card is the owner of that day and stays with it.
 *  - Handing back needs the bill first, when there is anything to bill; what
 *    is still owed does not stop it (the page shows it).
 *  - Locks: the job before anything else of it; new cards of a business one
 *    at a time (the form, the running number).
 *
 * Added by hand (batch 47).
 */
final class Jobs
{
    // -------------------------------------------------------------- writing

    /**
     * A vehicle is taken in. The same form sent twice gives the first card back.
     *
     * @param  array<string, mixed>  $data  form_key; vehicle_id, or a new vehicle as Vehicles::write() takes it (with party_id, or owner_name and mobile); km, km_ok, fuel, inside, marks, taken_on, taken_time, promised_on, problems (list of words), works (list of ids of usual work), note, parent_id, free (only with parent_id: a person says it is under warranty)
     *
     * @throws GarageJobException|GarageVehicleException|TailorException form, vehicle, parent, problem, taken_on, promised_on, many_problems
     */
    public static function open(Business $business, array $data, string $userId): J
    {
        return DB::transaction(function () use ($business, $data, $userId) {
            $key = Str::isUuid($data['form_key'] ?? null) ? strtolower((string) $data['form_key']) : throw new GarageJobException('form');
            DB::select('select pg_advisory_xact_lock(hashtext(?))', ['garage.job:'.$business->getKey()]);

            if (($before = self::query($business)->where('form_key', $key)->first()) !== null) {
                return $before;
            }

            $parent = filled($data['parent_id'] ?? null) ? (self::find($business, (string) $data['parent_id']) ?? throw new GarageJobException('parent')) : null;

            if ($parent !== null && $parent->state !== J::DELIVERED) {
                throw new GarageJobException('parent');
            }

            $vehicle = match (true) {
                $parent !== null => $parent->vehicle,
                filled($data['vehicle_id'] ?? null) => Vehicles::find($business, (string) $data['vehicle_id']) ?? throw new GarageJobException('vehicle', [], 'vehicle_id'),
                // The meter is read for the job below, and the note is that of the card.
                default => Vehicles::write($business, ['km' => null, 'note' => null] + $data, $userId),
            };

            $problems = self::words((array) ($data['problems'] ?? []));
            $works = array_values(array_filter((array) ($data['works'] ?? []), fn ($id) => Str::isUuid($id)));

            if ($problems === [] && $works === []) {
                throw new GarageJobException('problem', [], 'problems.0');
            }
            if (count($problems) > ($most = (int) Settings::get('problems_max'))) {
                throw new GarageJobException('many_problems', ['n' => Display::number($most)], 'problems.0');
            }

            $taken = self::takenAt($data['taken_on'] ?? null, $data['taken_time'] ?? null);
            $day = $taken->toDateString();
            $facts = self::facts($data, $day);
            $row = new J;
            $row->forceFill($facts + [
                'business_id' => $business->getKey(), 'serial' => 1 + (int) self::query($business)->max('serial'), 'state' => J::PLANNED, 'step' => J::TAKEN, 'vehicle_id' => $vehicle->getKey(), 'party_id' => $vehicle->party_id,
                'parent_id' => $parent?->getKey(), 'free' => $parent !== null && (bool) ($data['free'] ?? false), 'km' => filled($data['km'] ?? null) ? (int) $data['km'] : null, 'taken_at' => $taken->utc(), 'form_key' => $key, 'created_by' => $userId,
            ]);
            // No number of the vehicle and no name in the title: the common lists show it to everybody.
            $operation = Operations::create($business, Operation::GARAGE_JOB, ['title' => __('garage_jobs.papers.operation', ['n' => $row->number('bn')], 'bn'), 'planned_start_on' => $day, 'planned_end_on' => $facts['promised_on'] ?? $day, 'party_id' => (string) $vehicle->party_id], $userId);
            $row->forceFill(['id' => $operation->getKey(), 'operation_id' => $operation->getKey()])->setRelation('operation', $operation)->setRelation('vehicle', $vehicle)->save();

            foreach ($problems as $i => $words) {
                (new GarageJobProblem)->forceFill(['job_id' => $row->getKey(), 'business_id' => $business->getKey(), 'position' => $i + 1, 'words' => $words])->save();
            }
            foreach ($works as $id) {
                Lines::add($row, ['kind' => GarageJobLine::LABOUR, 'work_id' => $id], $userId);
            }

            $row->km === null || Vehicles::read($vehicle, $day, $row->km, $userId, (bool) ($data['km_ok'] ?? false), (string) $row->getKey());
            GarageVehicle::query()->withoutGlobalScope('business')->whereKey($vehicle->getKey())->update(['state' => GarageVehicle::ON, 'updated_at' => now()]);
            Audit::record('service.garage.job.created', $operation, summary: __('garage_jobs.audit.created', ['code' => $operation->code], 'bn'), business: $business);

            return $row;
        });
    }

    /** The meter, what was left inside, the marks, the promised day, the note. @param array<string, mixed> $data km, km_ok, fuel, inside, marks, promised_on, note @throws GarageJobException|GarageVehicleException */
    public static function change(J $job, array $data, string $userId): J
    {
        return DB::transaction(function () use ($job, $data, $userId) {
            $row = self::lock($job);
            self::assertOpen($row);
            // What a person wrote about the vehicle is not in the change log, only that it was changed.
            $quiet = fn () => ['promised_on' => $row->promised_on?->toDateString(), 'km' => $row->km];
            $before = $quiet();
            $km = filled($data['km'] ?? null) ? (int) $data['km'] : null;
            $row->forceFill(self::facts($data, $row->takenOn(), $row->promised_on?->toDateString()) + ['km' => $km]);

            if ($row->isDirty()) {
                if ($row->isDirty('km')) {
                    $km === null ? Vehicles::unread((string) $row->getKey()) : Vehicles::read($row->vehicle, $row->takenOn(), $km, $userId, (bool) ($data['km_ok'] ?? false), (string) $row->getKey());
                }

                $row->save();
                $row->operation->forceFill(['planned_end_on' => $row->promised_on?->toDateString() ?? $row->takenOn()])->save();
                Audit::record('service.garage.job.updated', $row->operation, summary: __('garage_jobs.audit.updated', ['code' => $row->code()], 'bn'), changes: Audit::compare($before, $quiet()), business: $row->business_id);
            }

            return $job->setRawAttributes($row->getAttributes(), true);
        });
    }

    /** A person looked at it and says whether the work that came back is under warranty. @throws GarageJobException state, no_parent, billed */
    public static function warranty(J $job, bool $free, string $userId): J
    {
        return DB::transaction(function () use ($job, $free) {
            $row = self::lock($job);
            self::assertOpen($row);
            self::unbilled($row);
            $row->parent_id === null && throw new GarageJobException('no_parent');

            if ($row->free !== $free) {
                $row->forceFill(['free' => $free])->save();
                Audit::record('service.garage.job.warranty', $row->operation, summary: __('garage_jobs.audit.'.($free ? 'free' : 'not_free'), ['code' => $row->code()], 'bn'), business: $row->business_id);
            }

            return $job->setRawAttributes($row->getAttributes(), true);
        });
    }

    /**
     * The vehicle went home. Called by the bill (GarageBills) in its own transaction, or later from the page of the job.
     *
     * @throws GarageJobException not_ready, bill_first, given_on
     */
    public static function deliver(J $job, ?string $day, string $userId, ?string $takenBy = null): J
    {
        return DB::transaction(function () use ($job, $day, $userId, $takenBy) {
            $row = self::lock($job);

            if ($row->step === J::DELIVERED) {
                return $job->setRawAttributes($row->getAttributes(), true);
            }

            $day = filled($day) ? (string) $day : self::today();
            $row->step === J::READY || throw new GarageJobException('not_ready');

            if (self::needsBill($row)) {
                throw new GarageJobException('bill_first');
            }
            if ($day > self::today() || $day < $row->takenOn()) {
                throw new GarageJobException('given_on', [], 'given_on');
            }

            Steps::put($row, J::DELIVERED, $userId, ['delivered_on' => $day, 'taken_by' => self::text($takenBy, 60)]);
            Audit::record('service.garage.job.delivered', $row->operation, summary: __('garage_jobs.audit.delivered', ['code' => $row->code()], 'bn'), business: $row->business_id);

            return $job->setRawAttributes($row->getAttributes(), true);
        });
    }

    /** It is here again (the bill was taken back, or it was written by mistake): ready, as before. Nothing happens to one that was not handed back. */
    public static function undeliver(J $job, string $userId): J
    {
        return DB::transaction(function () use ($job) {
            $row = self::lock($job);

            if ($row->step === J::DELIVERED) {
                Steps::undo($row);
                Audit::record('service.garage.job.undelivered', $row->operation, summary: __('garage_jobs.audit.undelivered', ['code' => $row->code()], 'bn'), business: $row->business_id);
            }

            return $job->setRawAttributes($row->getAttributes(), true);
        });
    }

    /** Written by mistake: the card is called off. Its bill, its advance and what was bought for it have to be settled first. @throws GarageJobException state, reason, billed, advance, outside */
    public static function cancel(J $job, ?string $reason, string $userId): J
    {
        return DB::transaction(function () use ($job, $reason) {
            $row = self::lock($job);

            if ($row->state === J::CANCELLED) {
                return $job->setRawAttributes($row->getAttributes(), true);
            }

            self::assertOpen($row);
            self::unbilled($row);
            $reason = self::text($reason, 200);

            if ($reason === null || mb_strlen($reason) < 3) {
                throw new GarageJobException('reason', [], 'reason');
            }
            if (JobMoney::figures($row)['free'] > 0) {
                throw new GarageJobException('advance');
            }
            if (GarageOutsidePart::query()->withoutGlobalScope('business')->whereIn('job_line_id', GarageJobLine::query()->withoutGlobalScope('business')->where('job_id', $row->getKey())->select('id'))->where('state', GarageOutsidePart::STANDS)->exists()) {
                throw new GarageJobException('outside');
            }

            Operations::transition($row->operation, J::CANCELLED, null, $reason, true);
            $row->forceFill(['state' => J::CANCELLED, 'step' => J::CANCELLED, 'cancel_reason' => $reason, 'cancelled_at' => now()])->save();
            Vehicles::unread((string) $row->getKey());
            Audit::record('service.garage.job.cancelled', $row->operation, summary: __('garage_jobs.audit.cancelled', ['code' => $row->code()], 'bn'), meta: ['reason' => $reason], business: $row->business_id);

            return $job->setRawAttributes($row->getAttributes(), true);
        });
    }

    /** The job as it is now, for nobody else until the transaction ends. */
    public static function lock(J $job): J
    {
        return J::query()->withoutGlobalScope('business')->whereKey($job->getKey())->lockForUpdate()->firstOrFail()->load('operation');
    }

    /** @throws GarageJobException state */
    public static function assertOpen(J $row): void
    {
        $row->isOpen() || throw new GarageJobException('state', ['state' => __('garage_jobs.steps.'.$row->step)]);
    }

    /** @throws GarageJobException billed */
    public static function unbilled(J $row): void
    {
        JobMoney::standing($row) === null || throw new GarageJobException('billed');
    }

    /** Something stands on the card that no bill has yet: work, or a part that has to leave the stock. */
    public static function needsBill(J $job): bool
    {
        return Lines::of($job)->contains(fn (GarageJobLine $l) => $l->kind !== GarageJobLine::OWN) && JobMoney::standing($job) === null;
    }

    /** The owner deletes the account: words about people and their vehicles in the closed garages go; sums and days stay with the books. */
    public static function forget(string $userId): void
    {
        $closed = DB::table('businesses')->where('owner_id', $userId)->where('status', 'closed')->select('id');
        DB::table('garage_jobs')->whereIn('business_id', $closed)->update(['inside' => null, 'marks' => null, 'note' => null, 'wait_words' => null, 'out_reason' => null, 'taken_by' => null, 'cancel_reason' => null]);
        DB::table('garage_job_problems')->whereIn('business_id', $closed)->update(['words' => '-', 'found' => null, 'reason' => null]);
        DB::table('garage_job_consents')->whereIn('business_id', $closed)->update(['said_by' => null, 'words' => null]);
        Vehicles::forget($userId);
    }

    // -------------------------------------------------------------- reading

    public static function find(Business $business, ?string $id): ?J
    {
        return Str::isUuid($id) ? self::query($business)->with(['vehicle', 'party', 'operation'])->find($id) : null;
    }

    /** @return Builder<J> */
    public static function query(Business $business): Builder
    {
        return J::query()->withoutGlobalScope('business')->where('garage_jobs.business_id', $business->getKey());
    }

    /** By the running number, or any part of the number of the vehicle, its name, or the name or mobile of the customer of the job or of today. @return Builder<J> */
    public static function search(Business $business, string $words): Builder
    {
        $words = trim((string) BanglaInput::digits(mb_substr($words, 0, 80)));
        $serial = preg_match('/^#?0*(\d{1,6})$/', $words, $m) === 1 ? (int) $m[1] : null;

        return self::query($business)->where(fn ($q) => $q->when($serial !== null, fn ($w) => $w->where('serial', $serial))
            ->orWhereIn('vehicle_id', Vehicles::matching(Vehicles::query($business), $words)->select('garage_vehicles.id'))
            ->orWhereHas('party', fn ($p) => Vehicles::person($p, $words)));
    }

    public static function today(): string
    {
        return CarbonImmutable::now('Asia/Dhaka')->toDateString();
    }

    public static function text(mixed $value, int $max): ?string
    {
        $value = is_string($value) ? trim($value) : '';

        return $value === '' ? null : mb_substr($value, 0, $max);
    }

    // --------------------------------------------------------------- inside

    /** @param array<string, mixed> $data @return array<string, mixed> columns @throws GarageJobException promised_on */
    private static function facts(array $data, string $taken, ?string $promisedNow = null): array
    {
        $promised = filled($data['promised_on'] ?? null) ? (string) $data['promised_on'] : null;

        if ($promised !== null && $promised !== $promisedNow && ($promised < $taken || $promised > CarbonImmutable::parse($taken)->addDays((int) Settings::get('promise_days_max'))->toDateString())) {
            throw new GarageJobException('promised_on', [], 'promised_on');
        }

        return ['fuel' => self::text($data['fuel'] ?? null, 30), 'inside' => self::text($data['inside'] ?? null, 200), 'marks' => self::text($data['marks'] ?? null, 200), 'promised_on' => $promised, 'note' => self::text($data['note'] ?? null, 500)];
    }

    /** The moment it was taken in, in Dhaka: now, or a day (and hour) typed later. @throws GarageJobException taken_on */
    private static function takenAt(mixed $day, mixed $time): CarbonImmutable
    {
        $now = CarbonImmutable::now('Asia/Dhaka');
        $day = filled($day) ? (string) $day : $now->toDateString();
        $time = is_string($time) && preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $time) === 1 ? $time : ($day === $now->toDateString() ? $now->format('H:i') : '12:00');

        if ($day > $now->toDateString() || $day < $now->subDays((int) Settings::get('back_days_max'))->toDateString()) {
            throw new GarageJobException('taken_on', ['n' => Display::number((int) Settings::get('back_days_max'))], 'taken_on');
        }

        return CarbonImmutable::parse($day.' '.$time, 'Asia/Dhaka')->min($now);
    }

    /** @return list<string> */
    private static function words(array $list): array
    {
        return array_values(array_filter(array_map(fn ($w) => self::text($w, 300), $list), fn ($w) => $w !== null));
    }
}
