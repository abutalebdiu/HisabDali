<?php

namespace App\Modules\PoultryDaily\Support;

use App\Models\Business;
use App\Modules\Livestock\Models\LivestockBatch;
use App\Modules\Livestock\Models\LivestockRecord;
use App\Modules\Livestock\Support\HeadCount;
use App\Modules\Livestock\Support\Heads;
use App\Modules\PoultryFlocks\Support\FlockCards;
use App\Modules\PoultryFlocks\Support\PoultrySettings;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/** M57.02 Deaths by flock and day, with the causes as the farmer wrote them. It only reads. Added by hand (batch 35). */
final class Deaths
{
    /** Records of deaths of these flocks in a time, the latest first. @param Collection<int, LivestockBatch> $flocks @return Collection<int, LivestockRecord> */
    public static function list(Business $business, Collection $flocks, string $from, string $to): Collection
    {
        return LivestockRecord::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->standing()->where('kind', LivestockRecord::DEATH)->whereIn('livestock_batch_id', $flocks->map(fn (LivestockBatch $b) => (string) $b->getKey()))
            ->whereBetween('done_on', [$from, $to])->with('creator:id,name')->orderByDesc('done_on')->orderByDesc('created_at')->get();
    }

    /**
     * By flock: all of its life, the last seven days, and the share of all
     * birds that came in.
     *
     * @param  Collection<int, LivestockBatch>  $flocks
     * @return array<string, array{in: int, alive: int, dead: int, pct: string, week: int}>
     */
    public static function sums(Collection $flocks): array
    {
        $ids = $flocks->map(fn (LivestockBatch $b) => (string) $b->getKey())->all();
        $heads = Heads::many('livestock_batch_id', $ids);
        $week = LivestockRecord::query()->withoutGlobalScope('business')->standing()->whereIn('livestock_batch_id', $ids)->where('kind', LivestockRecord::DEATH)->where('done_on', '>', CarbonImmutable::parse(PoultrySettings::today())->subDays(7)->toDateString())->groupBy('livestock_batch_id')->selectRaw('livestock_batch_id, -sum(heads)::bigint as n')->pluck('n', 'livestock_batch_id');
        $out = [];

        foreach ($ids as $id) {
            $h = $heads[$id] ?? new HeadCount;
            $out[$id] = ['in' => $h->in, 'alive' => $h->alive, 'dead' => $h->dead, 'pct' => FlockCards::pct($h->dead, $h->in), 'week' => (int) ($week[$id] ?? 0)];
        }

        return $out;
    }

    /** Causes and how many died of each, the most first; "" where none is written. @param Collection<int, LivestockRecord> $records @return array<string, int> */
    public static function causes(Collection $records): array
    {
        return $records->where('why', '!=', 'lost')->groupBy(fn (LivestockRecord $r) => trim((string) $r->detail('cause', '')))->map(fn (Collection $c) => -(int) $c->sum('heads'))->sortDesc()->all();
    }
}
