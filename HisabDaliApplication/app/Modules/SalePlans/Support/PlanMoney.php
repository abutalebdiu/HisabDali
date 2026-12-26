<?php

namespace App\Modules\SalePlans\Support;

use App\Models\Voucher;
use App\Modules\Instalments\Support\InstalmentMath;
use App\Modules\Reports\Support\ModuleSwitch;
use App\Modules\SalePlans\Models\SalePlan;
use App\Modules\Sales\Support\SalesBook;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * M63.05 What of a plan is paid and what is open, read from the books: what
 * is open on the sale is the sale's due less the collections set against it
 * and less what came back (as SalesBook::openSales says it, for many sales in
 * three queries). What is not open is laid over the instalments, the oldest
 * first. Added by hand (batch 38).
 */
final class PlanMoney
{
    /**
     * @param  iterable<SalePlan>  $plans  with sale
     * @return array<string, array{open: int, collected: int}> by plan
     */
    public static function opens(iterable $plans): array
    {
        $plans = collect($plans);

        if ($plans->isEmpty()) {
            return [];
        }

        $sales = $plans->pluck('voucher_id')->map(fn ($id) => (string) $id)->all();
        $collected = array_fill_keys($sales, 0);
        $papers = Voucher::query()->withoutGlobalScope('business')->whereIn('business_id', $plans->pluck('business_id')->unique()->all())->whereIn('voucher_type', SalesBook::CLOSERS)->where('status', Voucher::POSTED)
            ->whereIn('party_id', $plans->pluck('party_id')->unique()->all())->get(['id', 'meta']);

        foreach ($papers as $paper) {
            foreach ((array) $paper->metaValue('allocations', []) as $a) {
                if (isset($collected[$a['voucher_id'] ?? ''])) {
                    $collected[$a['voucher_id']] += (int) ($a['amount_paisa'] ?? 0);
                }
            }
        }

        $back = DB::table('vouchers')->where('voucher_type', 'sale_return')->where('status', Voucher::POSTED)->whereIn('ref_voucher_id', $sales)->groupBy('ref_voucher_id')->selectRaw('ref_voucher_id, sum(due_paisa) as paisa')->pluck('paisa', 'ref_voucher_id');

        return $plans->mapWithKeys(fn (SalePlan $p) => [(string) $p->getKey() => [
            'open' => $p->sale->status !== Voucher::POSTED ? 0 : max(0, (int) $p->sale->due_paisa - $collected[(string) $p->voucher_id] - (int) ($back[$p->voucher_id] ?? 0)),
            'collected' => $collected[(string) $p->voucher_id],
        ]])->all();
    }

    /**
     * @param  iterable<SalePlan>  $plans  with sale and rows
     * @return array<string, array{total: int, paid: int, open: int, late: int, late_n: int, next: ?array<string, mixed>, rows: list<array{no: int, due_on: string, amount: int, paid: int, left: int, state: string, days: int}>}> by plan
     */
    public static function of(iterable $plans, ?string $today = null): array
    {
        $today ??= PlanSettings::today();
        $opens = self::opens($plans);
        $out = [];

        foreach ($plans as $plan) {
            $total = (int) $plan->rows->sum('amount_paisa');
            $open = min($total, $opens[(string) $plan->getKey()]['open']);
            // Of a sale that is gone nothing is paid and nothing is open.
            $paid = $plan->state === SalePlan::ENDED ? 0 : $total - $open;
            $rows = self::lay($plan->rows->map(fn ($r) => ['no' => $r->no, 'due_on' => $r->due_on->toDateString(), 'amount' => $r->amount_paisa])->all(), $paid, $today);
            $unpaid = $plan->state === SalePlan::ENDED ? [] : array_values(array_filter($rows, fn (array $r) => $r['left'] > 0));
            $late = array_filter($unpaid, fn (array $r) => $r['state'] === 'late');
            $out[(string) $plan->getKey()] = ['total' => $total, 'paid' => $paid, 'open' => $plan->state === SalePlan::ENDED ? 0 : $open, 'late' => array_sum(array_column($late, 'left')), 'late_n' => count($late), 'next' => $unpaid[0] ?? null, 'rows' => $rows];
        }

        return $out;
    }

    /**
     * Unpaid instalments of customers, for the page of all instalments
     * (Instalments\Support\InstalmentBook::open), of the open business and for
     * people who may see them.
     *
     * @return list<array<string, mixed>>
     */
    public static function toCome(string $today): array
    {
        $business = CurrentBusiness::get();

        if ($business === null || ! Access::allows('commerce.phone_shop.plan.view')) {
            return [];
        }

        $plans = SalePlans::query($business)->where('state', SalePlan::ACTIVE)->with(['sale', 'rows', 'party:id,name'])->get();

        if ($plans->isEmpty() || ! ModuleSwitch::on($business, 'M63')) {
            return [];
        }

        $money = self::of($plans, $today);
        $items = [];

        foreach ($plans as $plan) {
            foreach ($money[(string) $plan->getKey()]['rows'] as $row) {
                if ($row['left'] > 0) {
                    $items[] = ['kind' => 'sold', 'pays' => false, 'what' => (string) __('instalments.kinds.sold'), 'code' => (string) $plan->sale->number, 'who' => (string) $plan->party->name, 'no' => $row['no'], 'of' => $plan->rows->count(), 'due_on' => $row['due_on'], 'left' => $row['left'],
                        'state' => $row['state'] === 'late' ? 'late' : ($row['paid'] > 0 ? 'part' : (in_array($row['state'], ['today', 'soon'], true) ? 'due_soon' : 'upcoming')), 'url' => $url = route('panel.sale_plans.show', $plan), 'pay_url' => Access::allows('commerce.phone_shop.plan.manage') ? $url.'#pay' : null];
                }
            }
        }

        return $items;
    }

    /** Money laid over the instalments, the oldest first. @param list<array{no: int, due_on: string, amount: int}> $rows @return list<array<string, mixed>> */
    public static function lay(array $rows, int $paid, string $today): array
    {
        $soon = CarbonImmutable::parse($today)->addDays((int) PlanSettings::get('soon_days'))->toDateString();

        foreach ($rows as &$row) {
            $row['paid'] = min($paid, $row['amount']);
            $row['left'] = $row['amount'] - $row['paid'];
            $paid -= $row['paid'];
            $row['state'] = match (true) {
                $row['left'] === 0 => 'paid', $row['due_on'] < $today => 'late', $row['due_on'] === $today => 'today', $row['due_on'] <= $soon => 'soon', default => 'coming'
            };
            $row['days'] = (int) CarbonImmutable::parse($row['due_on'])->diffInDays(CarbonImmutable::parse($today), false);
        }

        return $rows;
    }

    /** Equal instalments from a first day on; the last takes what rounding leaves. @return list<array{due_on: string, paisa: int}> */
    public static function rows(int $paisa, int $count, string $freq, string $first): array
    {
        $sums = InstalmentMath::equal($paisa, $count);

        return array_map(fn (string $day, int $sum) => ['due_on' => $day, 'paisa' => $sum], InstalmentMath::dates($first, $freq, 1, $count), $sums);
    }
}
