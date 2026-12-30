<?php

namespace App\Modules\FishProfit\Support;

use App\Models\Business;
use App\Modules\FishProfit\Models\FishProfitChoice;
use App\Modules\Livestock\Models\LivestockBatch;
use App\Modules\Livestock\Support\Heads;
use App\Support\Audit\Audit;
use Illuminate\Support\Facades\DB;

/** M85.06 The ticks of a cycle: which lines beside its own papers are counted in its cost. The only writer of fish_profit_choices. Added by hand (batch 48). */
final class Counted
{
    /** The lines, in the order of the page. */
    public const LINES = ['lease', 'linked', 'before', 'own'];

    /** @return array<string, array<string, bool>> by id of the batch, only those with a choice of their own */
    public static function all(Business $business): array
    {
        return FishProfitChoice::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->get()
            ->mapWithKeys(fn (FishProfitChoice $c) => [(string) $c->livestock_batch_id => ['lease' => $c->lease, 'linked' => $c->linked, 'before' => $c->before, 'own' => $c->own]])->all();
    }

    /** Before anybody chose: all but the worth of own fry, which no book has. @return array<string, bool> */
    public static function usual(): array
    {
        return array_map(boolval(...), array_intersect_key((array) FishProfitSettings::get('counted'), array_flip(self::LINES)));
    }

    /** @param array<string, bool> $lines */
    public static function save(LivestockBatch $batch, array $lines, ?string $userId): void
    {
        DB::transaction(function () use ($batch, $lines, $userId) {
            Heads::lock($batch->unit);
            $row = FishProfitChoice::query()->withoutGlobalScope('business')->where('livestock_batch_id', $batch->getKey())->first() ?? new FishProfitChoice;
            $row->forceFill(['business_id' => $batch->business_id, 'livestock_batch_id' => $batch->getKey(), 'updated_by' => $userId] + array_map(boolval(...), array_intersect_key($lines, array_flip(self::LINES))));

            if (! $row->isDirty(self::LINES)) {
                return;
            }

            $row->save();
            Audit::record('agri.livestock.unit.profit_counted', $batch, summary: (string) __('fish_profit.audit.counted', ['who' => $batch->label()], 'bn'), meta: array_map(boolval(...), $row->only(self::LINES)), business: (string) $batch->business_id);
        });
    }
}
