<?php

namespace App\Modules\FishCycles\Tests;

use App\Models\Business;
use App\Modules\DataExports\Support\ExportSets;
use App\Modules\FishCycles\Database\Seeders\FishDemoSeeder;
use App\Modules\FishCycles\Models\FishStocking;
use App\Modules\FishCycles\Support\Cycles;
use App\Modules\FishPonds\Support\Leases;
use App\Modules\FishPonds\Support\Ponds;
use App\Modules\Livestock\Support\Heads;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M85 The demo farm stands once, the first page of a fish farm, fry of the own hatchery, the data in the export. Added by hand (batch 47). */
class FishDemoTest extends TestCase
{
    use FishSetup;
    use RefreshDatabase;

    public function test_the_demo_farm_stands_once(): void
    {
        $this->seed(FishDemoSeeder::class);
        $this->assertNull(FishDemoSeeder::business());
        $this->user->forceFill(['mobile' => '+8801711000001'])->save();
        $this->seed(FishDemoSeeder::class);
        $farm = FishDemoSeeder::business();
        $this->assertInstanceOf(Business::class, $farm);
        $state = fn () => [Ponds::all($farm)->count() >= 4, Cycles::running($farm)->count(), Leases::all($farm)->count(), DB::table('livestock_records')->where('business_id', $farm->id)->count(), DB::table('vouchers')->where('business_id', $farm->id)->count()];
        $before = $state();
        // Two leases since batch 48: the cycle that is over (FishProfitDemo) has one of its own.
        $this->assertSame([true, 3, 2], array_slice($before, 0, 3));
        $this->assertGreaterThan(100, Cycles::running($farm)->sum(fn ($b) => Cycles::inWater($b) ?? 0));
        $this->seed(FishDemoSeeder::class);
        $this->assertSame($before, $state());
        $this->assertSame(0, (int) DB::table('ledger_lines')->where('business_id', $farm->id)->selectRaw('sum(debit) - sum(credit) as net')->value('net'));
    }

    public function test_the_first_page_of_a_fish_farm(): void
    {
        $this->clean($this->get(route('panel.home')))->assertSee('পোনা ছাড়া লিখুন')->assertSee(route('panel.fish_cycles.create'), false);
        $batch = $this->stocked();
        \App\Modules\Livestock\Support\Records::write($batch->unit, $batch, 'feed', ['form_key' => (string) Str::uuid(), 'done_on' => '2026-12-22', 'qty' => 12.5, 'unit' => 'kg', 'kg' => 12.5, 'source' => 'none'], (string) $this->user->id);
        \App\Modules\Livestock\Support\Records::write($batch->unit, $batch, 'death', ['form_key' => (string) Str::uuid(), 'done_on' => '2026-12-18', 'heads' => 7], (string) $this->user->id);
        Leases::create($this->business, ['form_key' => (string) Str::uuid(), 'ponds' => [(string) $batch->livestock_unit_id], 'party_name' => 'রমজান', 'from_on' => '2026-01-10', 'to_on' => '2027-12-31', 'first_due_on' => '2027-01-10', 'freq' => 'yearly', 'timing' => 'advance', 'amount_paisa' => 4567800], (string) $this->user->id);
        $this->clean($this->get(route('panel.home')))->assertSee('১২.৫ কেজি')->assertSee('৪৫,৬৭৮');
        // Who may not see leases sees no sum of one.
        $this->signInStaff($this->business, 'data_entry');
        $this->get(route('panel.home'))->assertOk()->assertDontSee('৪৫,৬৭৮');
    }

    public function test_fry_of_the_own_hatchery_come_without_money_and_go_back(): void
    {
        if (! class_exists(\App\Modules\Hatchery\Support\FromHatchery::class)) {
            $this->markTestSkipped('No hatchery yet.');
        }

        \App\Modules\Hatchery\Database\Seeders\HatcheryDemo::fill($this->business, (string) $this->user->id);
        $lots = Cycles::lots($this->business);
        $lot = (string) array_key_first($lots);
        $left = fn () => Cycles::lots($this->business)[$lot]['left'];
        $had = $left();
        $vouchers = DB::table('vouchers')->count();
        $this->clean($this->get(route('panel.fish_cycles.create', ['origin' => 'own'])))->assertSee($lots[$lot]['label']);
        $form = ['form_key' => (string) Str::uuid(), 'pond' => 'বড় পুকুর', 'starts_on' => '2026-12-20', 'origin' => 'own', 'rows' => [['hatch_lot_id' => $lot, 'heads' => '৫০০০', 'worth' => '3000']]];
        $this->post(route('panel.fish_cycles.store'), $form)->assertSessionHasNoErrors()->assertRedirect();
        $batch = Cycles::running($this->business)->sole();
        $row = FishStocking::query()->sole()->rows->sole();
        $this->assertSame([5000, $had - 5000, 300000, $lots[$lot]['species'], $vouchers], [Heads::of($batch)->alive, $left(), $row->own_value_paisa, $row->name, DB::table('vouchers')->count()]);
        $this->assertNotNull($row->hatch_move_id);
        $this->clean($this->get(route('panel.fish_cycles.show', $batch)));

        // More than there is.
        $this->from(route('panel.fish_cycles.more', $batch))->post(route('panel.fish_cycles.stock', $batch), ['form_key' => (string) Str::uuid(), 'done_on' => '2026-12-21', 'origin' => 'own', 'rows' => [['hatch_lot_id' => $lot, 'heads' => (string) $had]]])->assertSessionHas('error');
        $this->assertSame(5000, Heads::of($batch)->alive);

        Cycles::unstock(FishStocking::query()->sole(), 'ভুল লেখা হয়েছে', (string) $this->user->id);
        $this->assertSame([0, $had], [Heads::of($batch)->alive, $left()]);
    }

    public function test_the_data_of_ponds_and_cycles_are_in_the_export(): void
    {
        $this->stocked();
        $sets = collect(ExportSets::business($this->business)['sets'])->keyBy('table');

        foreach (['fish_ponds', 'fish_leases', 'fish_lease_ponds', 'fish_cycles', 'fish_stockings', 'fish_stocking_rows', 'fish_moves', 'fish_move_rows'] as $table) {
            $this->assertArrayHasKey($table, $sets->all());
        }

        $this->assertSame(2, (clone $sets['fish_stocking_rows']['query'])->count());
    }
}
