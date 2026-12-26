<?php

namespace App\Modules\PoultryFlocks\Support;

use App\Modules\CarePlans\Models\CareTask;
use App\Modules\Livestock\Models\LivestockBatch;
use App\Modules\Livestock\Models\LivestockRecord;
use App\Modules\Livestock\Support\Care;
use App\Modules\Livestock\Support\HeadCount;
use App\Modules\Livestock\Support\Heads;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** M57.01 The numbers on the cards of flocks, for all of them in a few queries. It only reads. Added by hand (batch 35). */
final class FlockCards
{
    /** What of a day counts as "today is written". */
    public const DAILY = ['feed', 'drink', 'death', 'weight', 'eggs', 'note'];

    /**
     * @param  Collection<int, LivestockBatch>  $batches  with operation and flock
     * @return array<string, array{heads: HeadCount, age: ?int, pct: string, written: bool, next: ?array{name: string, on: string}, weight: ?float}> by id of the batch
     */
    public static function of(Collection $batches): array
    {
        $today = PoultrySettings::today();
        $ids = $batches->map(fn (LivestockBatch $b) => (string) $b->getKey())->all();

        if ($ids === []) {
            return [];
        }

        $heads = Heads::many('livestock_batch_id', $ids);
        $written = self::written($ids, $today);
        $next = self::next($ids);
        $weights = DB::table('livestock_records')->whereIn('livestock_batch_id', $ids)->whereNull('cancelled_at')->where('kind', 'weight')->selectRaw('distinct on (livestock_batch_id) livestock_batch_id as id, qty')->orderBy('livestock_batch_id')->orderByDesc('done_on')->orderByDesc('created_at')->pluck('qty', 'id');
        $out = [];

        foreach ($batches as $b) {
            $id = (string) $b->getKey();
            $h = $heads[$id] ?? new HeadCount;
            $out[$id] = ['heads' => $h, 'age' => Flocks::age($b, $b->isRunning() ? $today : ($b->operation->ends_on?->toDateString() ?? $today)), 'pct' => self::pct($h->dead, $h->in), 'written' => isset($written[$id]), 'next' => $next[$id] ?? null, 'weight' => isset($weights[$id]) ? (float) $weights[$id] : null];
        }

        return $out;
    }

    /** Flocks for which something was written on this day. @param list<string> $ids @return array<string, true> */
    public static function written(array $ids, string $day): array
    {
        return LivestockRecord::query()->withoutGlobalScope('business')->standing()->whereIn('livestock_batch_id', $ids)->where('done_on', $day)->whereIn('kind', self::DAILY)->distinct()->pluck('livestock_batch_id')->mapWithKeys(fn ($id) => [(string) $id => true])->all();
    }

    /** "2.4": so many of a hundred, one digit after the point. */
    public static function pct(int $part, int $of): string
    {
        return $of < 1 ? '0' : rtrim(rtrim(number_format($part * 100 / $of, 1, '.', ''), '0'), '.');
    }

    /** The nearest vaccine or medicine of each: out of its plan (CarePlans) and out of the records. @param list<string> $ids @return array<string, array{name: string, on: string}> */
    private static function next(array $ids): array
    {
        $out = [];
        $add = function (string $id, string $name, string $on) use (&$out): void {
            (! isset($out[$id]) || $on < $out[$id]['on']) && $out[$id] = ['name' => $name, 'on' => $on];
        };
        Care::next('livestock_batch_id', $ids)->each(fn (LivestockRecord $r) => $add((string) $r->livestock_batch_id, (string) $r->detail('name', ''), $r->next_on->toDateString()));

        CareTask::query()->withoutGlobalScope('business')->whereIn('livestock_batch_id', $ids)->where('state', 'open')->where('rests', false)->orderBy('due_on')->toBase()->get(['livestock_batch_id', 'name', 'due_on'])->each(fn (object $t) => $add((string) $t->livestock_batch_id, (string) $t->name, substr((string) $t->due_on, 0, 10)));

        return $out;
    }
}
