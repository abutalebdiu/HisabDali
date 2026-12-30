<?php

namespace App\Modules\FishSales\Tests;

use App\Models\Business;
use App\Models\BusinessModule;
use App\Modules\FishSales\Models\FishSale;
use App\Modules\FishSales\Models\FishSaleSlip;
use App\Modules\FishSales\Support\FishSaleException;
use App\Modules\FishSales\Support\FishSales;
use App\Modules\FishSales\Support\Slips;
use App\Modules\Livestock\Models\LivestockBatch;
use App\Modules\LivestockBooks\Tests\TradeSetup;
use Illuminate\Support\Str;

/** M85.04 A fish farm with ponds, harvests and slips for the tests. Added by hand (batch 47). */
trait FishSaleSetup
{
    use TradeSetup;

    protected function farmType(): string
    {
        return 'fish';
    }

    protected function livestockOn(Business $business): void
    {
        BusinessModule::query()->updateOrCreate(['business_id' => $business->id, 'module' => 'M85'], ['enabled' => true]);
    }

    /** One row of a harvest: cycle, kind (by name), kilos. @param array<string, mixed> $more @return array<string, mixed> */
    protected function fish(LivestockBatch $batch, ?string $kind, string $kg, array $more = []): array
    {
        return ['batch_id' => (string) $batch->id, 'kind_id' => $kind === null ? null : (string) $batch->kinds()->where('name', $kind)->value('id'), 'kg' => $kg] + $more;
    }

    /** @param list<array<string, mixed>> $rows @param array<string, mixed> $data */
    protected function harvest(string $kind, array $rows, array $data = []): FishSale
    {
        return FishSales::write($this->business, $data + ['form_key' => (string) Str::uuid(), 'kind' => $kind, 'done_on' => '2026-12-20', 'rows' => $rows, 'pay' => 'now', 'payment_account_id' => $this->account('1010')] + ($kind === 'arot' ? ['party_name' => 'হারুন আড়তদার'] : []), (string) $this->user->id);
    }

    /** @param list<array<string, mixed>> $rows in the order of the harvest @param array<string, mixed> $data */
    protected function slip(FishSale $sale, array $rows, array $data = []): FishSaleSlip
    {
        $ids = $sale->rows()->pluck('id')->map(fn ($id) => (string) $id)->all();

        return Slips::write($sale, $data + ['form_key' => (string) Str::uuid(), 'sold_on' => '2026-12-21', 'rows' => array_combine(array_slice($ids, 0, count($rows)), $rows), 'pay' => 'due', 'payment_account_id' => $this->account('1010')], (string) $this->user->id);
    }

    /** The code of the refusal of a harvest or slip, or null. */
    protected function no(\Closure $do): ?string
    {
        try {
            $do();
        } catch (FishSaleException $e) {
            $this->assertStringNotContainsString('fish_sales.', $e->userMessage());

            return $e->reason;
        }

        return null;
    }
}
