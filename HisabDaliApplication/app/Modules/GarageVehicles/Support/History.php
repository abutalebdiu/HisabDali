<?php

namespace App\Modules\GarageVehicles\Support;

use App\Models\Business;
use App\Modules\GarageBills\Support\JobMoney;
use App\Modules\GarageJobs\Models\GarageJob;
use App\Modules\GarageJobs\Models\GarageJobLine;
use App\Modules\GarageJobs\Support\Lines;
use App\Modules\GarageMechanics\Support\Hands;
use App\Modules\GarageVehicles\Models\GarageVehicle;
use App\Modules\GarageWarranties\Support\Cover;
use App\Support\Access\Access;
use Illuminate\Support\Collection;

/** M84.01 All earlier work of a vehicle, the newest first, for its page, its paper and Excel. Reads only, with a fixed number of queries. Added by hand (batch 47). */
final class History
{
    /** Who may see what a job came to. */
    public static function seesSums(): bool
    {
        return Access::allows('service.garage.bill.record') || Access::allows('service.garage.report.view');
    }

    /**
     * @param  Collection<int, GarageJob>  $jobs  with problems
     * @return list<array{job: GarageJob, work: list<string>, parts: list<string>, hands: list<string>, sum: ?int, billed: bool, warranty: list<object>}>
     */
    public static function rows(Business $business, GarageVehicle $vehicle, Collection $jobs, bool $sums): array
    {
        $lines = Lines::ofMany($jobs);
        $money = $sums ? JobMoney::figuresOf($business, $jobs) : [];
        $hands = Hands::of(collect($lines)->flatten(1)->filter(fn (GarageJobLine $l) => $l->kind === GarageJobLine::LABOUR)->map(fn (GarageJobLine $l) => (string) $l->getKey())->values()->all());
        $cover = $jobs->isEmpty() ? collect() : Cover::running($vehicle, null, Vehicles::lastKm($vehicle));

        return $jobs->map(function (GarageJob $job) use ($lines, $money, $hands, $cover) {
            $of = $lines[(string) $job->getKey()];
            $figures = $money[(string) $job->getKey()] ?? null;

            return [
                'job' => $job,
                'work' => $of->where('kind', GarageJobLine::LABOUR)->pluck('name')->values()->all(),
                'parts' => $of->where('kind', '!=', GarageJobLine::LABOUR)->map(fn (GarageJobLine $l) => trim($l->name.' '.$l->qtyText()))->values()->all(),
                'hands' => $of->flatMap(fn (GarageJobLine $l) => array_column($hands[(string) $l->getKey()] ?? [], 'name'))->unique()->values()->all(),
                'sum' => $figures !== null && $figures['billed'] ? $figures['total'] : null,
                'billed' => (bool) ($figures['billed'] ?? false),
                'warranty' => $cover->where('job_id', (string) $job->getKey())->values()->all(),
            ];
        })->values()->all();
    }
}
