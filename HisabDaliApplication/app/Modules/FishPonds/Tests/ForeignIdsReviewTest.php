<?php

namespace App\Modules\FishPonds\Tests;

use App\Models\BusinessModule;
use App\Models\User;
use App\Modules\Categories\Database\Seeders\ProductCategorySeeder;
use App\Modules\EntityTypes\Database\Seeders\EntityTypeSeeder;
use App\Modules\FishCycles\Database\Seeders\FishDemoSeeder;
use App\Modules\GarageBills\Database\Seeders\GarageDemoSeeder;
use App\Modules\GarageWarranties\Support\Terms;
use App\Modules\Hatchery\Database\Seeders\HatcheryDemo;
use App\Modules\ModuleRegistry\Database\Seeders\PlatformModuleSeeder;
use App\Modules\ModuleRegistry\Support\ModuleCatalog;
use App\Modules\UnitConversions\Database\Seeders\UnitConversionSeeder;
use App\Support\Access\CurrentBusiness;
use Database\Seeders\UnitSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Route as Way;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M84, M85 Every route with an id, asked by the owner of another business of the same kind: nothing is found. Added by hand (batch 47, review). */
class ForeignIdsReviewTest extends TestCase
{
    use RefreshDatabase;

    /** Which table an id of a route is of; "route part:parameter" goes before the parameter alone. */
    private const TABLES = [
        'garageJob' => 'garage_jobs', 'job' => 'garage_jobs', 'garageJobLine' => 'garage_job_lines', 'line' => 'garage_job_lines', 'garageJobProblem' => 'garage_job_problems', 'garageBill' => 'garage_bills', 'garageOutsidePart' => 'garage_outside_parts',
        'garageVehicle' => 'garage_vehicles', 'garageWork' => 'garage_works', 'garageMechanic' => 'garage_mechanics', 'rule' => 'garage_commission_rules', 'garageReminder' => 'garage_reminders', 'party' => 'parties', 'garageWarrantyTerm' => 'garage_warranty_terms',
        'cycle' => 'livestock_batches', 'batch' => 'livestock_batches', 'pond' => 'livestock_units', 'lease' => 'fish_leases', 'voucher' => 'vouchers', 'stocking' => 'fish_stockings', 'fish_cycles:move' => 'fish_moves', 'fish_sales:sale' => 'fish_sales', 'slip' => 'fish_sale_slips',
        'fish_daily:cost' => 'livestock_trades', 'brood' => 'hatch_broods', 'round' => 'hatch_runs', 'of' => 'hatch_runs', 'hatchery:cost' => 'hatch_costs', 'lot' => 'hatch_lots', 'hatchery:sale' => 'hatch_sales', 'hatchery:move' => 'hatch_moves',
    ];

    /** Enough of most forms, so that they get as far as the id. */
    private const BODY = [
        'day' => '2027-01-30', 'done_on' => '2027-01-30', 'on' => '2027-01-30', 'finished_on' => '2027-01-30', 'from_on' => '2027-01-01', 'to_on' => '2027-12-31', 'planned_end_on' => '2027-12-31', 'amount' => '100', 'rate' => '10', 'cost' => '100', 'carriage' => '0',
        'reason' => 'ভুল করে লেখা', 'title' => 'নমুনা', 'name' => 'নমুনা', 'species' => 'রুই', 'yes' => 1, 'pay' => 'now', 'pieces' => 10, 'heads' => 5, 'females' => 5, 'males' => 5, 'freq' => 'yearly', 'timing' => 'advance', 'rows' => [['name' => 'রুই', 'heads' => 5, 'amount' => '10']],
        'what' => 'lime', 'source' => 'none', 'use' => 'grow', 'size' => '10', 'size_unit' => 'decimal', 'since' => '2027-01-01', 'party_name' => 'কেউ', 'landlord' => 'কেউ',
    ];

    /** Where a word of the body means another thing. */
    private const OWN = [
        'fish_cycles.stock' => ['origin' => 'free'], 'fish_ponds.update' => ['kind' => 'pond'], 'hatchery.broods.update' => ['origin' => 'river'], 'hatchery.broods.move' => ['kind' => 'dead'], 'hatchery.rounds.lot' => ['stage' => 'spawn', 'unit' => 'gram', 'qty' => 10, 'size' => null],
        'hatchery.costs.store' => ['source' => 'words', 'kind' => 'feed', 'unit' => 'kg', 'qty' => 1, 'party_name' => null], 'hatchery.lots.move' => ['kind' => 'dead', 'unit' => 'piece', 'qty' => 1], 'hatchery.lots.nurse' => ['qty' => 1, 'unit' => 'gram'],
    ];

    /** No id in it, no such thing in the demo (looked at in the tests of its own module), or wages that all trades share. */
    private const NOT_HERE = '#(hatchery\.(print|export)|fish_cycles\.unmove|garage_wages\..+)$#';

    /** Says that no fish are in such a pond instead of 404. */
    private const SAYS_NO = '#fish_daily\.care\.(join|part)$#';

    public function test_a_garage_finds_nothing_of_another(): void
    {
        $this->ask(GarageDemoSeeder::class, 'garage', ['M84', 'M79', 'M05', 'M09', 'M12', 'M34', 'M41'], '#^panel\.garage_#', 45);
    }

    public function test_a_fish_farm_finds_nothing_of_another(): void
    {
        $this->ask(FishDemoSeeder::class, 'fish', ['M85', 'M05', 'M09', 'M41'], '#^panel\.(fish_|hatchery)#', 45);
    }

    /** @param class-string $seeder @param list<string> $modules */
    private function ask(string $seeder, string $type, array $modules, string $names, int $atLeast): void
    {
        $this->withoutVite();
        Http::preventStrayRequests();
        Carbon::setTestNow(Carbon::parse('2027-01-30 15:00', 'Asia/Dhaka')->utc());
        $owner = User::factory()->create(['name' => 'রহিম উদ্দিন', 'mobile' => '+8801711000001']);
        $this->seed([UnitSeeder::class, UnitConversionSeeder::class, ProductCategorySeeder::class, EntityTypeSeeder::class, PlatformModuleSeeder::class]);
        ModuleCatalog::flush();
        $this->seed($seeder);
        $their = $seeder::business();
        $theirs = (string) $their->getKey();
        $type === 'garage' && Terms::save($their, null, ['name' => 'ইঞ্জিনের কাজ', 'days' => 30, 'km' => null, 'covers' => 'labour', 'words' => null]);
        $type === 'fish' && HatcheryDemo::fill($their, (string) $owner->getKey());
        ['business' => $mine] = $this->signInOwner($type);

        foreach ($modules as $module) {
            BusinessModule::query()->updateOrCreate(['business_id' => $mine->getKey(), 'module' => $module], ['enabled' => true]);
        }

        $rows = fn () => array_map(fn (string $t) => md5((string) DB::table($t)->where('business_id', $theirs)->orderBy('id')->get()->toJson()), array_combine($t = array_values(array_unique(self::TABLES)), $t));
        $before = $rows();
        $asked = 0;
        $wrong = $none = [];

        foreach (Route::getRoutes()->getRoutes() as $way) {
            /** @var Way $way */
            if (preg_match($names, (string) $way->getName()) !== 1 || $way->parameterNames() === []) {
                continue;
            }

            $ids = [];

            foreach ($way->parameterNames() as $name) {
                $table = self::TABLES[explode('.', (string) $way->getName())[1].':'.$name] ?? self::TABLES[$name] ?? null;
                $ids[$name] = match (true) {
                    $name === 'on' => 'round',
                    $table === null => null,
                    default => DB::table($table)->where('business_id', $theirs)->value('id'),
                };
            }

            if (in_array(null, $ids, true)) {
                preg_match(self::NOT_HERE, (string) $way->getName()) === 1 || $none[] = $way->getName();

                continue;
            }

            foreach (array_diff($way->methods(), ['HEAD', 'PATCH']) as $method) {
                $answer = $this->call($method, route($way->getName(), $ids), $method === 'GET' ? [] : (self::OWN[substr((string) $way->getName(), 6)] ?? []) + self::BODY + $this->accounts() + ['form_key' => (string) Str::uuid(), 'to_unit_id' => (string) Str::uuid()]);
                $asked++;
                $answer->getStatusCode() === (preg_match(self::SAYS_NO, (string) $way->getName()) === 1 ? 302 : 404) || $wrong[] = $method.' '.$way->getName().' '.$answer->getStatusCode().' '.json_encode(session()->all()['errors'] ?? null, JSON_UNESCAPED_UNICODE);
                session()->forget('errors');
            }
        }

        $this->assertSame($before, $rows());
        $this->assertSame([[], []], [$wrong, $none]);
        $this->assertGreaterThan($atLeast, $asked);
    }

    /** @return array<string, string> */
    private function accounts(): array
    {
        $cash = (string) DB::table('accounts')->where('business_id', CurrentBusiness::id())->where('code', '1010')->value('id');

        return ['payment_account_id' => $cash, 'account_id' => $cash];
    }
}
