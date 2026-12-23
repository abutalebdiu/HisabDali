<?php

namespace App\Modules\FuelLogs\Tests;

use App\Models\Asset;
use App\Models\Business;
use App\Models\BusinessModule;
use App\Models\ProductCategory;
use App\Models\Unit;
use App\Modules\FuelLogs\Models\FuelFill;
use App\Modules\FuelLogs\Support\Fills;
use App\Modules\Items\Models\Item;
use App\Modules\Ledger\Support\Posting;
use App\Modules\Stock\Support\Adjustments;
use App\Modules\VehicleCosts\Tests\VehicleCostSetup;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

/** M40.02 The transport business of the vehicle costs with the fuel book on. It is 22 December 2026, 12:00. Added by hand (batch 25). */
trait FuelSetup
{
    use VehicleCostSetup {
        setUp as private costSetUp;
    }

    protected function setUp(): void
    {
        $this->costSetUp();
        $this->modules($this->business);
    }

    protected function modules(Business $business): void
    {
        foreach (['M37', 'M39', 'M40'] as $module) {
            BusinessModule::query()->updateOrCreate(['business_id' => $business->id, 'module' => $module], ['enabled' => true]);
        }

        $business->refresh();
        $this->freshAccess();
        $this->openBusinessAs($this->user, $business);
    }

    /**
     * A fill of diesel paid in cash, as Fills::write() takes it: "2026-12-10
     * 09:00", litres, km.
     *
     * @param  array<string, mixed>  $more
     */
    protected function fill(string $at, string|int|float $litres, ?float $km, array $more = [], ?Asset $vehicle = null): FuelFill
    {
        return Fills::write($vehicle ?? $this->cng, $more + ['form_key' => (string) Str::uuid(), 'at' => CarbonImmutable::parse($at, 'Asia/Dhaka'), 'kind' => 'diesel', 'qty' => (int) round((float) $litres * 1000), 'rate' => 10000, 'amount' => null, 'is_full' => true,
            'meter_broken' => $km === null, 'value' => $km, 'paid_by' => 'now', 'payment_account_id' => $this->account('1010'), 'confirm' => true], (string) $this->user->id);
    }

    /** What the page sends. @param array<string, mixed> $more @return array<string, mixed> */
    protected function fuelForm(array $more = []): array
    {
        return $more + ['form_key' => (string) Str::uuid(), 'asset_id' => (string) $this->cng->id, 'kind' => 'diesel', 'qty' => '20', 'amount' => '2100', 'full' => '1', 'value' => '12000', 'filled_on' => '2026-12-22', 'filled_time' => '10:00', 'paid_by' => 'now', 'payment_account_id' => $this->account('1010')];
    }

    protected function diesel(string $qty = '100', string $rate = '100'): Item
    {
        $unit = Unit::query()->where('key', 'litre')->value('id');
        $item = new Item;
        $item->forceFill(['business_id' => $this->business->id, 'item_type' => 'goods', 'name' => 'ডিজেল ড্রামে', 'category_id' => ProductCategory::query()->where('key', 'spare_parts')->value('id'), 'base_unit_id' => $unit, 'track_stock' => true, 'track_lots' => false])->save();
        Adjustments::create($this->business, 'adjust_in', ['item_id' => $item->id, 'store_id' => $this->store(), 'qty' => $qty, 'unit_id' => $unit, 'rate' => $rate, 'date' => '2026-12-01', 'reason' => 'পরীক্ষার তেল এলো'], Posting::ONLINE, $this->user->id);

        return $item->refresh();
    }

    protected function lastFill(): FuelFill
    {
        return FuelFill::query()->with('voucher')->orderByDesc('created_at')->orderByDesc('id')->firstOrFail();
    }
}
