<?php

namespace App\Modules\RentBills\Support;

use App\Models\Business;
use App\Modules\RentBills\Models\RentBill;
use App\Modules\RentCharges\Support\ChargeBook;
use App\Modules\RentMoney\Support\RentBooks;
use App\Modules\RentRepairs\Support\Repairs;
use App\Modules\Tenants\Models\RentTenancy;
use App\Modules\Tenants\Support\Tenancies;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/** M55.03 The month of all tenants on one page: who has a bill, what is paid of it, and what waits to be made. It only reads. Added by hand (batch 34). */
final class MonthSheet
{
    /**
     * One row for each tenant of the month, also who came or left within it,
     * by house and unit; extra bills stand under their tenant.
     *
     * @return Collection<int, object{tenancy: RentTenancy, state: string, bill: ?RentBill, left: int, due: int, p: ?array<string, mixed>, extra: list<array{bill: RentBill, left: int}>}> state: waits, needs, paid, part, open
     */
    public static function rows(Business $business, string $month, ?string $house = null): Collection
    {
        $first = CarbonImmutable::parse($month.'-01');
        $all = Tenancies::query($business)->where('from_on', '<=', $first->endOfMonth()->toDateString())->where(fn ($q) => $q->whereNull('until_on')->orWhere('until_on', '>=', $first->toDateString()))->with(['party', 'unit.house', 'agreements.rents'])->get()
            ->filter(fn (RentTenancy $t) => $house === null || (string) $t->unit->house_id === $house)
            ->sort(fn (RentTenancy $a, RentTenancy $b) => strnatcasecmp($a->unit->house->name.' '.$a->unit->number, $b->unit->house->name.' '.$b->unit->number) ?: strcmp($a->from_on->toDateString(), $b->from_on->toDateString()) ?: strcmp((string) $a->party?->name, (string) $b->party?->name))->values();

        if ($all->isEmpty()) {
            return collect();
        }

        $bills = RentBills::query($business)->live()->where('month', $month)->whereIn('tenancy_id', $all->modelKeys())->with('voucher')->orderBy('created_at')->get()->groupBy('tenancy_id');
        $accounts = RentBills::accounts($business);
        $left = [];

        foreach ($accounts as $account) {
            foreach ($account['open'] as $o) {
                $left[(string) $o['bill']->getKey()] = $o['left'];
            }
        }

        $book = new ChargeBook($business, $month, $all->pluck('unit_id')->unique()->values()->all());
        $repairs = Repairs::forTenants((string) $business->getKey(), $all->modelKeys());

        return $all->map(function (RentTenancy $t) use ($bills, $left, $accounts, $book, $repairs, $month) {
            $own = $bills[(string) $t->getKey()] ?? collect();
            $bill = $own->firstWhere('kind', RentBill::MONTH);
            $rest = $bill === null ? 0 : ($left[(string) $bill->getKey()] ?? 0);
            $p = $bill === null ? Proposal::for($t, $month, $book, repairs: $repairs[(string) $t->getKey()] ?? []) : null;

            return (object) ['tenancy' => $t, 'bill' => $bill, 'left' => $rest, 'due' => $accounts[RentBooks::key($t)]['due'] ?? 0, 'p' => $p, 'extra' => $own->where('kind', '<>', RentBill::MONTH)->map(fn (RentBill $b) => ['bill' => $b, 'left' => $left[(string) $b->getKey()] ?? 0])->values()->all(),
                'state' => match (true) {
                    $bill === null => $p['needs'] === [] && $p['total'] > 0 ? 'waits' : 'needs',
                    $rest === 0 => 'paid',
                    default => $rest < $bill->paisa() ? 'part' : 'open',
                }];
        })->values();
    }

    /** @param Collection<int, object> $rows @return array{billed: int, left: int, paid: int, bills: int} */
    public static function sums(Collection $rows): array
    {
        $billed = (int) $rows->sum(fn (object $r) => ($r->bill?->paisa() ?? 0) + array_sum(array_map(fn (array $e) => $e['bill']->paisa(), $r->extra)));
        $left = (int) $rows->sum(fn (object $r) => $r->left + array_sum(array_column($r->extra, 'left')));

        return ['billed' => $billed, 'left' => $left, 'paid' => $billed - $left, 'bills' => $rows->filter(fn (object $r) => $r->bill !== null)->count()];
    }

    /**
     * A bill that is made, as a proposal to change: its lines as they are, and
     * what could be added (a reading since then, a repair).
     *
     * @return array<string, mixed> as Proposal::for(); charges and repairs carry "now", what stands on the bill
     */
    public static function again(RentBill $bill, Business $business): array
    {
        $p = Proposal::for($bill->tenancy, $bill->month, new ChargeBook($business, $bill->month, [(string) $bill->tenancy->unit_id]), $bill->kind);
        $c = $bill->content();
        $own = collect($c['lines']);
        $rent = $own->firstWhere('kind', 'rent');
        $on = $own->filter(fn (array $l) => isset($l['charge']))->map(fn (array $l) => $l + ['key' => $l['reading'] ?? $l['charge'], 'now' => (int) $l['paisa'], 'need' => null, 'note' => null])->values();
        $keys = $on->pluck('key')->all();
        $more = array_values(array_filter($p['lines'], fn (array $l) => ! in_array($l['key'], $keys, true) && ! ($l['need'] === 'reading' && $on->contains('charge', $l['charge']))));
        $repairs = $own->where('kind', 'repair')->map(fn (array $l) => ['id' => $l['repair'], 'words' => $l['words'], 'paisa' => (int) $l['paisa'], 'now' => (int) $l['paisa']])->values()->all();

        return array_replace($p, ['lines' => [...$on->all(), ...array_map(fn (array $l) => $l + ['now' => 0], $more)], 'repairs' => [...$repairs, ...array_map(fn (array $r) => $r + ['now' => 0], array_values(array_filter($p['repairs'], fn (array $r) => ! in_array($r['id'], array_column($repairs, 'id'), true))))],
            'rent_now' => $rent === null ? null : (int) $rent['paisa'] + $c['less'], 'free' => $own->firstWhere('kind', 'free'), 'less' => $c['less'], 'less_words' => $c['less_words'], 'words' => $c['words'], 'due_on' => $bill->due_on->toDateString(), 'day' => $bill->voucher->voucher_date->toDateString()]);
    }
}
