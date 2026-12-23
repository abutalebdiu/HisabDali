<?php

namespace App\Modules\TravelCosts\Tests;

use App\Modules\Parties\Models\Party;
use App\Modules\TravelBookings\Tests\BookingSetup;
use App\Modules\TravelCosts\Models\TravelCost;
use App\Modules\TravelCosts\Models\TravelCostBack;
use App\Modules\TravelCosts\Support\CostException;
use App\Modules\TravelCosts\Support\Costs;
use App\Modules\TravelCosts\Support\Profit;
use App\Modules\TravelPackages\Models\TravelGroup;
use App\Modules\TravelPackages\Support\Groups;
use App\Modules\Vouchers\Support\VoucherException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** M44.05 The travel agency of BookingSetup with a hotel agent as supplier. Added by hand (batch 28). */
trait CostSetup
{
    use BookingSetup;

    protected Party $hotel;

    protected function me(): string
    {
        return (string) $this->agencyOwner->getKey();
    }

    /** Hotel ৳1,00,000 owed to the agent, unless told otherwise. @param array<string, mixed> $more as Costs::add */
    protected function cost(array $more = [], ?TravelGroup $group = null): TravelCost
    {
        $this->hotel ??= $this->travelCustomer('হারাম হোটেল এজেন্ট', '+8801722000111', 'supplier');

        return Costs::add($group ?? $this->group, $more + ['kind' => 'stay', 'what' => 'মক্কার হোটেল', 'party_id' => (string) $this->hotel->getKey(), 'total_paisa' => 10000000, 'account_id' => $this->cash(), 'day' => now('Asia/Dhaka')->toDateString(), 'form_key' => (string) Str::uuid()], $this->me());
    }

    protected function costBack(TravelCost $cost, int $back, int $lost = 0, ?string $account = null, ?string $key = null): TravelCostBack
    {
        return Costs::back($cost, $back * 100, $lost * 100, $account, now('Asia/Dhaka')->toDateString(), null, $key ?? (string) Str::uuid(), $this->me());
    }

    protected function leave(): void
    {
        $this->travelClock('2027-03-10 09:00');
        $this->group = Groups::move($this->group->fresh(), TravelGroup::TRAVELLING, $this->me())->load(['operation', 'package']);
    }

    protected function setBack(): void
    {
        $this->group = Groups::move($this->group->fresh(), TravelGroup::ACTIVE, $this->me())->load(['operation', 'package']);
    }

    /** @return array<string, int|null> */
    protected function profit(bool $air = true): array
    {
        return Profit::of([$this->group->fresh()], $air)[(string) $this->group->getKey()];
    }

    /** 1160, 5961, 5962, 5963, 5964 of the group and 2010 of all, in taka. @param array{0: int, 1: int, 2: int, 3: int, 4: int, 5: int} $taka */
    protected function assertCosts(array $taka, string $when = ''): void
    {
        $op = (string) $this->group->operation_id;
        $this->assertEquals($taka, [...array_map(fn (string $c) => $this->ledger($c, $op), ['1160', '5961', '5962', '5963', '5964']), $this->ledger('2010')], $when);
        $all = DB::table('ledger_lines')->where('business_id', $this->agency->getKey())->selectRaw('coalesce(sum(debit), 0) as d, coalesce(sum(credit), 0) as c')->first();
        $this->assertSame((int) $all->d, (int) $all->c);
    }

    /** @param \Closure(): mixed $do */
    protected function costRefused(string $reason, \Closure $do): void
    {
        try {
            $do();
        } catch (CostException $e) {
            $this->assertSame($reason, $e->reason);
            $this->assertStringNotContainsString('travel_costs.', $e->userMessage());

            return;
        } catch (VoucherException $e) {
            $this->assertStringContainsString($reason, $e->codeKey);
            $this->assertStringNotContainsString('travel_costs.', $e->getMessage());

            return;
        }

        $this->fail('not refused: '.$reason);
    }
}
