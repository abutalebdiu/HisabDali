<?php

namespace App\Modules\Instalments\Support;

use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\Instalments\Models\InstalmentPlan;
use App\Modules\Loans\Models\Loan;
use App\Modules\Loans\Support\Loans;
use App\Modules\Loans\Support\LoanSchedule;
use App\Support\Access\Access;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * M13.10 All instalments of the business on one list: things bought, loans
 * taken (to pay) and loans given (to come). Loans are only read here; they
 * are paid on their own page (M13.05). A handful of queries however many
 * plans and loans there are. Added by hand (batch 21).
 */
final class InstalmentBook
{
    /**
     * Every instalment that is not paid, the earliest first.
     *
     * @return list<array{kind: string, pays: bool, what: string, code: string, who: string, no: ?int, of: ?int, due_on: string, left: int, state: string, url: string, pay_url: ?string}> kind: bought, taken, given, sold (batch 38)
     */
    public static function open(?string $today = null): array
    {
        $today ??= InstalmentSettings::today();
        $items = [...self::bought($today), ...self::loans($today), ...\App\Modules\SalePlans\Support\PlanMoney::toCome($today)]; // batch 38 (M63.05): goods sold by instalments, money to come

        usort($items, fn (array $a, array $b) => [$a['due_on'], $a['code'], $a['no']] <=> [$b['due_on'], $b['code'], $b['no']]);

        return $items;
    }

    /** @return list<array<string, mixed>> */
    private static function bought(string $today): array
    {
        $plans = InstalmentPlan::query()->running()->with(['rows', 'party', 'asset'])->get();
        $money = InstalmentMoney::ofMany($plans);
        $pay = Access::allows('core.ledger.instalment.pay');
        $items = [];

        foreach ($plans as $plan) {
            $url = route('panel.instalments.show', $plan);

            foreach (InstalmentMoney::rows($plan, $money[(string) $plan->getKey()], $today) as $row) {
                if ($row['state'] !== 'paid') {
                    $items[] = ['kind' => 'bought', 'pays' => true, 'what' => $plan->asset->name, 'code' => $plan->code, 'who' => $plan->party->name, 'no' => $row['no'], 'of' => $plan->count,
                        'due_on' => $row['due_on'], 'left' => $row['left'], 'state' => $row['due_on'] < $today ? 'late' : $row['state'], 'url' => $url, 'pay_url' => $pay ? $url.'#pay' : null];
                }
            }
        }

        return $items;
    }

    /** @return list<array<string, mixed>> */
    private static function loans(string $today): array
    {
        $loans = self::openLoans();
        $balances = Loans::balances($loans);
        $paid = self::paidOnLoans($loans);
        $pay = Access::allows('core.ledger.loan.create');
        $soon = CarbonImmutable::parse($today)->addDays((int) InstalmentSettings::get('due_soon_days'))->toDateString();
        $items = [];

        foreach ($loans as $loan) {
            $balance = $balances[$loan->getKey()] ?? 0;

            if ($balance <= 0) {
                continue;
            }

            // A loan with a last day and no instalments stands as one sum on that day.
            $rows = $loan->hasPlan()
                ? LoanSchedule::instalments($loan, $paid[(string) $loan->operation_id] ?? 0, $today)
                : ($loan->due_on ? [['no' => null, 'due_on' => $loan->due_on->toDateString(), 'amount' => $balance, 'paid' => 0, 'state' => '']] : []);

            foreach ($rows as $row) {
                if ($row['state'] === 'paid') {
                    continue;
                }

                $items[] = ['kind' => $loan->isTaken() ? 'taken' : 'given', 'pays' => $loan->isTaken(), 'what' => $loan->name, 'code' => $loan->code, 'who' => (string) $loan->party?->name,
                    'no' => $row['no'], 'of' => $row['no'] ? (int) $loan->instalment_count : null, 'due_on' => $row['due_on'], 'left' => $row['amount'] - $row['paid'],
                    'state' => match (true) {
                        $row['due_on'] < $today => 'late',
                        $row['paid'] > 0 => 'part',
                        $row['due_on'] <= $soon => 'due_soon',
                        default => 'upcoming',
                    },
                    'url' => route('panel.loans.show', $loan), 'pay_url' => $pay ? route('panel.loans.money', [$loan, 'action' => 'back']) : null];
            }
        }

        return $items;
    }

    /** Loans that are not settled, for people who may see loans. @return Collection<int, Loan> */
    public static function openLoans(): Collection
    {
        return Access::allows('core.ledger.loan.view') ? Loan::query()->active()->shown()->with('party')->orderBy('started_on')->get() : collect();
    }

    /**
     * What was paid toward the instalments of many loans, the way
     * Loans::paidTowardPlan() counts it for one: operation id => paisa.
     *
     * @param  Collection<int, Loan>  $loans
     * @return array<string, int>
     */
    public static function paidOnLoans(Collection $loans): array
    {
        if ($loans->isEmpty()) {
            return [];
        }

        $business = $loans->first()->business_id;
        $taken = $loans->filter->isTaken()->pluck('operation_id')->all();
        $out = [];
        $add = function ($rows) use (&$out) {
            foreach ($rows as $row) {
                $out[(string) $row->op] = ($out[(string) $row->op] ?? 0) + (int) $row->n;
            }
        };

        $own = fn (array $types, array $operations) => DB::table('vouchers as v')->where('v.business_id', $business)->where('v.status', Voucher::POSTED)->whereIn('v.voucher_type', $types)->whereIn('v.operation_id', $operations);
        $given = $loans->reject->isTaken()->pluck('operation_id')->all();

        $add($own(['loan_repayment'], $taken)->groupBy('v.operation_id')->selectRaw('v.operation_id as op, SUM(v.paid_paisa) as n')->get());
        $add($own(['loan_collected'], $given)->groupBy('v.operation_id')->selectRaw('v.operation_id as op, SUM(v.paid_paisa) as n')->get());
        $add($own(['loan_repayment'], $taken)->join('voucher_lines as l', 'l.voucher_id', '=', 'v.id')->where('l.line_kind', VoucherLine::CHARGE)
            ->groupBy('v.operation_id')->selectRaw('v.operation_id as op, SUM(l.amount_paisa) as n')->get());

        // দাদন set off against a sale or a purchase: a payment line on the loan's own account.
        $accounts = DB::table('accounts')->where('business_id', $business)->whereIn('code', $loans->map->accountCode()->unique()->values()->all())->pluck('id', 'code');

        foreach ($loans->groupBy(fn (Loan $l) => $l->accountCode()) as $code => $group) {
            $add(DB::table('voucher_lines as l')->join('vouchers as v', 'v.id', '=', 'l.voucher_id')->where('l.business_id', $business)->where('v.status', Voucher::POSTED)
                ->whereNotIn('v.voucher_type', [...Loans::VOUCHER_TYPES, 'opening_balance'])->where('l.line_kind', VoucherLine::PAYMENT)
                ->where('l.account_id', $accounts[$code] ?? null)->whereIn('l.operation_id', $group->pluck('operation_id')->all())
                ->groupBy('l.operation_id')->selectRaw('l.operation_id as op, SUM(l.amount_paisa) as n')->get());
        }

        return $out;
    }

    /**
     * Sums to pay and to come: what is late, and each of the next months
     * (this one first).
     *
     * @param  list<array<string, mixed>>  $items
     * @return array{late: array{pay: int, get: int, n: int}, months: array<string, array{pay: int, get: int}>}
     */
    public static function sums(array $items, ?string $today = null): array
    {
        $month = CarbonImmutable::parse($today ?? InstalmentSettings::today())->startOfMonth();
        $months = [];

        for ($i = 0; $i < (int) InstalmentSettings::get('months'); $i++) {
            $months[$month->addMonths($i)->format('Y-m')] = ['pay' => 0, 'get' => 0];
        }

        $late = ['pay' => 0, 'get' => 0, 'n' => 0];

        foreach ($items as $item) {
            $way = $item['pays'] ? 'pay' : 'get';
            $key = substr($item['due_on'], 0, 7);

            if ($item['state'] === 'late') {
                $late[$way] += $item['left'];
                $late['n']++;
            } elseif (isset($months[$key])) {
                $months[$key][$way] += $item['left'];
            }
        }

        return ['late' => $late, 'months' => $months];
    }
}
