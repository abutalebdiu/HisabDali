<?php

namespace App\Modules\DiagReagents\Tests;

use App\Models\AuditLog;
use App\Modules\Categories\Database\Seeders\ProductCategorySeeder;
use App\Modules\DataExports\Support\ExportSets;
use App\Modules\DiagReagents\Database\Seeders\DiagStoreDemo;
use App\Modules\DiagReagents\Models\DiagReagent;
use App\Modules\DiagReagents\Models\ReagentUse;
use App\Modules\DiagReferrers\Models\DiagReferral;
use App\Modules\DiagReferrers\Support\ReferralRates;
use App\Modules\DiagReferrers\Support\Referrals;
use App\Modules\DiagReferrers\Support\Referrers;
use App\Modules\DiagReferrers\Tests\CentreSetup;
use App\Modules\DiagTests\Support\Tests;
use App\Modules\EduStudents\Tests\PageWalk;
use App\Modules\UnitConversions\Database\Seeders\UnitConversionSeeder;
use Database\Seeders\UnitSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M77.03, M77.04 The doctors and the store of the demo centre, a walk through all their pages in both languages, the owner's export, and what goes with the account. Added by hand (batch 45). */
class StoreDemoTest extends TestCase
{
    use CentreSetup;
    use PageWalk;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpCentre();
        $this->seed([UnitSeeder::class, UnitConversionSeeder::class, ProductCategorySeeder::class]);
        $this->asOwner();
        [$a, $b, $c] = [$this->test('নমুনা রক্ত ১', 400), $this->test('নমুনা রক্ত ২', 150), $this->test('নমুনা এক্স-রে', 500, 'xray')];
        DiagStoreDemo::fill($this->centre, $this->by());
        DiagStoreDemo::fill($this->centre, $this->by());
        $this->openFees();
        $doctor = Referrers::query($this->centre)->orderBy('name')->firstOrFail();
        ReferralRates::add($this->centre, ['how' => 'percent', 'percent' => '10', 'starts_on' => '2027-01-01'], $this->by());
        $this->ready($this->bill([$a, $b, $c], ['referrer_id' => (string) $doctor->id]));
        Referrals::write($this->centre, $doctor, '2027-01-12', 10500, (string) Str::uuid(), $this->by());
        Referrals::give($this->centre, $doctor, 5000, ['account_id' => $this->till(), 'day' => '2027-01-12', 'form_key' => (string) Str::uuid()], $this->by());
        $this->ready($this->bill([$a], ['referrer_id' => (string) $doctor->id]));
    }

    public function test_the_demo_and_a_walk_through_every_page(): void
    {
        $this->assertSame([2, 4, 2], [Referrers::query($this->centre)->count(), DiagReagent::query()->count(), ReagentUse::query()->where('state', 'ask')->count()]);
        // Four things, one soon out of date.
        $this->get(route('panel.diag_reagents.index'))->assertOk()->assertSee('৩০ দিনের মধ্যে মেয়াদ শেষ হবে');

        foreach (['bn', 'en'] as $locale) {
            $item = (string) DiagReagent::query()->value('item_id');
            $starts = [...array_map(fn (string $p) => route('panel.diag_reagents.'.$p), ['index', 'uses', 'uses.create', 'tests', 'report', 'create', 'adopt']), route('panel.diag_reagents.show', $item), route('panel.diag_reagents.edit', $item), route('panel.diag_reagents.uses.show', ReagentUse::query()->firstOrFail()), route('panel.diag_reagents.tests.edit', Tests::of($this->centre)->first()),
                route('panel.diag_referrers.index'), route('panel.diag_referrers.rates'), route('panel.diag_referrers.show', $doctor = Referrers::query($this->centre)->orderBy('name')->firstOrFail()), route('panel.diag_referrers.look', $doctor), route('panel.diag_referrers.statement', $doctor), route('panel.diag_referrers.referral', DiagReferral::query()->sole())];
            // Items, tests, units and names of parties are what somebody typed.
            $walk = $this->walkPages($starts, '#^/panel/diag_re(agents|ferrers)(?!.*/slip)#', $locale, [$this->centre->name, $this->owner->name, ...DB::table('items')->pluck('name'), ...DB::table('diag_tests')->orderByDesc('name')->pluck('name'), ...DB::table('diag_referrers')->pluck('name')], 170);
            $this->assertSame([], $walk['faults'], $locale); // the slip speaks the language of the papers
            $this->assertGreaterThan(15, $walk['pages']);
        }
    }

    public function test_the_export_and_what_goes_with_the_account(): void
    {
        $sets = collect(ExportSets::business($this->centre->refresh())['sets'])->keyBy('key');

        foreach (['diag_referrers' => 2, 'diag_referrer_rates' => 1, 'diag_referrals' => 1, 'diag_referral_lines' => 3, 'diag_referral_pays' => 1, 'diag_reagents' => 4, 'diag_test_supplies' => 5, 'diag_reagent_uses' => 2, 'diag_reagent_use_lines' => 7] as $key => $n) {
            $this->assertSame($n, $sets[$key]['query']->get()->count(), $key);
        }

        // Which test never stands beside a doctor.
        $this->assertNotContains('bill_line_id', $sets['diag_referral_lines']['columns']);
        $this->assertStringNotContainsString('105', (string) AuditLog::query()->withoutGlobalScopes()->where('event', 'health.diagnostic.referrer.reckoned')->value('summary'));

        $this->centre->forceFill(['status' => 'closed'])->save();
        Referrers::forget($this->by());
        foreach (['diag_referrers', 'diag_referrer_rates', 'diag_referrals', 'diag_referral_lines', 'diag_referral_pays'] as $table) {
            $this->assertSame(0, DB::table($table)->count(), $table);
        }
        $this->assertSame(0, DB::table('diag_bills')->whereNotNull('referrer_id')->count());
        // The books stay.
        $this->assertSame(5500, $this->ledger('2010'));
    }
}
