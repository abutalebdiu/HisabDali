<?php

namespace App\Modules\CropReports\Tests;

use App\Models\Business;
use App\Models\Crop;
use App\Models\Operation;
use App\Models\Role;
use App\Models\Unit;
use App\Modules\Categories\Database\Seeders\ProductCategorySeeder;
use App\Modules\CropReports\Support\CropResults;
use App\Modules\Crops\Database\Seeders\CropSeeder;
use App\Modules\Harvests\Models\Harvest;
use App\Modules\Harvests\Support\HarvestService;
use App\Modules\Ledger\Support\BusinessBooks;
use App\Modules\Ledger\Support\Posting;
use App\Modules\Reports\Support\ReportPeriod;
use App\Modules\Reports\Support\ReportRegistry;
use App\Modules\Stock\Support\Stores;
use App\Modules\UnitConversions\Database\Seeders\UnitConversionSeeder;
use Database\Seeders\UnitSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * M23.01 Crop cost and yield (RPT-11), the cycle summary sheet (RPT-12)
 * and the registry declaration. Hand-written; not run in the build sandbox
 * (no vendor/). Storyline figures: ৳53,700.00 spent, 3,700 kg harvested,
 * so 53,700 × 40 ÷ 3,700 = ৳580.54 a maund (BR-M08.04-04 example).
 */
class CropResultsTest extends TestCase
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
        ReportRegistry::flush();
    }

    private function unit(string $key): string
    {
        return (string) Unit::where('key', $key)->value('id');
    }

    /** A rice cycle of this crop year with $costPaisa spent and $kg harvested. */
    private function cycle(int $costPaisa = 5370000, string $kg = '3700', string $status = 'harvesting'): Operation
    {
        $cycle = new Operation;
        $cycle->forceFill([
            'business_id' => $this->business->id,
            'operation_type' => Operation::CROP_CYCLE,
            'code' => 'CC-'.Str::upper(Str::random(4)),
            'title' => 'আমন ধান — বড় জমি',
            'status' => $status,
            'starts_on' => now()->subMonths(4)->toDateString(),
            'crop_id' => Crop::where('key', 'rice')->value('id'),
            'crop_year' => CropResults::currentCropYear(),
            'season_key' => 'kharif2',
            'area_dec' => '33.0000',
        ])->save();

        Posting::post($this->business, now()->subMonth()->toDateString(), [
            '5110' => ['debit' => $costPaisa],
            '1010' => ['credit' => $costPaisa],
        ], ['type' => 'test_cost', 'id' => $cycle->id], dimensions: ['operation_id' => $cycle->id]);

        HarvestService::create($this->business, [
            'operation_id' => $cycle->id, 'line_role' => Harvest::MAIN, 'qty' => $kg, 'unit_id' => $this->unit('kg'),
            'store_id' => Stores::ensureDefault($this->business)->id, 'harvested_on' => now()->toDateString(),
        ], userId: $this->owner['user']->id);

        return $cycle;
    }

    public function test_the_declaration_passes_the_registry_checks(): void
    {
        $mine = array_filter(ReportRegistry::errors(), fn (string $e) => str_contains($e, 'agri.harvest.'));

        $this->assertSame([], array_values($mine));
        $this->assertNotNull(ReportRegistry::find('agri.harvest.crop_results'));
        $this->assertNotNull(ReportRegistry::find('agri.harvest.cycle_summary'));
    }

    public function test_cost_per_maund_follows_the_storyline_formula(): void
    {
        // 5,370,000 paisa × 40,000 milli-kg ÷ 3,700,000 milli-kg = 58,054 paisa (half up).
        $this->assertSame(58054, CropResults::costPerUnit(5370000, 3700000, 40000));
    }

    public function test_the_owner_sees_yield_and_cost_per_maund(): void
    {
        $cycle = $this->cycle();

        $this->get(route('panel.reports.crop_results', ['crop_year' => 'all']))
            ->assertOk()
            ->assertSee($cycle->code)
            ->assertSee('৫৮০.৫৪')        // ৳580.54 a maund
            ->assertSee('৩,৭০০')          // 3,700 kg harvested
            ->assertDontSee(__('crop_reports.quantities_only'));
    }

    public function test_without_the_money_key_only_quantities_show_and_export_is_refused(): void
    {
        $this->cycle();
        // Data entry holds core.ledger.ledger.view in the template; take it away (FR-M08.04-17).
        $role = Role::withoutGlobalScope('business')->where('business_id', $this->business->id)->where('key', 'data_entry')->firstOrFail();
        $role->syncPermissions(array_values(array_diff($role->permissionKeys(), ['core.ledger.ledger.view'])));
        $this->signInStaff($this->business, 'data_entry');

        $this->get(route('panel.reports.crop_results', ['crop_year' => 'all']))
            ->assertOk()
            ->assertSee(__('crop_reports.quantities_only'))
            ->assertSee('৩,৭০০')
            ->assertDontSee('৫৮০.৫৪');

        $this->get(route('panel.reports.crop_results', ['crop_year' => 'all', 'export' => 'csv']))->assertForbidden();
    }

    public function test_the_owner_exports_a_csv(): void
    {
        $this->cycle();

        $response = $this->get(route('panel.reports.crop_results', ['crop_year' => 'all', 'export' => 'csv']));

        $response->assertOk();
        $this->assertStringContainsString('csv', (string) $response->headers->get('content-type'));
    }

    public function test_a_format_the_entry_does_not_offer_is_refused(): void
    {
        $this->cycle();

        $this->get(route('panel.reports.crop_results', ['crop_year' => 'all', 'export' => 'png']))->assertStatus(422);
    }

    public function test_the_summary_sheet_shows_the_cycle_and_hides_money_on_request(): void
    {
        $cycle = $this->cycle();

        $this->get(route('panel.reports.cycle_summary', ['cycle' => $cycle->id]))
            ->assertOk()
            ->assertSee($cycle->code)
            ->assertSee('৫৮০.৫৪');

        $this->get(route('panel.reports.cycle_summary', ['cycle' => $cycle->id, 'show_money' => 0]))
            ->assertOk()
            ->assertSee($cycle->code)
            ->assertDontSee('৫৮০.৫৪');
    }

    public function test_a_viewer_without_the_export_key_cannot_open_the_summary_sheet(): void
    {
        $cycle = $this->cycle();
        $this->signInStaff($this->business, 'data_entry');

        $this->get(route('panel.reports.cycle_summary', ['cycle' => $cycle->id]))->assertForbidden();
    }

    public function test_the_running_cycles_card_lists_a_growing_crop(): void
    {
        $cycle = $this->cycle(status: 'active');
        $entry = collect(ReportRegistry::all()['cards'])->firstWhere('key', 'agri.harvest.running_cycles');
        $provider = new $entry['provider'];

        $card = $provider->card($this->business, $this->owner['user'], ReportPeriod::make('this_month'), true);

        $this->assertStringContainsString($cycle->title, json_encode($card['rows'] ?? [], JSON_UNESCAPED_UNICODE));
    }
}
