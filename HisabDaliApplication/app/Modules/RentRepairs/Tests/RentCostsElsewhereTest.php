<?php

namespace App\Modules\RentRepairs\Tests;

use App\Models\Account;
use App\Models\User;
use App\Modules\DataExports\Support\ExportSets;
use App\Modules\HomeMoney\Support\Receipts;
use App\Modules\Properties\Models\RentUnit;
use App\Modules\Properties\Tests\RentSetup;
use App\Modules\RentProfit\Support\HouseProfit;
use App\Modules\RentRepairs\Models\RentRepair;
use App\Modules\RentRepairs\Models\RentRepairPhoto;
use App\Modules\RentRepairs\Support\Costs;
use App\Modules\RentRepairs\Support\RepairPhotos;
use App\Modules\RentRepairs\Support\Repairs;
use App\Modules\RentTaxes\Support\Taxes;
use App\Modules\Tenants\Database\Seeders\RentDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M55.06 Repairs, costs and taxes of houses on the pages and in the jobs of other modules: expenses, export, deletion of the account, the demo. Added by hand (batch 34). */
class RentCostsElsewhereTest extends TestCase
{
    use RefreshDatabase;
    use RentSetup;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpRent();
    }

    private function account(string $code = '1010'): string
    {
        return (string) Account::query()->where('code', $code)->value('id');
    }

    public function test_a_cost_from_the_page_of_all_expenses_stands_with_the_house(): void
    {
        $house = (string) $this->house->getKey();
        $this->get('/panel/expenses/create')->assertOk()->assertSee('শাপলা ভবন');
        $this->post('/panel/expenses', ['voucher_date' => '2026-12-24', 'asset_id' => $house, 'lines' => [['account_id' => $this->account('5110'), 'amount' => '640'], ['account_id' => $this->account('5160'), 'amount' => '60']], 'payments' => [['account_id' => $this->account(), 'amount' => '700']]])->assertRedirect()->assertSessionHasNoErrors();
        $row = Costs::rows($this->rent, '2026-12-01', '2026-12-31')[0];
        $this->assertSame([700_00, $house, null], [$row['paisa'], $row['house_id'], $row['repair_id']]);
        // Several headings at once: shown here, put right there.
        $this->get('/panel/rent_costs/'.$row['id'].'/edit')->assertRedirect(route('panel.rent_costs.index'));
        $this->assertSame(700_00, HouseProfit::of($this->rent, '2026-12-01', '2026-12-31')['houses'][0]['sums']['cost']);
        // The entry of a repair opens on the general pages too.
        $mine = Costs::write($this->rent, ['kind' => 'guard', 'place' => $house, 'paisa' => 100_00, 'day' => '2026-12-24', 'account_id' => $this->account(), 'form_key' => (string) Str::uuid()], $this->rentUserId);
        $this->get('/panel/expenses/'.$mine->getKey())->assertOk();
        $this->get('/panel/expenses')->assertOk()->assertSee($mine->number);
    }

    public function test_the_own_copy_and_the_end_of_the_account(): void
    {
        $repair = Repairs::add($this->rent, ['place' => (string) $this->unit['A1']->getKey(), 'kind' => 'water', 'words' => 'গোপন কল', 'asked_on' => '2026-12-20', 'state' => 'open', 'payer' => 'owner'], $this->rentUserId);
        Costs::write($this->rent, ['paisa' => 100_00, 'day' => '2026-12-24', 'account_id' => $this->account(), 'form_key' => (string) Str::uuid()], $this->rentUserId, null, $repair);
        $photo = RepairPhotos::add($repair, UploadedFile::fake()->image('a.jpg', 200, 200), 'before', $this->rentUserId);
        Taxes::add($this->rent, ['house_id' => (string) $this->house->getKey(), 'kind' => 'land', 'year' => '1433', 'number' => 'KH-4321', 'parts' => [1 => ['due_on' => '2027-04-13', 'paisa' => 77700]]], $this->rentUserId);
        $sets = collect(ExportSets::business($this->rent->fresh())['sets'])->keyBy('key');
        $out = '';

        foreach (['rent_repairs', 'rent_repair_costs', 'rent_taxes', 'rent_tax_parts'] as $key) {
            $this->assertTrue($sets->has($key), $key);
            $out .= $sets[$key]['query']->get()->map(fn ($row) => ExportSets::clean($sets[$key], (array) $row, 'business'))->toJson(JSON_UNESCAPED_UNICODE);
        }

        foreach (['গোপন কল', 'KH-4321', '77700'] as $own) {
            $this->assertStringContainsString($own, $out);
        }

        $this->assertStringNotContainsString($photo->path, $out);
        $this->rent->forceFill(['status' => 'closed'])->save();
        Repairs::forget($this->rentUserId);
        $this->assertSame([null, 0, 1], [DB::table('rent_repairs')->value('data_enc'), RentRepairPhoto::query()->count(), $repair->fresh()->costs->count()]);
        Receipts::disk()->assertMissing($photo->path);
    }

    public function test_the_demo(): void
    {
        User::factory()->create(['mobile' => '+8801711000001']);
        $this->seed(RentDemoSeeder::class);
        $this->seed(RentDemoSeeder::class);
        $business = RentDemoSeeder::business();
        $n = fn (string $table) => DB::table($table)->where('business_id', $business->getKey())->count();
        $this->assertSame([3, 3, 1, 4, 2], [$n('rent_repairs'), $n('rent_repair_costs'), $n('rent_taxes'), $n('rent_tax_parts'), DB::table('rent_tax_parts')->where('business_id', $business->getKey())->whereNotNull('voucher_id')->count()]);
        $glass = RentRepair::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('payer', 'tenant')->with('tenancy')->sole();
        $this->assertSame((string) RentUnit::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('number', 'B1')->value('asset_id'), (string) $glass->tenancy->unit_id);
        $glass->isBilled() || $this->assertSame(1200_00, Repairs::forTenant($glass->tenancy)[0]['paisa']);
    }
}
