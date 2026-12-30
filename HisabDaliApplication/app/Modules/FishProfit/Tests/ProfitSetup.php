<?php

namespace App\Modules\FishProfit\Tests;

use App\Models\Voucher;
use App\Modules\FishCycles\Support\Cycles;
use App\Modules\FishCycles\Support\Moves;
use App\Modules\FishCycles\Tests\FishSetup;
use App\Modules\FishDaily\Support\BeforeFish;
use App\Modules\FishDaily\Support\PondCosts;
use App\Modules\FishPonds\Support\Leases;
use App\Modules\FishProfit\Support\FarmProfit;
use App\Modules\FishSales\Models\FishSale;
use App\Modules\FishSales\Support\FishSales;
use App\Modules\FishSales\Support\Slips;
use App\Modules\IncomeExpense\Support\CategoryVouchers;
use App\Modules\Livestock\Models\LivestockBatch;
use App\Modules\Livestock\Models\LivestockUnit;
use App\Modules\Livestock\Support\Records;
use Illuminate\Support\Str;

/** M85.06 A farm with two cycles in one pond on a lease and a nursery, every sum worked out by hand. Today is 22 December 2026. Added by hand (batch 48). */
trait ProfitSetup
{
    use FishSetup;

    protected function me(): string
    {
        return (string) $this->user->id;
    }

    protected function k(): string
    {
        return (string) Str::uuid();
    }

    /** @param array<string, mixed> $data */
    protected function wrote(LivestockUnit|LivestockBatch $of, string $kind, string $day, array $data): void
    {
        $batch = $of instanceof LivestockBatch ? $of : null;
        Records::write($batch?->unit ?? $of, $batch, $kind, $data + ['form_key' => $this->k(), 'done_on' => $day], $this->me());
    }

    /** Feed: kilos, and what was paid for it. */
    protected function fed(LivestockBatch $batch, string $day, float $kg, int $paisa = 0): void
    {
        $this->wrote($batch, 'feed', $day, ['name' => 'মাছের খাবার', 'qty' => $kg, 'unit' => 'kg', 'kg' => $kg] + $this->bought($paisa));
    }

    /** @return array<string, mixed> */
    protected function bought(int $paisa): array
    {
        return $paisa < 1 ? ['source' => 'none'] : ['source' => 'bought', 'cost_paisa' => $paisa, 'pay' => 'now', 'payment_account_id' => $this->account('1010')];
    }

    /** @param list<array<string, mixed>> $rows @param array<string, mixed> $data */
    protected function began(LivestockUnit $pond, string $day, array $rows, array $data = []): LivestockBatch
    {
        return Cycles::start($this->business, $data + ['form_key' => $this->k(), 'unit_id' => (string) $pond->id, 'starts_on' => $day, 'origin' => 'bought', 'pay' => 'now', 'payment_account_id' => $this->account('1010'), 'rows' => $rows], $this->me());
    }

    /** @param list<array<string, mixed>> $rows @param array<string, mixed> $data */
    protected function harvest(string $kind, string $day, array $rows, array $data = []): FishSale
    {
        return FishSales::write($this->business, $data + ['form_key' => $this->k(), 'kind' => $kind, 'done_on' => $day, 'rows' => $rows, 'pay' => 'now', 'payment_account_id' => $this->account('1010')] + ($kind === 'arot' ? ['party_name' => 'হারুন আড়তদার'] : []), $this->me());
    }

    /** @return array<string, mixed> */
    protected function out(LivestockBatch $b, string $kind, string $kg, int $pieces, array $more = []): array
    {
        return ['batch_id' => (string) $b->id, 'kind_id' => $this->kind($b, $kind), 'kg' => $kg, 'pieces' => $pieces] + $more;
    }

    protected function pondCost(LivestockUnit $pond, string $day, string $kind, int $paisa): Voucher
    {
        return PondCosts::write($this->business, ['form_key' => $this->k(), 'done_on' => $day, 'kind' => $kind, 'cost_paisa' => $paisa, 'ponds' => [(string) $pond->id], 'pay' => 'now', 'payment_account_id' => $this->account('1010')], $this->me());
    }

    protected function moved(LivestockBatch $from, LivestockUnit $to, string $day, int $heads, ?float $kg = null): LivestockBatch
    {
        $move = Moves::write($from->fresh(['unit.asset', 'operation', 'kinds']), ['form_key' => $this->k(), 'to_unit_id' => (string) $to->id, 'done_on' => $day, 'rows' => [['kind_id' => (string) $from->kinds()->value('id'), 'heads' => $heads, 'kg' => $kg]]], $this->me());

        return Cycles::find($this->business, (string) $move->to_batch_id);
    }

    /** @return array<string, mixed> */
    protected function cycleOf(LivestockBatch $batch): array
    {
        return FarmProfit::of($this->business)->cycles[(string) $batch->id];
    }

    /** One finished cycle, and in the same pond after 20 empty days one that began with fish of the nursery. @return array{one: LivestockBatch, two: LivestockBatch, nursery: LivestockBatch, sale: FishSale} */
    protected function farm(): array
    {
        $pond = $this->water('উত্তর পুকুর', 33);
        $small = $this->water('নার্সারি', 10);
        // ৳3,650 for 365 days: ৳10 a day.
        $lease = Leases::create($this->business, ['form_key' => $this->k(), 'ponds' => [(string) $pond->id], 'party_name' => 'রমজান আলী', 'from_on' => '2026-01-01', 'to_on' => '2026-12-31', 'freq' => 'yearly', 'timing' => 'advance', 'amount_paisa' => 365000, 'remind_days' => 30], $this->me());
        Leases::pay($lease, ['form_key' => $this->k(), 'day' => '2026-12-05', 'due' => '2026-01-01', 'amount_paisa' => 365000, 'pay' => 'now', 'payment_account_id' => $this->account('1010')], $this->me());

        $this->wrote($pond, 'water', '2026-08-25', ['work' => 'lime', 'name' => 'চুন'] + $this->bought(50000));
        $one = $this->began($pond, '2026-09-01', [['name' => 'রুই', 'heads' => 1000, 'kg' => 10, 'amount_paisa' => 300000]], ['transport_paisa' => 20000]);
        BeforeFish::join($one, $this->me());
        $this->fed($one, '2026-09-10', 100, 500000);
        $this->fed($one, '2026-10-01', 50);
        $this->wrote($one, 'treatment', '2026-10-02', ['name' => 'ঔষধ'] + $this->bought(10000));
        $this->wrote($one, 'water', '2026-10-02', ['work' => 'lime', 'name' => 'চুন'] + $this->bought(5000));
        $this->wrote($one, 'death', '2026-10-03', ['heads' => 100]);
        $sale = $this->harvest('arot', '2026-10-29', [$this->out($one, 'রুই', '100', 800)], ['costs' => ['net' => 10000, 'labour' => 20000], 'cost_account_id' => $this->account('1010')]);
        $this->harvest('home', '2026-10-29', [$this->out($one, 'রুই', '10', 100)]);
        Cycles::finish($one->fresh(['unit.asset', 'operation', 'kinds']), '2026-10-30', [], $this->me());
        // The slip came after the end: 96 of the 100 kilos at ৳200, 3% commission, ৳50 for ice.
        Slips::write($sale, ['form_key' => $this->k(), 'sold_on' => '2026-11-05', 'rows' => [(string) $sale->rows()->value('id') => ['kg' => '96', 'rate_paisa' => 20000, 'rate_by' => 'kg']], 'commission_pct' => '3', 'kept' => ['ice' => 5000], 'pay' => 'due', 'payment_account_id' => $this->account('1010')], $this->me());
        $bill = $this->pondCost($pond, '2026-11-10', 'power', 70000);
        BeforeFish::say($one->fresh(['unit.asset', 'operation']), [], [(string) $bill->id], $this->me());

        $nursery = $this->began($small, '2026-11-01', [['name' => 'রুই', 'heads' => 5000, 'amount_paisa' => 200000]]);
        $this->fed($nursery, '2026-11-05', 20, 100000);
        $this->wrote($nursery, 'death', '2026-11-06', ['heads' => 1000]);
        $two = $this->moved($nursery, $pond, '2026-11-20', 1000, 20);
        $this->fed($nursery, '2026-11-25', 10, 60000);
        $this->fed($two, '2026-12-01', 30, 150000);
        $this->wrote($two, 'weight', '2026-12-20', ['qty' => 0.05, 'sample' => 20]);

        // Electricity of the house: on no pond.
        CategoryVouchers::record($this->business, 'expense', ['voucher_date' => '2026-12-10', 'lines' => [['account_id' => $this->account('5290'), 'amount_paisa' => 30000]], 'payments' => [['account_id' => $this->account('1010'), 'amount_paisa' => 30000]]], $this->me());

        return ['one' => $one, 'two' => $two, 'nursery' => $nursery, 'sale' => $sale];
    }
}
