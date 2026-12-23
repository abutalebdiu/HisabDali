<?php

namespace App\Modules\PressStock\Support;

use App\Models\Business;
use App\Modules\PressJobs\Models\PressJob;
use App\Modules\PressOutside\Support\Types\PressOutsideType;
use App\Modules\PressStock\Support\Types\PressUseType;
use App\Support\Access\Access;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * M46.04, M46.05 What a job cost beside what the estimate reckoned, read
 * from the ledger by the operation of the job and never stored:
 *
 *   paper    5966, paper and ink that were used
 *   outside  5965, bills of work done outside
 *   other    every other expense written on the job
 *
 * The price is that of the job, without VAT. Wages and rent of the press
 * are not in it unless somebody wrote them on the job. The entry that closes
 * a year does not count. Added by hand (batch 29).
 */
final class JobCost
{
    /** Shown to who may see what an estimate costs. */
    public static function sees(): bool
    {
        return Access::allows('service.press.estimate.cost');
    }

    /**
     * @param  iterable<PressJob>  $jobs  of this business
     * @return array<string, array{price: ?int, paper: int, outside: int, other: int, cost: int, left: ?int, plan: ?array{paper: int, finish: int, rest: int, cost: int}, plan_qty: ?int}> by job id, in paisa
     */
    public static function of(Business $business, iterable $jobs): array
    {
        $jobs = collect($jobs);
        $jobs->each(fn (PressJob $j) => $j->loadMissing('estimate'));
        $sums = self::lines($business, $jobs->map(fn (PressJob $j) => (string) $j->operation_id)->all())->groupBy('l.operation_id', 'a.code')->selectRaw('l.operation_id as job, a.code, sum(l.debit) - sum(l.credit) as net')->get()->groupBy('job');
        $out = [];

        foreach ($jobs as $job) {
            $row = ['paper' => 0, 'outside' => 0, 'other' => 0];

            foreach ($sums->get((string) $job->operation_id) ?? [] as $s) {
                $row[[PressUseType::COST => 'paper', PressOutsideType::COST => 'outside'][$s->code] ?? 'other'] += (int) $s->net;
            }

            $cost = array_sum($row);
            $out[(string) $job->getKey()] = ['price' => $job->price_paisa] + $row + ['cost' => $cost, 'left' => $job->price_paisa === null ? null : $job->price_paisa - $cost, 'plan' => self::plan($job), 'plan_qty' => self::option($job)['qty'] ?? null];
        }

        return $out;
    }

    /** What stands on one expense account for the job. */
    public static function account(PressJob $job, string $code): int
    {
        return (int) self::lines((string) $job->business_id, [(string) $job->operation_id])->where('a.code', $code)->selectRaw('coalesce(sum(l.debit) - sum(l.credit), 0) as net')->value('net');
    }

    /** What the estimate reckoned: paper with ink, work after the printing, and the rest (plates, printing, wages, design ...). Null while a rate is missing or without an estimate. */
    private static function plan(PressJob $job): ?array
    {
        $option = self::option($job);

        if ($option === null || ($option['cost'] ?? null) === null) {
            return null;
        }

        $out = ['paper' => 0, 'finish' => 0, 'rest' => 0];

        foreach ((array) $option['costs'] as $line) {
            $key = (string) $line['key'];
            $out[str_starts_with($key, 'paper_') || str_starts_with($key, 'ink_') ? 'paper' : (str_starts_with($key, 'finish_') ? 'finish' : 'rest')] += (int) $line['paisa'];
        }

        return $out + ['cost' => (int) $option['cost']];
    }

    /** The quantity of the estimate the job was made from. @return array<string, mixed>|null */
    public static function option(PressJob $job): ?array
    {
        return $job->estimate === null || $job->estimate_option === null ? null : (((array) $job->estimate->result)['options'][$job->estimate_option] ?? null);
    }

    /** @param list<string> $operations */
    private static function lines(Business|string $business, array $operations): Builder
    {
        return DB::table('ledger_lines as l')->join('accounts as a', 'a.id', '=', 'l.account_id')->where('l.business_id', $business instanceof Business ? $business->getKey() : $business)
            ->where('a.account_type', 'expense')->where('l.is_closing', false)->whereIn('l.operation_id', $operations);
    }
}
