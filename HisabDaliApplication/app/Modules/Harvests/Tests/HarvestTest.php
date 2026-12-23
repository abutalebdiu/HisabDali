<?php

namespace App\Modules\Harvests\Tests;

use App\Models\Business;
use App\Models\Crop;
use App\Models\Operation;
use App\Models\Unit;
use App\Modules\Categories\Database\Seeders\ProductCategorySeeder;
use App\Modules\Crops\Database\Seeders\CropSeeder;
use App\Modules\EntityTypes\Database\Seeders\EntityTypeSeeder;
use App\Modules\Harvests\Models\Harvest;
use App\Modules\Harvests\Support\HarvestException;
use App\Modules\Harvests\Support\HarvestService;
use App\Modules\Ledger\Support\BusinessBooks;
use App\Modules\Ledger\Support\Posting;
use App\Modules\Stock\Models\StockLocation;
use App\Modules\Stock\Support\StockService;
use App\Modules\Stock\Support\Stores;
use App\Modules\UnitConversions\Database\Seeders\UnitConversionSeeder;
use Database\Seeders\UnitSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * M08.01 harvest entry, M08.03 where the harvest goes, BR-M13.07-07 value.
 * Hand-written; not run in the build sandbox.
 */
class HarvestTest extends TestCase
{
    use RefreshDatabase;

    private Business $business;

    private array $owner;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->seed([UnitSeeder::class, UnitConversionSeeder::class, ProductCategorySeeder::class, CropSeeder::class, EntityTypeSeeder::class]);
        $this->owner = $this->signInOwner('farm');
        $this->business = $this->owner['business'];
        BusinessBooks::setUp($this->business);
    }

    private function today(): string
    {
        return now()->toDateString();
    }

    private function unit(string $key): string
    {
        return Unit::where('key', $key)->value('id');
    }

    /** A rice cycle planned at 1,000 kg with ৳10,000 spent on it. */
    private function cycle(string $status = 'active', int $costPaisa = 1000000, ?string $plannedKg = '1000'): Operation
    {
        $cycle = new Operation;
        $cycle->forceFill([
            'business_id' => $this->business->id,
            'operation_type' => Operation::CROP_CYCLE,
            'code' => 'CC-'.Str::upper(Str::random(4)),
            'title' => 'বোরো ধান — পূর্বের জমি',
            'status' => $status,
            'starts_on' => now()->subMonths(4)->toDateString(),
            'crop_id' => Crop::where('key', 'rice')->value('id'),
            'planned_qty' => $plannedKg,
            'planned_qty_unit' => $plannedKg === null ? null : 'kg',
        ])->save();

        if ($costPaisa > 0) {
            Posting::post($this->business, now()->subMonth()->toDateString(), [
                '5110' => ['debit' => $costPaisa],
                '1010' => ['credit' => $costPaisa],
            ], ['type' => 'test_cost', 'id' => $cycle->id], dimensions: ['operation_id' => $cycle->id]);
        }

        return $cycle;
    }

    private function harvest(Operation $cycle, array $changes = []): Harvest
    {
        return HarvestService::create($this->business, array_replace([
            'operation_id' => $cycle->id, 'line_role' => Harvest::MAIN, 'qty' => '600', 'unit_id' => $this->unit('kg'),
            'store_id' => Stores::ensureDefault($this->business)->id, 'harvested_on' => $this->today(),
        ], $changes), userId: $this->owner['user']->id);
    }

    private function balance(string $code, ?string $operationId = null): int
    {
        $row = DB::table('ledger_lines')->join('accounts', 'accounts.id', '=', 'ledger_lines.account_id')
            ->where('ledger_lines.business_id', $this->business->id)->where('accounts.code', $code)
            ->when($operationId, fn ($q) => $q->where('ledger_lines.operation_id', $operationId))
            ->selectRaw('COALESCE(SUM(debit), 0) AS d, COALESCE(SUM(credit), 0) AS c')->first();

        return (int) $row->d - (int) $row->c;
    }

    public function test_a_main_crop_harvest_moves_its_share_of_the_cost_into_stock(): void
    {
        $cycle = $this->cycle();
        $harvest = $this->harvest($cycle);

        // 600 of 1,000 kg planned → 60% of ৳10,000.
        $this->assertSame(600000, (int) $harvest->amount_paisa);
        $this->assertStringStartsWith('HV-', $harvest->number);
        $this->assertSame(600000, $this->balance('1210'));
        $this->assertSame(-600000, $this->balance('5900', $cycle->id));
        $this->assertSame(600000, StockService::onHand($harvest->item_id));
        $this->assertSame('harvesting', $cycle->fresh()->status);
    }

    public function test_a_harvest_in_maund_is_kept_in_kg(): void
    {
        $harvest = $this->harvest($this->cycle(), ['qty' => '২০', 'unit_id' => $this->unit('maund')]);

        $this->assertSame(800000, StockService::onHand($harvest->item_id));
    }

    public function test_a_by_product_comes_in_at_zero_value_and_can_go_to_the_field(): void
    {
        $cycle = $this->cycle();
        $harvest = $this->harvest($cycle, ['line_role' => Harvest::BY_PRODUCT, 'item_name' => 'খড়', 'qty' => '1500', 'store_id' => null, 'to_field' => true]);

        $this->assertSame(0, (int) $harvest->amount_paisa);
        $this->assertSame('মাঠ', StockLocation::withoutGlobalScope('business')->find($harvest->stock_location_id)->name);
        $this->assertTrue($harvest->hasFlag('field_store_created'));
        $this->assertSame(0, $this->balance('5900', $cycle->id));
    }

    public function test_the_main_crop_cannot_be_entered_as_a_by_product(): void
    {
        $cycle = $this->cycle();
        $main = $this->harvest($cycle);

        try {
            $this->harvest($cycle, ['line_role' => Harvest::BY_PRODUCT, 'item_id' => $main->item_id]);
            $this->fail('Main crop accepted as a by-product.');
        } catch (HarvestException $e) {
            $this->assertSame(HarvestException::MAIN_AS_BYPRODUCT, $e->reason);
        }
    }

    public function test_a_closed_cycle_takes_no_harvest_online(): void
    {
        $cycle = $this->cycle('completed');

        try {
            $this->harvest($cycle);
            $this->fail('Harvest on a completed cycle was accepted.');
        } catch (HarvestException $e) {
            $this->assertSame(HarvestException::CYCLE_CLOSED, $e->reason);
        }
    }

    public function test_a_late_synced_harvest_on_a_closed_cycle_is_kept_at_zero_and_flagged(): void
    {
        $cycle = $this->cycle('completed');
        $harvest = HarvestService::create($this->business, [
            'operation_id' => $cycle->id, 'line_role' => Harvest::MAIN, 'qty' => '100', 'unit_id' => $this->unit('kg'),
            'harvested_on' => $this->today(),
        ], Posting::SYNC, $this->owner['user']->id);

        $this->assertTrue($harvest->hasFlag('after_completion'));
        $this->assertSame(0, (int) $harvest->amount_paisa);
    }

    public function test_reversing_a_harvest_takes_the_stock_and_the_value_back(): void
    {
        $cycle = $this->cycle();
        $harvest = $this->harvest($cycle);

        HarvestService::reverse($harvest, 'ভুল ওজন লেখা হয়েছিল', userId: $this->owner['user']->id);

        $this->assertTrue($harvest->fresh()->isReversed());
        $this->assertSame(0, StockService::onHand($harvest->item_id));
        $this->assertSame(0, $this->balance('1210'));
        $this->assertSame(0, $this->balance('5900', $cycle->id));
    }

    /** Batch 28: where only the owner takes entries back, neither the button nor the phone of a manager does. */
    public function test_only_the_owner_takes_a_harvest_back_where_the_farm_wants_it_so(): void
    {
        $harvest = $this->harvest($this->cycle());
        $this->business->forceFill(['settings' => ['reversal_needs_owner_approval' => true] + (array) $this->business->settings])->save();
        $manager = $this->signInStaff($this->business, 'manager');
        $this->openBusinessAs($manager, $this->business);
        $data = ['reason' => 'ভুল ওজন লেখা হয়েছিল'];
        $this->post(route('panel.harvests.reverse', $harvest), $data)->assertSessionHas('error', __('vouchers.owner_must_reverse'));

        try {
            (new \App\Modules\Sync\Support\Writers\HarvestWriter)('reverse', $this->business, $manager, $data, (string) Str::uuid(), $harvest);
            $this->fail('The phone of a manager may.');
        } catch (\App\Modules\Sync\Support\SyncWriteException $e) {
            $this->assertSame('FORBIDDEN', $e->code());
        }

        $this->assertFalse($harvest->fresh()->isReversed());
    }

    public function test_a_correction_makes_a_new_harvest_and_reverses_the_old_one(): void
    {
        $cycle = $this->cycle();
        $old = $this->harvest($cycle);

        $new = HarvestService::correct($old, ['qty' => '500', 'unit_id' => $this->unit('kg'), 'store_id' => $old->stock_location_id,
            'harvested_on' => $this->today(), 'line_role' => Harvest::MAIN, 'operation_id' => $cycle->id], 'ওজন আবার মেপে দেখা হলো', $this->owner['user']->id);

        $this->assertTrue($old->fresh()->isReversed());
        $this->assertSame($old->id, $new->ref_harvest_id);
        $this->assertSame(500000, StockService::onHand($new->item_id));
        $this->assertSame(500000, (int) $new->amount_paisa);   // 500 of 1,000 kg, the old harvest left out
    }

    public function test_more_than_150_percent_of_plan_asks_for_a_tick(): void
    {
        $cycle = $this->cycle();
        $this->harvest($cycle, ['qty' => '1400']);
        $item = Harvest::withoutGlobalScope('business')->where('operation_id', $cycle->id)->firstOrFail()->item;

        $this->assertNotNull(HarvestService::overPlan($this->business, $cycle, $item, 200000));
        $this->assertNull(HarvestService::overPlan($this->business, $cycle, $item, 50000));
    }

    public function test_harvest_pages_and_the_form_with_grade(): void
    {
        $cycle = $this->cycle();

        $this->get(route('panel.harvests.create'))->assertOk();
        $this->get(route('panel.harvests.create', ['cycle' => $cycle->id]))->assertOk();

        $this->post(route('panel.harvests.store'), [
            'operation_id' => $cycle->id, 'line_role' => Harvest::MAIN, 'qty' => '৫', 'unit_id' => $this->unit('maund'),
            'store_id' => Stores::ensureDefault($this->business)->id, 'harvested_on' => $this->today(),
            'attributes' => ['grade' => 'a', 'moisture_pct' => '14.5'],
        ])->assertSessionHasNoErrors()->assertRedirect();

        $harvest = Harvest::withoutGlobalScope('business')->where('operation_id', $cycle->id)->firstOrFail();
        $this->assertSame('a', $harvest->attributes['grade'] ?? null);

        $this->get(route('panel.harvests.index'))->assertOk()->assertSee($harvest->number);
        $this->get(route('panel.harvests.show', $harvest))->assertOk();
        $this->get(route('panel.harvests.correct', $harvest))->assertOk();
    }
}
