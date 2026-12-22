<?php

namespace App\Modules\Instalments\Support;

use App\Models\JournalLine;
use App\Modules\Instalments\Models\InstalmentPlan;
use Carbon\CarbonImmutable;

/**
 * M13.10 What is paid and what is left of a plan, always read from the
 * ledger by the plan's operation: 2120 is the principal still owed, 5210 the
 * interest paid so far. An instalment is paid when the money reaches it, the
 * oldest first, so a reversal opens it again. Added by hand (batch 21).
 */
final class InstalmentMoney
{
    /**
     * The money of many plans in one query: plan id => principal still owed,
     * interest paid, all paid, and what is still to pay (a rebate taken off).
     *
     * @param  iterable<InstalmentPlan>  $plans
     * @return array<string, array{owed: int, interest: int, paid: int, left: int}>
     */
    public static function ofMany(iterable $plans): array
    {
        $byOperation = [];

        foreach ($plans as $plan) {
            $byOperation[(string) $plan->operation_id] = $plan;
        }

        if ($byOperation === []) {
            return [];
        }

        $sums = [];

        foreach (JournalLine::withoutGlobalScope('business')
            ->join('accounts', 'accounts.id', '=', 'ledger_lines.account_id')
            ->whereIn('ledger_lines.business_id', array_values(array_unique(array_map(fn (InstalmentPlan $p) => (string) $p->business_id, $byOperation))))
            ->whereIn('ledger_lines.operation_id', array_keys($byOperation))
            ->whereIn('accounts.code', [InstalmentSettings::get('debt_account'), InstalmentSettings::get('interest_account')])
            ->groupBy('ledger_lines.operation_id', 'accounts.code')
            ->selectRaw('ledger_lines.operation_id as op, accounts.code as code, COALESCE(SUM(ledger_lines.credit), 0) - COALESCE(SUM(ledger_lines.debit), 0) as net')
            ->toBase()->get() as $row) {
            $sums[(string) $row->op][(string) $row->code] = (int) $row->net;
        }

        $out = [];

        foreach ($byOperation as $operation => $plan) {
            $owed = $sums[$operation][(string) InstalmentSettings::get('debt_account')] ?? 0;
            $interest = -($sums[$operation][(string) InstalmentSettings::get('interest_account')] ?? 0);
            $paid = $plan->isCancelled() ? 0 : $plan->financed() - $owed + $interest;

            $out[(string) $plan->getKey()] = [
                'owed' => $owed,
                'interest' => $interest,
                'paid' => $paid,
                'left' => $plan->isCancelled() ? 0 : $plan->financed() + $plan->charge_paisa - $plan->rebate_paisa - $paid,
            ];
        }

        return $out;
    }

    /** @return array{owed: int, interest: int, paid: int, left: int} */
    public static function of(InstalmentPlan $plan): array
    {
        return self::ofMany([$plan])[(string) $plan->getKey()];
    }

    /**
     * Every instalment with what is paid of it and its state, in order.
     *
     * @param  array{paid: int}|null  $money
     * @return list<array{no: int, due_on: string, principal: int, interest: int, amount: int, paid: int, left: int, state: string}> state: paid, late, part, due_soon, upcoming
     */
    public static function rows(InstalmentPlan $plan, ?array $money = null, ?string $today = null): array
    {
        $today ??= InstalmentSettings::today();
        $soon = CarbonImmutable::parse($today)->addDays((int) InstalmentSettings::get('due_soon_days'))->toDateString();
        $left = ($money ?? self::of($plan))['paid'];
        $out = [];

        foreach ($plan->rows as $row) {
            $amount = $row->amount();
            $paid = $plan->isSettled() ? $amount : min($amount, max(0, $left));
            $left -= $amount;
            $due = $row->due_on->toDateString();

            $out[] = [
                'no' => $row->no, 'due_on' => $due, 'principal' => $row->principal_paisa, 'interest' => $row->interest_paisa,
                'amount' => $amount, 'paid' => $paid, 'left' => $amount - $paid,
                'state' => match (true) {
                    $paid >= $amount => 'paid',
                    $due < $today => 'late',
                    $paid > 0 => 'part',
                    $due <= $soon => 'due_soon',
                    default => 'upcoming',
                },
            ];
        }

        return $out;
    }

    /** The first instalment that is not paid yet. @param list<array<string, mixed>> $rows @return array<string, mixed>|null */
    public static function next(array $rows): ?array
    {
        foreach ($rows as $row) {
            if ($row['state'] !== 'paid') {
                return $row;
            }
        }

        return null;
    }

    /**
     * What it takes to pay everything on a day: the least the seller can take
     * (what is owed without interest), what is fair (with the interest of the
     * instalments due by then) and all of it.
     *
     * @param  array{owed: int, interest: int, paid: int, left: int}|null  $money
     * @return array{least: int, fair: int, most: int}
     */
    public static function early(InstalmentPlan $plan, ?array $money = null, ?string $on = null): array
    {
        $on ??= InstalmentSettings::today();
        $money ??= self::of($plan);
        $dueBy = $plan->rows->filter(fn ($row) => $row->due_on->toDateString() <= $on)->sum(fn ($row) => $row->interest_paisa);
        $interest = max(0, min((int) $dueBy - $money['interest'], $money['left'] - $money['owed']));

        return ['least' => max(1, $money['owed']), 'fair' => max(1, $money['owed'] + $interest), 'most' => max(1, $money['left'])];
    }
}
