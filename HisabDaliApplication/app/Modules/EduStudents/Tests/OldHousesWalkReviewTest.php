<?php

namespace App\Modules\EduStudents\Tests;

use App\Models\User;
use App\Modules\BrickSeasons\Database\Seeders\BrickDemoSeeder;
use App\Modules\ChamberFees\Database\Seeders\ChamberDemoSeeder;
use App\Modules\EduBatches\Database\Seeders\CoachingDemoSeeder;
use App\Modules\EduBatches\Database\Seeders\SchoolDemoSeeder;
use App\Modules\EduBatches\Support\Batches;
use App\Modules\EduStudents\Models\EduConsent;
use App\Modules\EduStudents\Support\Consents;
use App\Modules\EduStudents\Support\Houses;
use App\Modules\EduTutor\Database\Seeders\TutorDemoSeeder;
use App\Modules\Ledger\Support\SystemAccounts;
use App\Modules\Vouchers\Support\Vouchers;
use App\Modules\Categories\Database\Seeders\ProductCategorySeeder;
use App\Modules\UnitConversions\Database\Seeders\UnitConversionSeeder;
use Database\Seeders\UnitSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M73, M74 What was there before the tutor and the chamber came: the consents of a school, the vouchers of a business without a kiln, and the rows of everybody when the tables of batch 44 are taken back and put there again. Review of batch 44. */
class OldHousesWalkReviewTest extends TestCase
{
    use EduSetup;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpEdu();
    }

    public function test_the_consent_of_a_school_is_the_one_it_was(): void
    {
        $child = $this->admit($this->group('পঞ্চম', 'ক'), 'নমুনা রাফি', 1);
        $this->assertSame(['2026-12-1'], EduConsent::query()->where('student_id', $child->id)->distinct()->pluck('version')->all());
        $n = EduConsent::query()->count();
        // The same answer again writes no second row, so nobody is asked anew.
        Consents::take($child, EduConsent::DATA, 'paper', '2027-01-12', $this->eduUserId());
        $this->assertSame($n, EduConsent::query()->count());
        $this->get(route('panel.school_students.consent', ['student' => $child->id]))->assertOk()->assertSee('নমুনা রাফি');
        $this->get(route('panel.school_students.index'))->assertOk()->assertDontSee('আবার সম্মতি');

        $this->openHouse('coaching');
        $one = $this->admit($this->group('ব্যাচ ক'), 'নমুনা মিতু');
        $this->assertSame(['2026-12-2'], EduConsent::query()->where('student_id', $one->id)->distinct()->pluck('version')->all());
        $this->assertSame('2026-12-2', Consents::version(Houses::TUTOR));
    }

    public function test_a_voucher_of_a_coaching_centre_hardly_looks_for_bricks(): void
    {
        $this->openHouse('coaching');
        $batch = Batches::create($this->coaching, ['form_key' => (string) Str::uuid(), 'name' => 'ব্যাচ ক', 'starts_on' => '2027-01-02', 'ends_on' => null, 'seats' => null], $this->eduUserId());
        $guardian = $this->guardian();
        $till = (string) SystemAccounts::ensure($this->coaching, '1010')->getKey();
        $asked = [];
        DB::listen(function ($q) use (&$asked) {
            preg_match('/brick_|cost_adjustments/', $q->sql) === 1 && $asked[] = $q->sql;
        });
        Vouchers::create($this->coaching, 'coaching_fee', ['voucher_date' => '2027-01-12', 'party_id' => (string) $guardian->id], [
            ['line_kind' => 'account', 'account_id' => $till, 'side' => 'debit', 'amount_paisa' => 1000_00],
            ['line_kind' => 'account', 'account_id' => (string) SystemAccounts::ensure($this->coaching, '4995')->getKey(), 'side' => 'credit', 'amount_paisa' => 1000_00, 'operation_id' => (string) $batch->operation_id],
        ], $this->eduUserId());
        $this->assertLessThanOrEqual(1, count($asked), implode("\n", $asked));
    }

    public function test_the_tables_of_the_batch_go_and_come_back_with_rows_in_place(): void
    {
        Carbon::setTestNow(Carbon::parse('2027-02-12 11:00', 'Asia/Dhaka')->utc());
        User::query()->where('mobile', '+8801711000001')->exists() || User::factory()->create(['name' => 'রহিম উদ্দিন', 'mobile' => '+8801711000001']);
        $this->seed([UnitSeeder::class, UnitConversionSeeder::class, ProductCategorySeeder::class]);
        $this->seed([SchoolDemoSeeder::class, CoachingDemoSeeder::class, TutorDemoSeeder::class, ChamberDemoSeeder::class, BrickDemoSeeder::class]);
        $count = fn () => [
            'groups' => DB::table('edu_students')->where('house', '!=', 'tutor')->count(), 'consents' => DB::table('edu_consents')->where('house', '!=', 'tutor')->count(), 'charges' => DB::table('edu_charges')->where('house', '!=', 'tutor')->count(),
            'terms' => DB::table('edu_fee_terms')->where('kind', '!=', 'own')->count(), 'batches' => DB::table('edu_batches as b')->join('edu_groups as g', 'g.id', '=', 'b.group_id')->where('g.house', 'coaching')->count(), 'staff' => DB::table('mosque_staff')->count(),
            'sortings' => DB::table('brick_sortings')->count(), 'adjustments' => DB::table('cost_adjustments')->count(), 'vouchers' => DB::table('vouchers')->count(), 'ledger' => (string) DB::table('ledger_lines')->sum('debit'),
        ];
        $before = $count();
        $this->assertGreaterThan(0, DB::table('edu_consents')->where('house', 'tutor')->count());
        $this->assertGreaterThan(0, DB::table('mosque_staff')->where('post', 'chamber_assistant')->count() + DB::table('mosque_staff')->where('post', 'receptionist')->count());
        $this->assertGreaterThan(0, min($before['groups'], $before['charges'], $before['sortings']));

        // Those of later batches stand on these tables, so they go first and come back last, as in a real roll back (batch 45).
        $files = array_values(array_filter(glob(base_path('app/Modules/*/Database/Migrations/*.php')) ?: [], fn (string $f) => strcmp(basename($f), '2027_01_18_1') > 0));
        usort($files, fn (string $a, string $b) => strcmp(basename($a), basename($b)));
        $this->assertCount(12, array_filter($files, fn (string $f) => str_starts_with(basename($f), '2027_01_18_1')));
        DB::statement('SET CONSTRAINTS ALL IMMEDIATE');

        foreach (array_reverse($files) as $file) {
            (require $file)->down();
        }

        $this->assertSame(0, DB::table('edu_students')->where('house', 'tutor')->count());
        $this->assertSame($before, $count());

        foreach ($files as $file) {
            (require $file)->up();
        }

        $this->assertSame($before, $count());
        $this->openHouse('school');
        $this->get(route('panel.school_students.index'))->assertOk();
        $this->openHouse('coaching');
        $this->get(route('panel.coaching_batches.index'))->assertOk();
    }
}
