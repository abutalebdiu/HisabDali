<?php

namespace App\Modules\FishCycles\Support;

use App\Models\Business;
use App\Modules\FishCycles\Models\FishMove;
use App\Modules\FishCycles\Models\FishMoveRow;
use App\Modules\FishPonds\Support\Ponds;
use App\Modules\Livestock\Models\LivestockBatch;
use App\Modules\Livestock\Models\LivestockRecord;
use App\Modules\Livestock\Support\Heads;
use App\Modules\Livestock\Support\Records;
use App\Support\Audit\Audit;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M85.02 Fish moved from one pond to another (nursery to grow): out of one
 * cycle and into the other in one transaction, taken back as one. The only
 * writer of fish_moves and fish_move_rows. In a pond without a cycle a new
 * one begins with them. The days after a medicine go with the fish. No money
 * moves. Lock order: the business (Heads::lock), then the ponds.
 * Added by hand (batch 47).
 */
final class Moves
{
    /**
     * $data: form_key, to_unit_id, done_on, title (of a cycle that begins), note, rows (list of kind_id, heads, kg).
     *
     * @param  array<string, mixed>  $data
     *
     * @throws CycleException same_pond, to_pond, rows, kind, and those of Livestock
     */
    public static function write(LivestockBatch $from, array $data, ?string $userId): FishMove
    {
        return DB::transaction(function () use ($from, $data, $userId) {
            $business = Business::query()->findOrFail($from->business_id);
            Heads::lock($from->unit);
            $again = FishMove::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('form_key', $data['form_key'])->first();

            if ($again !== null) {
                return $again;
            }

            $day = (string) $data['done_on'];
            Heads::checkDay($from->unit, $from, $day);
            $pond = Ponds::all($business)->firstWhere('id', $data['to_unit_id'] ?? null) ?? throw new CycleException('to_pond', [], 'to_unit_id');
            (string) $pond->getKey() !== (string) $from->livestock_unit_id || throw new CycleException('same_pond', [], 'to_unit_id');
            $names = $from->kinds->pluck('name', 'id');
            $rows = [];

            foreach (array_values((array) ($data['rows'] ?? [])) as $i => $r) {
                if ((int) ($r['heads'] ?? 0) < 1) {
                    continue;
                }

                $kindId = ($r['kind_id'] ?? null) ?: ($names->count() === 1 ? (string) $names->keys()->first() : null);
                ($names->isEmpty() ? $kindId === null : isset($names[$kindId])) || throw new CycleException('kind', [], 'rows.'.$i.'.heads');
                $rows[] = ['kind_id' => $kindId, 'name' => $kindId === null ? null : (string) $names[$kindId], 'heads' => (int) $r['heads'], 'kg' => (float) ($r['kg'] ?? 0) > 0 ? (float) $r['kg'] : null];
            }

            $rows !== [] || throw new CycleException('move_rows', [], 'rows');
            $waits = Records::waiting($from->unit, $from, $day)['fish'] ?? null;
            $to = Cycles::in($pond);
            $opened = $to === null;
            $to ??= Cycles::open($business, $pond, ['form_key' => (string) Str::uuid(), 'title' => trim((string) ($data['title'] ?? '')) ?: Cycles::title(array_column($rows, 'name'), $day), 'starts_on' => $day, 'source' => (string) __('fish_cycles.move.from', ['pond' => $from->unit->asset->name], 'bn')], $userId);

            $move = new FishMove;
            $move->forceFill(['business_id' => $business->getKey(), 'form_key' => $data['form_key'], 'from_batch_id' => $from->getKey(), 'to_batch_id' => $to->getKey(), 'done_on' => $day, 'opened' => $opened, 'note' => mb_substr(trim((string) ($data['note'] ?? '')), 0, 200) ?: null, 'created_by' => $userId])->save();

            foreach ($rows as $i => $r) {
                $out = Heads::take($from, $r['heads'], Heads::MOVED, $day, $userId, ['kind_id' => $r['kind_id'], 'kg' => $r['kg'], 'note' => Cycles::name($to), 'owner' => Cycles::OWNER]);
                $in = Heads::put($to, $r['heads'], Heads::MOVED, $day, $userId, ['kind_name' => $r['name'], 'kg' => $r['kg'], 'note' => Cycles::name($from), 'owner' => Cycles::OWNER]);
                (new FishMoveRow)->forceFill(['business_id' => $business->getKey(), 'fish_move_id' => $move->getKey(), 'line_no' => $i + 1, 'name' => $r['name'], 'heads' => $r['heads'], 'kg' => $r['kg'], 'out_record_id' => $out, 'in_record_id' => $in])->save();
            }

            // A medicine given in the first pond still counts for these fish.
            if ($waits !== null && ($left = (int) CarbonImmutable::parse($day)->diffInDays(CarbonImmutable::parse($waits['until']))) > 0) {
                $record = Records::write($to->unit, $to, 'treatment', ['form_key' => (string) Str::uuid(), 'done_on' => $day, 'name' => $waits['medicine'] ?: (string) __('fish_cycles.move.medicine', [], 'bn'), 'note' => (string) __('fish_cycles.move.waits', ['pond' => $from->unit->asset->name], 'bn'), 'wait' => ['fish' => $left]], $userId);
                $move->forceFill(['wait_record_id' => $record->getKey()])->save();
            }

            Audit::record('agri.livestock.unit.fish_moved', $move, summary: (string) __('fish_cycles.audit.moved', ['from' => Cycles::name($from), 'to' => Cycles::name($to), 'n' => Display::quantity(array_sum(array_column($rows, 'heads')))], 'bn'), meta: ['day' => $day, 'heads' => array_sum(array_column($rows, 'heads'))], business: $business);

            return $move;
        });
    }

    /**
     * It was written wrongly: the fish go back into the first pond; a cycle that began with them goes away when nothing else stands on it.
     *
     * @throws CycleException undone, and those of Livestock (too many are gone already, a cycle is over)
     */
    public static function undo(FishMove $move, string $reason, ?string $userId): void
    {
        DB::transaction(function () use ($move, $reason, $userId) {
            $from = LivestockBatch::query()->withoutGlobalScope('business')->with(['unit.asset', 'operation'])->findOrFail($move->from_batch_id);
            $to = LivestockBatch::query()->withoutGlobalScope('business')->with(['unit.asset', 'operation'])->findOrFail($move->to_batch_id);
            Heads::lock($from->unit);
            $row = FishMove::query()->withoutGlobalScope('business')->whereKey($move->getKey())->lockForUpdate()->firstOrFail();
            $row->undone_at === null || throw new CycleException('undone', [], 'reason');
            $wait = $row->wait_record_id === null ? null : LivestockRecord::query()->withoutGlobalScope('business')->find($row->wait_record_id);
            $wait === null || $wait->isCancelled() || Records::cancel($wait, $reason, $userId);

            foreach ($row->rows()->get()->reverse() as $r) {
                Heads::giveBack((string) $r->in_record_id, $reason, $userId);
                Heads::giveBack((string) $r->out_record_id, $reason, $userId);
            }

            $row->forceFill(['undone_at' => now(), 'undone_by' => $userId, 'undo_reason' => mb_substr($reason, 0, 200)])->save();

            if ($row->opened && $to->runsNow() && ! LivestockRecord::query()->withoutGlobalScope('business')->standing()->where('livestock_batch_id', $to->getKey())->exists() && ! DB::table('vouchers')->where('operation_id', $to->operation_id)->where('status', 'posted')->exists()) {
                Cycles::drop($to, $reason, $userId);
            }

            Audit::record('agri.livestock.unit.fish_move_undone', $row, summary: (string) __('fish_cycles.audit.move_undone', ['from' => Cycles::name($from), 'to' => Cycles::name($to)], 'bn'), meta: ['reason' => $reason], business: (string) $row->business_id);
        });
    }
}
