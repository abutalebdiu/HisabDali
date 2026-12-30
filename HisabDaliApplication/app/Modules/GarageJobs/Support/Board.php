<?php

namespace App\Modules\GarageJobs\Support;

use App\Models\Business;
use App\Modules\GarageJobs\Models\GarageJob as J;
use App\Modules\GarageJobs\Models\GarageJobLine as L;
use App\Modules\GarageMechanics\Support\Hands;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** M84.02 Jobs that are not ready yet: for the office by step, for a mechanic with his own first; late ones on top, then by the promised day. Reads only. Added by hand (batch 47). */
final class Board
{
    /** @return Builder<J> late first, then by the promised day, then the oldest */
    public static function query(Business $business): Builder
    {
        return Jobs::query($business)->whereIn('state', [J::PLANNED, J::ACTIVE])->orderByRaw('promised_on is null')->orderBy('promised_on')->orderBy('taken_at')->orderBy('serial');
    }

    /** How many are at each step before they are ready. @return array<string, int> */
    public static function steps(Business $business): array
    {
        $found = Jobs::query($business)->whereIn('state', [J::PLANNED, J::ACTIVE])->groupBy('step')->selectRaw('step, count(*) as n')->toBase()->pluck('n', 'step');

        return collect(J::WORK)->mapWithKeys(fn (string $s) => [$s => (int) ($found[$s] ?? 0)])->all();
    }

    public static function late(Business $business): int
    {
        return Jobs::query($business)->whereIn('state', [J::PLANNED, J::ACTIVE])->where('promised_on', '<', Jobs::today())->count();
    }

    /**
     * The cards of the page of the mechanic.
     *
     * @return array{mine: Collection<int, J>, others: Collection<int, J>, lines: array<string, Collection<int, L>>, hands: array<string, list<array<string, mixed>>>, more: int}
     */
    public static function work(Business $business, string $userId): array
    {
        $most = (int) Settings::get('board_max');
        $query = self::query($business);
        $count = (clone $query)->count();
        $me = DB::table('garage_mechanics')->where('business_id', $business->getKey())->where('user_id', $userId)->pluck('id')->all();
        // His own have to be on the page also when there are more than the page holds.
        $own = $me === [] ? [] : self::ofMechanics($me);
        $jobs = $query->when($own !== [], fn ($q) => $q->reorder()->orderByRaw('garage_jobs.id in ('.implode(',', array_fill(0, count($own), '?')).') desc', $own)->orderByRaw('promised_on is null')->orderBy('promised_on')->orderBy('taken_at')->orderBy('serial'))->with(['vehicle', 'problems'])->limit($most)->get();
        $lines = Lines::ofMany($jobs);
        [$mine, $others] = $jobs->partition(fn (J $j) => in_array((string) $j->getKey(), $own, true));

        return ['mine' => $mine->values(), 'others' => $others->values(), 'lines' => $lines, 'hands' => Hands::of(collect($lines)->flatten(1)->map(fn (L $l) => (string) $l->getKey())->values()->all()), 'more' => max(0, $count - $jobs->count())];
    }

    /** Open jobs one of these mechanics works on, by a line or as the one who does it all. @param list<string> $mechanics @return list<string> */
    private static function ofMechanics(array $mechanics): array
    {
        $open = fn ($q) => $q->whereIn('j.state', [J::PLANNED, J::ACTIVE]);

        return DB::table('garage_line_mechanics as m')->join('garage_job_lines as l', 'l.id', '=', 'm.job_line_id')->join('garage_jobs as j', 'j.id', '=', 'l.job_id')->whereIn('m.mechanic_id', $mechanics)->where('l.state', L::STANDS)->where($open)->distinct()->pluck('j.id')
            ->merge(DB::table('garage_job_mechanics as m')->join('garage_jobs as j', 'j.id', '=', 'm.job_id')->whereIn('m.mechanic_id', $mechanics)->where($open)->pluck('j.id'))->unique()->values()->all();
    }
}
