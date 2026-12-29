<?php

namespace App\Modules\BakeSupplies\Tests;

use App\Modules\BakeOrders\Tests\OrderSetup;
use App\Modules\BakeSupplies\Models\BakeOutlet;
use App\Modules\BakeSupplies\Models\BakeSupply;
use App\Modules\BakeSupplies\Support\Outlets;
use App\Modules\BakeSupplies\Support\Supplies;
use App\Modules\BakeSupplies\Support\SupplyBook;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** M67.04 The sweet shop with a tea stall that takes 100 rasgulla (18 taka each there, 20 in the shop) and an own outlet. Added by hand (batch 40). */
trait SupplySetup
{
    use OrderSetup {
        setUp as setUpOrders;
    }

    protected BakeOutlet $stall;

    protected BakeOutlet $branch;

    protected function setUp(): void
    {
        $this->setUpOrders();
        $this->stall = Outlets::add($this->business, ['kind' => 'shop', 'party_name' => 'Tea Stall', 'party_mobile' => '+8801811111111', 'credit_days' => 7], $this->by());
        $this->branch = Outlets::add($this->business, ['kind' => 'own', 'store_name' => 'Station Branch'], $this->by());
        Outlets::setGoods($this->business, $this->stall, '2027-01-08', [$this->goods['rasgulla'] => ['usual' => true, 'price' => 1800]], $this->by());
    }

    /** @param array<string, array{0?: string, 1?: string, 2?: bool}> $goods key => [given, back, spoiled] @param array<string, mixed> $more */
    protected function give(BakeOutlet $outlet, array $goods, array $more = [], ?string $by = null): BakeSupply
    {
        $rows = [];

        foreach ($goods as $key => $g) {
            $rows[$this->goods[$key]] = ['give' => $g[0] ?? null, 'back' => $g[1] ?? null, 'waste' => $g[2] ?? false];
        }

        return Supplies::save($this->business, $outlet, $more + ['form_key' => (string) Str::uuid(), 'day' => now('Asia/Dhaka')->toDateString(), 'goods' => $rows], $by ?? $this->by());
    }

    protected function stallOwes(): int
    {
        return $this->debt((string) $this->stall->party_id);
    }

    /** In one store, in thousandths. */
    protected function at(BakeOutlet|string $where, string $key): int
    {
        return (int) round(1000 * (float) DB::table('stock_balances')->where('stock_location_id', $where instanceof BakeOutlet ? $where->stock_location_id : $where)->where('item_id', $this->goods[$key])->value('qty_base'));
    }

    /** @return array<string, int> */
    protected function account(string $from = '2027-01-01', string $to = '2027-01-31'): array
    {
        return SupplyBook::account($this->business, $this->stall, $from, $to);
    }
}
