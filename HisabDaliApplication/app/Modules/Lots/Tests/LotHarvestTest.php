<?php

namespace App\Modules\Lots\Tests;

use App\Models\Business;
use App\Models\Crop;
use App\Models\Operation;
use App\Models\Unit;
use App\Modules\Categories\Database\Seeders\ProductCategorySeeder;
use App\Modules\Crops\Database\Seeders\CropSeeder;
use App\Modules\Harvests\Models\Harvest;
use App\Modules\Harvests\Support\HarvestService;
use App\Modules\Ledger\Support\BusinessBooks;
use App\Modules\Lots\Models\Lot;
use App\Modules\Lots\Models\LotSplit;
use App\Modules\Lots\Support\LotException;
use App\Modules\Lots\Support\LotService;
use App\Modules\Lots\Support\LotSplits;
use App\Modules\Lots\Support\LotTracker;
use App\Modules\Stock\Support\StockService;
use App\Modules\Stock\Support\Stores;
use App\Modules\UnitConversions\Database\Seeders\UnitConversionSeeder;
use Database\Seeders\UnitSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * M08.02 Lot creation from harvests: a lot per harvest, kept on
 * correction, void on reversal, grade and moisture, split and its
 * reversal. Hand-written; not run in the build sandbox.
 */
class LotHarvestTest extends TestCase
{
    use RefreshDatabase;

    private Business $business;

    private array $owner;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->seed([UnitSeeder::class, UnitConversionSeeder::class, ProductCategorySeeder::class, CropSeeder::class]);
        $this->owner = $this->signInOwner('farm');
        $this->business = $this->owner['business'];
        BusinessBooks::setUp($this->business);
        LotTracker::forget();
    }

    private function unit(string $key): string
    {
        return Unit::where('key', $key)->value('id');
    }

    private function cycle(): Operation
    {
        $cycle = new Operation;
        $cycle->forceFill([
            'business_id' => $this->business->id,
            'operation_type' => Operation::CROP_CYCLE,
            'code' => 'CC-'.Str::upper(Str::random(4)),
            'title' => 'আমন ধান — বাড়ির পাশের জমি',
            'status' => 'active',
            'starts_on' => now()->subMonths(4)->toDateString(),
            'crop_id' => Crop::where('key', 'rice')->value('id'),
        ])->save();

        return $cycle;
    }

    private function harvest(Operation $cycle, array $changes = []): Harvest
    {
        return HarvestService::create($this->business, array_replace([
            'operation_id' => $cycle->id, 'line_role' => Harvest::MAIN, 'qty' => '600', 'unit_id' => $this->unit('kg'),
            'store_id' => Stores::ensureDefault($this->business)->id, 'harvested_on' => now('Asia/Dhaka')->toDateString(),
            'attributes' => ['grade' => 'a', 'moisture_pct' => '14.5'],
        ], $changes), userId: $this->owner['user']->id);
    }

    public function test_a_harvest_makes_a_lot_with_the_cycle_grade_and_moisture(): void
    {
        $cycle = $this->cycle();
        $harvest = $this->harvest($cycle)->fresh();
        $lot = Lot::withoutGlobalScope('business')->findOrFail($harvest->lot_id);

        $this->assertSame('harvest', $lot->source_type);
        $this->assertSame($cycle->id, $lot->operation_id);
        $this->assertSame($harvest->number, $lot->source_number);
        $this->assertSame('a', $lot->grade());
        $this->assertSame('14.5', $lot->moisture());
        $this->assertSame('600.000', (string) $lot->qty_balance);
    }

    public function test_a_correction_keeps_the_lot_number(): void
    {
        $cycle = $this->cycle();
        $old = $this->harvest($cycle)->fresh();

        $new = HarvestService::correct($old, ['qty' => '550', 'unit_id' => $this->unit('kg'), 'store_id' => $old->stock_location_id,
            'harvested_on' => now('Asia/Dhaka')->toDateString(), 'line_role' => Harvest::MAIN, 'operation_id' => $cycle->id], 'ওজন আবার মেপে দেখা হলো', $this->owner['user']->id);

        $lot = Lot::withoutGlobalScope('business')->findOrFail($old->lot_id);
        $this->assertSame($old->lot_id, $new->fresh()->lot_id);
        $this->assertSame('550.000', (string) $lot->qty_balance);
        $this->assertSame((string) $new->id, (string) $lot->source_ref_id);
        $this->assertSame(Lot::OPEN, $lot->status);
    }

    public function test_reversing_a_harvest_makes_its_lot_void(): void
    {
        $harvest = $this->harvest($this->cycle())->fresh();

        HarvestService::reverse($harvest, 'ভুল করে লেখা হয়েছিল', userId: $this->owner['user']->id);

        $lot = Lot::withoutGlobalScope('business')->findOrFail($harvest->lot_id);
        $this->assertSame(Lot::VOID, $lot->status);
        $this->assertSame(0, StockService::onHand($harvest->item_id));
    }

    public function test_grade_and_moisture_change_only_on_harvest_lots(): void
    {
        $harvest = $this->harvest($this->cycle())->fresh();
        $lot = Lot::withoutGlobalScope('business')->findOrFail($harvest->lot_id);

        $changes = LotService::updateGrade($lot, 'b', '13.0', (int) $lot->version);

        $this->assertSame(['grade' => 'b', 'moisture_pct' => '13.0'], $changes);
        $this->assertSame('b', $lot->fresh()->grade());
    }

    public function test_a_split_makes_a_new_lot_and_can_be_reversed(): void
    {
        $harvest = $this->harvest($this->cycle())->fresh();
        $lot = Lot::withoutGlobalScope('business')->findOrFail($harvest->lot_id);
        $store = Stores::ensureDefault($this->business);

        try {
            LotSplits::split($this->business, $lot, $store, '600', $this->unit('kg'));
            $this->fail('The whole lot cannot be split (MSG-M08.02-04).');
        } catch (LotException $e) {
            $this->assertSame(LotException::SPLIT_WHOLE, $e->reason);
        }

        $split = LotSplits::split($this->business, $lot, $store, '200', $this->unit('kg'), 'c', '18.0', userId: $this->owner['user']->id);
        $new = $split->toLot;

        $this->assertStringStartsWith('SA-', $split->number);
        $this->assertSame('400.000', (string) $lot->fresh()->qty_balance);
        $this->assertSame('200.000', (string) $new->qty_balance);
        $this->assertSame('c', $new->grade());
        $this->assertSame($lot->operation_id, $new->operation_id);
        $this->assertSame(600000, StockService::onHand($harvest->item_id));

        LotSplits::reverse($split, 'ভুল করে আলাদা করা হয়েছিল', userId: $this->owner['user']->id);

        $this->assertSame(LotSplit::REVERSED, $split->fresh()->status);
        $this->assertSame('600.000', (string) $lot->fresh()->qty_balance);
        $this->assertSame(Lot::VOID, $new->fresh()->status);
    }

    public function test_harvest_lot_pages(): void
    {
        $harvest = $this->harvest($this->cycle())->fresh();
        $lot = Lot::withoutGlobalScope('business')->findOrFail($harvest->lot_id);

        $this->get(route('panel.harvests.show', $harvest))->assertOk()->assertSee($lot->lot_no);
        $this->get(route('panel.lots.show', $lot))->assertOk()->assertSee($harvest->number);
        $this->get(route('panel.lots.grade', $lot))->assertOk();
        $this->get(route('panel.lots.split', $lot))->assertOk();

        $this->post(route('panel.lots.split_store', $lot), [
            'stock_location_id' => $harvest->stock_location_id, 'qty' => '১০০', 'unit_id' => $this->unit('kg'), 'grade' => 'b',
        ])->assertSessionHasNoErrors()->assertRedirect();

        $this->assertSame('500.000', (string) $lot->fresh()->qty_balance);
    }
}
