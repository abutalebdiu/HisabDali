<?php

namespace App\Modules\EduTutor\Tests;

use App\Models\Business;
use App\Models\User;
use App\Modules\DataExports\Support\ExportSets;
use App\Modules\EduFees\Support\Charges;
use App\Modules\EduStudents\Models\EduStudent;
use App\Modules\EduTutor\Database\Seeders\TutorDemoSeeder;
use App\Modules\EntityTypes\Database\Seeders\EntityTypeSeeder;
use App\Modules\ModuleRegistry\Database\Seeders\PlatformModuleSeeder;
use App\Modules\ModuleRegistry\Support\ModuleCatalog;
use App\Support\Access\CurrentBusiness;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/** M75 The demo tutor: twice the same, also after a rollback; books that agree; his first page; what an export and a closed account do with his tables. Added by hand (batch 44). */
class TutorDemoTest extends TestCase
{
    use RefreshDatabase;

    private const TABLES = ['edu_groups', 'edu_students', 'edu_enrolments', 'edu_consents', 'edu_batches', 'edu_fee_heads', 'edu_fee_terms', 'edu_charges', 'edu_receipts', 'edu_sessions', 'schedules', 'parties', 'operations', 'vouchers'];

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        $this->withoutVite();
        $this->owner = User::factory()->create(['name' => 'রহিম উদ্দিন', 'mobile' => '+8801711000001']);
        $this->seed([EntityTypeSeeder::class, PlatformModuleSeeder::class]);
        ModuleCatalog::flush();
    }

    public function test_the_demo_tutor_and_his_first_page(): void
    {
        $this->seed(TutorDemoSeeder::class);
        $b = TutorDemoSeeder::business();
        $this->assertNotNull($b);
        $n = $this->counts($b);
        $this->seed(TutorDemoSeeder::class);
        $this->assertSame($n, $this->counts($b));
        $this->assertSame([3, 4, 3], [$n['edu_batches'], $n['edu_students'], $n['edu_receipts']]);
        $this->assertGreaterThan(0, $n['edu_sessions']);
        $this->assertSame([], DB::table('parties')->where('business_id', $b->id)->where('name', 'not like', '%নমুনা%')->pluck('name')->all());
        $this->assertSame(0, DB::table('edu_messages')->count());
        // The month before is owed by one.
        $last = now('Asia/Dhaka')->startOfMonth()->subMonth()->toDateString();
        $this->assertCount(1, array_filter(Charges::state($b, 'tutor'), fn (array $s) => collect($s['rows'])->contains(fn (array $r) => $r['month'] === $last && $r['owed'] > 0)));
        $sums = DB::table('ledger_lines')->where('business_id', $b->id)->selectRaw('sum(debit) as d, sum(credit) as c')->first();
        $this->assertSame((string) $sums->d, (string) $sums->c);

        $home = $this->actingAs($this->owner)->withSession([CurrentBusiness::SESSION_KEY => $b->id])->get(route('panel.home'))->assertOk()->assertDontSee(__('panel.dashboard.q_sale'))->assertDontSee('বিক্রি ও খরচ')->assertDontSee('পাবো ও দেবো')->assertDontSee('নমুনা রাফি');

        foreach (['panel.tutor_days.index', 'panel.tutor_fees.index', 'panel.tutor_tuitions.create', 'panel.tutor_fees.dues'] as $route) {
            $home->assertSee(route($route), false);
        }

        $home->assertSee('width: 100%', false)->assertSee('এই মাসে এসেছে')->assertSee('এই মাসে পড়িয়েছি');

        DB::statement('truncate edu_groups, edu_students, edu_enrolments, edu_consents cascade');
        $vouchers = DB::table('vouchers')->where('business_id', $b->id)->count();
        $this->seed(TutorDemoSeeder::class);
        $this->assertSame([$vouchers, 0], [DB::table('vouchers')->where('business_id', $b->id)->count(), DB::table('edu_groups')->count()]);
    }

    public function test_export_and_a_closed_account(): void
    {
        $this->seed(TutorDemoSeeder::class);
        $b = TutorDemoSeeder::business();
        $sets = collect(ExportSets::business($b->fresh())['sets'])->keyBy('table');

        foreach (['edu_groups', 'edu_students', 'edu_consents', 'edu_batches', 'edu_fee_terms', 'edu_charges', 'edu_receipts', 'edu_messages', 'edu_sessions'] as $table) {
            $this->assertTrue($sets->has($table), $table);
        }

        DB::table('businesses')->where('id', $b->id)->update(['status' => 'closed']);
        \App\Modules\EduFees\Support\Receipts::forget((string) $this->owner->id);
        \App\Modules\EduStudents\Support\Students::forget((string) $this->owner->id);
        $this->assertSame([0, 0, 0], [EduStudent::query()->withoutGlobalScopes()->count(), DB::table('edu_consents')->count(), DB::table('edu_fee_terms')->count()]);
    }

    public function test_the_migration_goes_down_and_up_with_rows_in_place(): void
    {
        $this->seed(TutorDemoSeeder::class);
        $migration = require base_path('app/Modules/EduTutor/Database/Migrations/2027_01_18_124000_places_and_fee_dates_of_a_tutor.php');
        $migration->down();
        $this->assertFalse(Schema::hasColumn('edu_batches', 'due_day'));
        $migration->up();
        $this->assertSame([3, 0], [DB::table('edu_batches')->whereNull('due_day')->count(), DB::table('edu_fee_terms')->where('kind', 'own')->count()]);
    }

    /** @return array<string, int> */
    private function counts(Business $b): array
    {
        return array_combine(self::TABLES, array_map(fn (string $t) => DB::table($t)->where('business_id', $b->id)->count(), self::TABLES));
    }
}
