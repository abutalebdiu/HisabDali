<?php

namespace App\Modules\Machinery\Support;

use App\Models\JournalLine;
use App\Modules\Labour\Support\WageBook;
use App\Modules\Machinery\Models\MachineCost;
use App\Modules\Machinery\Models\MachineUse;
use Illuminate\Support\Facades\DB;

/**
 * Figures of a machine for a period (SRS FR-M07.04-13, BR-M07.04-09):
 * hours by kind of use, hire income from the ledger (4030 lines with the
 * machine's asset_id), what hirers still owe, and its running costs.
 */
class MachineBook
{
    /** Hours of done uses per machine and kind: asset id => [own_use => h, hire_out => h, hire_in => h]. @param list<string>|null $assetIds @return array<string, array<string, float>> */
    public static function hours(?array $assetIds, string $from, string $to): array
    {
        if ($assetIds === []) {
            return [];
        }

        $out = [];
        $rows = MachineUse::query()->done()
            ->whereNotNull('asset_id')
            ->when($assetIds !== null, fn ($q) => $q->whereIn('asset_id', $assetIds))
            ->whereBetween('used_on', [$from, $to])
            ->groupBy('asset_id', 'use_kind')
            ->select('asset_id', 'use_kind', DB::raw('COALESCE(SUM(hours), 0) AS h'))
            ->get();

        foreach ($rows as $row) {
            $out[(string) $row->asset_id][$row->use_kind] = (float) $row->h;
        }

        return $out;
    }

    /** Hire income in paisa: credits − debits on 4030 with the machine's asset_id (FR-M07.04-13). */
    public static function hireIncome(string $businessId, string $assetId, string $from, string $to): int
    {
        $accountId = WageBook::accountId($businessId, (string) MachinerySettings::get('hire_out_account'));

        if ($accountId === null) {
            return 0;
        }

        return (int) JournalLine::withoutGlobalScope('business')
            ->where('business_id', $businessId)
            ->where('account_id', $accountId)
            ->where('asset_id', $assetId)
            ->where('is_closing', false) // M13.20
            ->whereBetween('entry_date', [$from, $to])
            ->sum(DB::raw('credit - debit'));
    }

    /** Still due from hirers (not cancelled hire outs, all dates), in paisa. */
    public static function dueFromHirers(string $assetId): int
    {
        return (int) MachineUse::query()->done()
            ->where('use_kind', MachineUse::HIRE_OUT)->where('asset_id', $assetId)
            ->sum(DB::raw('amount_paisa - paid_paisa'));
    }

    /** Running costs in the period by kind: fuel, repair, other (paisa). @return array<string, int> */
    public static function costs(string $assetId, string $from, string $to): array
    {
        return MachineCost::query()->posted()
            ->where('asset_id', $assetId)
            ->whereBetween('spent_on', [$from, $to])
            ->groupBy('cost_kind')
            ->pluck(DB::raw('COALESCE(SUM(amount_paisa), 0) as total'), 'cost_kind')
            ->map(fn ($v) => (int) $v)
            ->all();
    }

    /** What was paid for hired machines in the period, and what is still owed to their owners (paisa). @return array{cost: int, due: int} */
    public static function hiredIn(string $from, string $to): array
    {
        $row = MachineUse::query()->done()->where('use_kind', MachineUse::HIRE_IN)
            ->whereBetween('used_on', [$from, $to])
            ->selectRaw('COALESCE(SUM(amount_paisa), 0) AS cost, COALESCE(SUM(amount_paisa - paid_paisa), 0) AS due')
            ->first();

        return ['cost' => (int) ($row->cost ?? 0), 'due' => (int) ($row->due ?? 0)];
    }
}
