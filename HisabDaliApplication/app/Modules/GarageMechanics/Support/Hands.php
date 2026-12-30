<?php

namespace App\Modules\GarageMechanics\Support;

use App\Models\Business;
use App\Modules\GarageJobs\Models\GarageJobLine;
use App\Modules\GarageMechanics\Models\GarageLineMechanic;
use App\Support\Audit\Audit;
use App\Support\Display;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M84.04 Who does what: the only writer of garage_line_mechanics and
 * garage_job_mechanics. A job card may have one mechanic for all of it; a
 * line of labour may say somebody else, or several with their shares.
 *
 *     Hands::put($line, [mechanic id => share], $userId)   [] = as the job says again
 *     Hands::lead($business, $jobId, $mechanicId, $userId) who does the whole job, null = nobody
 *     Hands::of([line ids])                                line id => [['mechanic_id', 'name', 'share', 'lead'], ...]
 *     Hands::leads([job ids])                              job id => ['mechanic_id', 'name']
 *
 * After the bill a line can still be put right while its commission is not
 * reckoned: it is counted anew. Added by hand (batch 47).
 */
final class Hands
{
    /**
     * @param  array<string, int>  $shares  mechanic id => share
     *
     * @throws MechanicException not_labour, mechanic, share, many, reckoned
     */
    public static function put(GarageJobLine $line, array $shares, string $userId): void
    {
        DB::transaction(function () use ($line, $shares, $userId) {
            $businessId = (string) $line->business_id;
            // The job first, as everything that writes on a job card does.
            DB::table('garage_jobs')->where('id', $line->job_id)->lockForUpdate()->first(['id']);
            Commission::lock($businessId);
            $row = DB::table('garage_job_lines')->where('id', $line->getKey())->first(['kind', 'state', 'name']);
            ($row === null || $row->kind !== 'labour' || $row->state === 'dropped') && throw new MechanicException('not_labour');
            $shares = array_change_key_case($shares);
            $most = (int) MechanicSettings::get('share_max');
            count($shares) > (int) MechanicSettings::get('hands_max') && throw new MechanicException('many', ['n' => (int) MechanicSettings::get('hands_max')], 'shares');

            foreach ($shares as $share) {
                (is_int($share) && $share >= 1 && $share <= $most) || throw new MechanicException('share', ['n' => $most], 'shares');
            }

            // Who left since may stay on a line he is written on.
            $there = DB::table('garage_line_mechanics')->where('job_line_id', $line->getKey())->pluck('mechanic_id')->all();
            Mechanics::query($businessId)->whereIn('id', array_keys($shares))->where(fn ($q) => $q->where('is_active', true)->orWhereIn('id', $there))->count() === count($shares) || throw new MechanicException('mechanic', [], 'shares');

            GarageLineMechanic::query()->withoutGlobalScope('business')->where('job_line_id', $line->getKey())->delete();
            $n = 0;

            foreach ($shares as $id => $share) {
                (new GarageLineMechanic)->forceFill(['business_id' => $businessId, 'job_id' => $line->job_id, 'job_line_id' => $line->getKey(), 'mechanic_id' => (string) $id, 'share' => $share, 'line_no' => $n++, 'created_by' => $userId])->save();
            }

            Commission::recount($businessId, (string) $line->getKey(), $userId);
            Audit::record('service.garage.job.hands', $line, summary: (string) __('garage_commission.audit.hands', ['work' => $row->name], 'bn'), business: $businessId);
        });
    }

    /** Lines of a bill that nobody is written on are counted anew for him. @throws MechanicException mechanic, reckoned */
    public static function lead(Business|string $business, string $jobId, ?string $mechanicId, string $userId): void
    {
        DB::transaction(function () use ($business, $jobId, $mechanicId, $userId) {
            $businessId = $business instanceof Business ? (string) $business->getKey() : $business;
            DB::table('garage_jobs')->where('id', $jobId)->where('business_id', $businessId)->lockForUpdate()->first(['id']) !== null || throw new MechanicException('mechanic', [], 'mechanic_id');
            $have = DB::table('garage_job_mechanics')->where('job_id', $jobId);

            $old = (clone $have)->value('mechanic_id');

            if ($old === (strtolower((string) $mechanicId) ?: null)) {
                return;
            }

            Commission::lock($businessId);

            if (blank($mechanicId)) {
                $have->delete();
                self::recountRest($businessId, $jobId, $userId);

                return;
            }

            Mechanics::query($businessId)->whereKey($mechanicId)->where('is_active', true)->exists() || throw new MechanicException('mechanic', [], 'mechanic_id');
            $row = ['business_id' => $businessId, 'mechanic_id' => strtolower((string) $mechanicId), 'updated_at' => now()];
            $old === null ? DB::table('garage_job_mechanics')->insert($row + ['id' => (string) Str::uuid(), 'job_id' => $jobId, 'created_at' => now()]) : $have->update($row);
            self::recountRest($businessId, $jobId, $userId);
        });
    }

    /** After the bill: the works of a job that go by who does all of it. */
    private static function recountRest(string $businessId, string $jobId, string $userId): void
    {
        foreach (DB::table('garage_job_lines as l')->where('l.job_id', $jobId)->where('l.kind', 'labour')->where('l.state', '!=', 'dropped')->whereNotExists(fn ($q) => $q->selectRaw('1')->from('garage_line_mechanics as h')->whereColumn('h.job_line_id', 'l.id'))->orderBy('l.position')->orderBy('l.id')->pluck('l.id') as $id) {
            Commission::recount($businessId, (string) $id, $userId);
        }
    }

    /**
     * Who does these lines: who is written on the line, else who does the whole job (lead = true). Lines nobody is written on are not there.
     *
     * @param  list<string>  $lineIds
     * @return array<string, list<array{mechanic_id: string, name: string, share: int, lead: bool}>>
     */
    public static function of(array $lineIds): array
    {
        if ($lineIds === []) {
            return [];
        }

        $out = [];

        foreach (DB::table('garage_line_mechanics as h')->join('garage_mechanics as m', 'm.id', '=', 'h.mechanic_id')->whereIn('h.job_line_id', $lineIds)->orderBy('h.job_line_id')->orderBy('h.line_no')->orderBy('h.id')->selectRaw('h.job_line_id::text as line, m.id::text as id, m.name, h.share')->get() as $r) {
            $out[$r->line][] = ['mechanic_id' => $r->id, 'name' => (string) $r->name, 'share' => (int) $r->share, 'lead' => false];
        }

        $rest = array_values(array_diff($lineIds, array_keys($out)));

        foreach ($rest === [] ? [] : DB::table('garage_job_lines as l')->join('garage_job_mechanics as h', 'h.job_id', '=', 'l.job_id')->join('garage_mechanics as m', 'm.id', '=', 'h.mechanic_id')->whereIn('l.id', $rest)->where('l.kind', 'labour')->selectRaw('l.id::text as line, m.id::text as id, m.name')->get() as $r) {
            $out[$r->line][] = ['mechanic_id' => $r->id, 'name' => (string) $r->name, 'share' => 1, 'lead' => true];
        }

        return $out;
    }

    /**
     * What each has in hand now: open job cards with work of his that is not done yet.
     *
     * @return array<string, list<array{job_id: string, serial: int, vehicle: string, works: int, promised_on: ?string}>> mechanic id => jobs, promised first
     */
    public static function now(Business $business): array
    {
        $rows = DB::table('garage_job_lines as l')->join('garage_jobs as j', 'j.id', '=', 'l.job_id')->join('garage_vehicles as v', 'v.id', '=', 'j.vehicle_id')
            ->leftJoin('garage_line_mechanics as h', 'h.job_line_id', '=', 'l.id')->leftJoin('garage_job_mechanics as a', 'a.job_id', '=', 'j.id')
            ->where('j.business_id', $business->getKey())->whereIn('j.state', ['planned', 'active'])->where('l.kind', 'labour')->where('l.state', '!=', 'dropped')->whereNull('l.done_at')->whereRaw('coalesce(h.mechanic_id, a.mechanic_id) is not null')
            ->groupByRaw('coalesce(h.mechanic_id, a.mechanic_id), j.id, j.serial, j.promised_on, v.reg_no, v.name')->orderByRaw('j.promised_on nulls last')->orderBy('j.serial')
            ->selectRaw('coalesce(h.mechanic_id, a.mechanic_id)::text as who, j.id::text as job, j.serial, j.promised_on, coalesce(v.reg_no, v.name) as vehicle, count(*) as works')->get();
        $out = [];

        foreach ($rows as $r) {
            $out[$r->who][] = ['job_id' => $r->job, 'serial' => (int) $r->serial, 'vehicle' => (string) $r->vehicle, 'works' => (int) $r->works, 'promised_on' => $r->promised_on];
        }

        return $out;
    }

    /** Who does the whole job. @param list<string> $jobIds @return array<string, array{mechanic_id: string, name: string}> */
    public static function leads(array $jobIds): array
    {
        return $jobIds === [] ? [] : DB::table('garage_job_mechanics as h')->join('garage_mechanics as m', 'm.id', '=', 'h.mechanic_id')->whereIn('h.job_id', $jobIds)->selectRaw('h.job_id::text as job, m.id::text as id, m.name')->get()
            ->mapWithKeys(fn (object $r) => [$r->job => ['mechanic_id' => $r->id, 'name' => (string) $r->name]])->all();
    }

    /** "করিম, রহিম (৬০/৪০)" @param list<array{name: string, share: int}> $hands */
    public static function words(array $hands): string
    {
        $names = implode(', ', array_column($hands, 'name'));

        return count($hands) < 2 || count(array_unique(array_column($hands, 'share'))) === 1 ? $names : $names.' ('.Display::digits(implode('/', array_column($hands, 'share'))).')';
    }
}
