<?php

namespace App\Modules\EduBatches\Tests;

use App\Models\Business;
use App\Models\User;
use App\Modules\EduBatches\Database\Seeders\CoachingDemoSeeder;
use App\Modules\EduBatches\Database\Seeders\SchoolDemoSeeder;
use App\Modules\EduBatches\Support\Lessons;
use App\Modules\EduStudents\Models\EduStudent;
use App\Modules\EntityTypes\Database\Seeders\EntityTypeSeeder;
use App\Modules\ModuleRegistry\Database\Seeders\PlatformModuleSeeder;
use App\Modules\ModuleRegistry\Support\ModuleCatalog;
use App\Support\Access\CurrentBusiness;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** M73, M74 The demo school and the demo coaching centre: twice the same, also after their tables were emptied; books that agree; no SMS; the first page. Added by hand (batch 43). */
class EduDemoTest extends TestCase
{
    use RefreshDatabase;

    private const TABLES = ['edu_groups', 'edu_students', 'edu_enrolments', 'edu_consents', 'edu_batches', 'edu_teachers', 'edu_fee_heads', 'edu_charges', 'edu_receipts', 'schedules', 'parties', 'operations', 'vouchers', 'funds', 'school_gifts', 'mosque_staff'];

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        $this->owner = User::factory()->create(['name' => 'রহিম উদ্দিন', 'mobile' => '+8801711000001']);
        $this->seed([EntityTypeSeeder::class, PlatformModuleSeeder::class]);
        ModuleCatalog::flush();
    }

    public function test_the_demo_school(): void
    {
        $school = $this->twice(SchoolDemoSeeder::class);
        $this->assertSame([5, 14, 11], [DB::table('edu_groups')->count(), EduStudent::query()->withoutGlobalScopes()->count(), DB::table('edu_students')->distinct()->count('party_id')]);
        $this->assertGreaterThan(0, DB::table('school_gifts')->where('business_id', $school->id)->count());
        $this->assertSame(2, DB::table('mosque_staff')->where('business_id', $school->id)->count());
        $home = $this->home($school, ['panel.school_students.create', 'panel.school_fees.index', 'panel.school_fees.dues', 'panel.school_costs.create', 'panel.school_gifts.create', 'panel.school_pay.index']);
        $home->assertSee('ছাত্রছাত্রী')->assertSee(__('edu_reports.card.taken'));
        $this->again(SchoolDemoSeeder::class, $school);
    }

    public function test_the_demo_coaching_centre(): void
    {
        $centre = $this->twice(CoachingDemoSeeder::class);
        $this->assertSame([3, 9, 10, 2], [DB::table('edu_batches')->count(), EduStudent::query()->withoutGlobalScopes()->count(), DB::table('edu_enrolments')->count(), DB::table('edu_teachers')->count()]);
        // Four times written, every week three lessons of each batch.
        $this->assertSame(9, collect(Lessons::between($centre, now('Asia/Dhaka')->subDays(20)->toDateString(), now('Asia/Dhaka')->subDays(14)->toDateString()))->flatten(1)->count());
        // Nobody became a worker.
        $this->assertSame(0, DB::table('party_roles')->join('parties', 'parties.id', '=', 'party_roles.party_id')->where('parties.business_id', $centre->id)->where('role_key', 'worker')->count());
        // Batch 44: rent and other costs, one of them of a batch and one still owed.
        $this->assertSame([6, 1, 1], [DB::table('vouchers')->where('business_id', $centre->id)->whereNotNull('meta->coaching_cost')->count(), DB::table('vouchers')->where('business_id', $centre->id)->whereNotNull('meta->coaching_cost')->whereNotNull('operation_id')->count(), DB::table('vouchers')->where('business_id', $centre->id)->whereNotNull('meta->coaching_cost')->where('paid_paisa', 0)->count()]);
        $this->home($centre, ['panel.coaching_students.create', 'panel.coaching_fees.index', 'panel.coaching_fees.dues', 'panel.coaching_batches.today', 'panel.coaching_costs.create']);
        $this->again(CoachingDemoSeeder::class, $centre);
    }

    private function twice(string $seeder): Business
    {
        $this->seed($seeder);
        $b = $seeder::business();
        $this->assertNotNull($b);
        $this->assertNotContains('M79', $b->enabledModules());
        $n = $this->counts($b);
        $this->seed($seeder);
        $this->assertSame($n, $this->counts($b));
        $this->assertSame(1, Business::query()->where('name', $b->name)->count());
        $this->assertSame([], DB::table('parties')->where('business_id', $b->id)->where('name', 'not like', '%নমুনা%')->where('name', '!=', 'বেনামী দাতা')->pluck('name')->all());
        $this->assertTrue(EduStudent::query()->withoutGlobalScopes()->get()->every(fn (EduStudent $s) => str_contains($s->label(), 'নমুনা')));
        $sums = DB::table('ledger_lines')->where('business_id', $b->id)->selectRaw('sum(debit) as d, sum(credit) as c')->first();
        $this->assertGreaterThan(0, (int) $sums->d);
        $this->assertSame((string) $sums->d, (string) $sums->c);
        $this->assertSame(0, DB::table('edu_messages')->count());

        return $b;
    }

    /** After a rollback of the tables the vouchers of the first run stand: nothing is written a second time. */
    private function again(string $seeder, Business $b): void
    {
        DB::statement('truncate edu_groups, edu_students, edu_enrolments, edu_consents cascade');
        $vouchers = DB::table('vouchers')->where('business_id', $b->id)->count();
        $this->seed($seeder);
        $this->assertSame([$vouchers, 0], [DB::table('vouchers')->where('business_id', $b->id)->count(), DB::table('edu_groups')->count()]);
    }

    /** @return array<string, int> */
    private function counts(Business $b): array
    {
        return array_combine(self::TABLES, array_map(fn (string $t) => DB::table($t)->where('business_id', $b->id)->count(), self::TABLES));
    }

    /** @param list<string> $routes */
    private function home(Business $b, array $routes): \Illuminate\Testing\TestResponse
    {
        $home = $this->actingAs($this->owner)->withSession([CurrentBusiness::SESSION_KEY => $b->id])->get(route('panel.home'))->assertOk()->assertDontSee(__('panel.dashboard.q_sale'))->assertDontSee('বিক্রি ও খরচ')->assertDontSee('পাবো ও দেবো');

        foreach ($routes as $route) {
            $home->assertSee(route($route), false);
        }

        // All first steps are done.
        return $home->assertSee('width: 100%', false);
    }
}
