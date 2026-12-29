<?php

namespace App\Modules\WorkWages\Support;

use App\Models\Business;
use App\Modules\FactoryOrders\Models\FactoryRun;
use App\Modules\WorkWages\Models\WorkEntry;
use App\Support\Audit\Audit;
use App\Support\Display;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** M70.03 Who made what a production order says was made (factory_runs), by the good pieces. A run that is taken back loses its work; refused while a reckoning has it. Added by hand (batch 42). */
final class RunMakers
{
    public const SOURCE = 'factory_run';

    /** @param list<array{id: string, step: ?string, share: int, paisa: ?int}> $rows Shared::rows(); none = nobody is written @throws WageException reckoned, run_gone, no_pieces, … */
    public static function write(FactoryRun $run, array $rows, string $userId): void
    {
        DB::transaction(function () use ($run, $rows, $userId) {
            $b = Business::query()->whereKey($run->business_id)->lockForUpdate()->firstOrFail();
            $row = FactoryRun::query()->withoutGlobalScope('business')->with(['order.operation', 'item'])->whereKey($run->getKey())->lockForUpdate()->firstOrFail();
            $row->isDone() || throw new WageException('run_gone', [], 'people');
            $rows !== [] && $row->goodMilli() <= 0 && throw new WageException('no_pieces', [], 'people');
            Shared::write($b, Trades::FACTORY, ['type' => self::SOURCE, 'id' => (string) $row->getKey(), 'day' => $row->day->toDateString(), 'operation_id' => (string) $row->order->operation_id, 'item_id' => (string) $row->item_id, 'qty' => (string) $row->good], $rows, $userId);
            Audit::record('commerce.factory.wage.makers', $row, summary: __('work_wages.audit.makers', ['code' => $row->order->operation->code, 'n' => Display::number(count($rows))], 'bn'), business: $b);
        });
    }

    /** By run. @param list<string> $runIds @return Collection<string, Collection<int, WorkEntry>> */
    public static function of(array $runIds): Collection
    {
        return Entries::of(self::SOURCE, $runIds)->groupBy(fn (WorkEntry $e) => (string) $e->source_id);
    }

    /** For FactoryRuns, when a run is taken back. @throws WageException reckoned */
    public static function gone(FactoryRun $run): void
    {
        Entries::drop(Business::query()->findOrFail($run->business_id), self::SOURCE, (string) $run->getKey());
    }
}
