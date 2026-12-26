<?php

namespace App\Modules\FarmerCredits\Support;

use App\Models\Business;
use App\Modules\FarmerCredits\Models\FarmerBatch;
use App\Modules\FarmerCredits\Models\FarmerBatchDay;
use App\Modules\FarmerCredits\Models\FarmerFarm;
use App\Support\Audit\Audit;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M60.02 The only writer of farmer_batches and of the changes of their
 * collection day. The day = the day he sells + his usual days, unless another
 * day was typed; a new day leaves the old one in farmer_batch_days. Every
 * writer locks the batch first. Added by hand (batch 36).
 */
final class FarmerBatches
{
    /** One batch of the shop with its farm and person, or 404. */
    public static function find(Business $b, string $id): FarmerBatch
    {
        Str::isUuid($id) || abort(404);

        return FarmerBatch::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->with('farm.party')->find($id) ?? abort(404);
    }

    /** Days after his sale the money is expected of this farmer. */
    public static function usual(FarmerFarm $farm): int
    {
        return $farm->days ?? (int) FarmerSettings::get('collect_days');
    }

    /**
     * $data: name, started_on, heads, sells_on, collect_on, note.
     *
     * @param  array<string, mixed>  $data
     */
    public static function add(FarmerFarm $farm, array $data, ?string $userId): FarmerBatch
    {
        return DB::transaction(function () use ($farm, $data, $userId) {
            FarmerFarm::query()->withoutGlobalScope('business')->whereKey($farm->getKey())->lockForUpdate()->firstOrFail();
            $batch = new FarmerBatch;
            $day = self::day($farm, $data);
            $batch->forceFill(['business_id' => $farm->business_id, 'farmer_farm_id' => $farm->getKey(), 'started_on' => $data['started_on'], 'sells_on' => ($data['sells_on'] ?? null) ?: null, 'collect_on' => $day, 'day_set_at' => $day === null ? null : now(), 'created_by' => $userId] + self::words($data))->save();
            Audit::record('commerce.feed_shop.batch.created', $batch, summary: (string) __('farmer_credits.audit.batch', ['name' => $farm->party->name], 'bn'), meta: ['collect_on' => $day], business: (string) $farm->business_id);

            return $batch->setRelation('farm', $farm);
        });
    }

    /** Name, number and note only; days are moved with move() and sold(). @param array<string, mixed> $data */
    public static function change(FarmerBatch $batch, array $data): void
    {
        $batch->forceFill(self::words($data))->save();
    }

    /**
     * He sells later (or sooner): a new day he sells, or a new collection day, with a word why.
     *
     * @throws FarmerException day, same_day
     */
    public static function move(FarmerBatch $batch, ?string $sellsOn, ?string $collectOn, string $reason, ?string $userId): void
    {
        self::held($batch, function (FarmerBatch $row) use ($batch, $sellsOn, $collectOn, $reason, $userId) {
            $row->sold_on !== null && $sellsOn !== null && throw new FarmerException('sold_already', [], 'sells_on');
            $day = self::day($batch->farm, ['sells_on' => $sellsOn, 'collect_on' => $collectOn]) ?? throw new FarmerException('day', [], 'collect_on');
            $day === $row->collect_on?->toDateString() && throw new FarmerException('same_day', [], 'collect_on');
            self::set($row, $day, ['sells_on' => $sellsOn ?? $row->sells_on?->toDateString()], 'moved', $reason, $userId);
        });
    }

    /** He sold the batch: the collection day follows from that day, unless another was typed. */
    public static function sold(FarmerBatch $batch, string $soldOn, ?string $collectOn, ?string $userId): void
    {
        self::held($batch, function (FarmerBatch $row) use ($batch, $soldOn, $collectOn, $userId) {
            $row->sold_on !== null && throw new FarmerException('sold_already', [], 'sold_on');
            $soldOn < $row->started_on->toDateString() && throw new FarmerException('before_start', ['day' => Display::date($row->started_on)], 'sold_on');
            self::set($row, self::day($batch->farm, ['sells_on' => $soldOn, 'collect_on' => $collectOn]), ['sold_on' => $soldOn], 'sold', null, $userId);
        });
    }

    /** Paid off and done; it may be opened again. Not while something of it is owed. @throws FarmerException still_owed */
    public static function close(FarmerBatch $batch, bool $close): void
    {
        self::held($batch, function (FarmerBatch $row) use ($batch, $close) {
            if ($close) {
                $of = FarmerBook::farms(Business::query()->findOrFail($row->business_id), collect([$batch->farm]))[(string) $row->farmer_farm_id]['batches'];
                $left = collect($of)->first(fn (array $r) => $r['batch']->is($row))['left'] ?? 0;
                $left > 0 && throw new FarmerException('still_owed');
            }

            $row->forceFill(['closed_on' => $close ? Farmers::today() : null])->save();
        });
    }

    // ------------------------------------------------------------------ steps

    private static function held(FarmerBatch $batch, \Closure $do): void
    {
        DB::transaction(fn () => $do(FarmerBatch::query()->withoutGlobalScope('business')->whereKey($batch->getKey())->lockForUpdate()->firstOrFail()));
        $batch->refresh();
    }

    /** @param array<string, mixed> $more */
    private static function set(FarmerBatch $row, string $day, array $more, string $why, ?string $reason, ?string $userId): void
    {
        $old = $row->collect_on?->toDateString();
        $row->forceFill($more + ['collect_on' => $day, 'day_set_at' => now()])->save();
        (new FarmerBatchDay)->forceFill(['business_id' => $row->business_id, 'farmer_batch_id' => $row->getKey(), 'why' => $why, 'old_on' => $old, 'new_on' => $day, 'reason' => $reason, 'created_by' => $userId])->save();
        Audit::record('commerce.feed_shop.batch.day', $row, summary: (string) __('farmer_credits.audit.day', ['day' => Display::date($row->collect_on)], 'bn'), meta: ['old' => $old, 'new' => $day, 'why' => $why], business: (string) $row->business_id);
    }

    /** @param array<string, mixed> $data */
    private static function day(FarmerFarm $farm, array $data): ?string
    {
        if (filled($data['collect_on'] ?? null)) {
            return (string) $data['collect_on'];
        }

        return filled($data['sells_on'] ?? null) ? CarbonImmutable::parse((string) $data['sells_on'])->addDays(self::usual($farm))->toDateString() : null;
    }

    /** @param array<string, mixed> $data @return array<string, mixed> */
    private static function words(array $data): array
    {
        return ['name' => trim((string) $data['name']), 'heads' => filled($data['heads'] ?? null) ? (int) $data['heads'] : null, 'note' => ($data['note'] ?? null) ?: null];
    }
}
