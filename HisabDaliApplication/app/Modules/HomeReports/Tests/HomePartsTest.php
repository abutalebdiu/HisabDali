<?php

namespace App\Modules\HomeReports\Tests;

use App\Modules\Family\Support\FamilyCosts;
use App\Modules\Family\Support\Members;
use App\Modules\Home\Tests\HomeSetup;
use App\Modules\HomeReports\Support\HomeReport;
use App\Modules\HomeReports\Support\Wealth;
use App\Modules\HomeSavings\Support\Savings;
use App\Modules\HomeTax\Database\Seeders\HomeTaxDemo;
use App\Modules\HomeTax\Models\HomeTaxSheet;
use App\Modules\HomeTax\Support\TaxFigures;
use App\Modules\HomeTax\Support\TaxSheets;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** M52.06 with the other parts of a home: costs of a family by member (M53.02), savings by kind and name (M52.03), and the demo. Hand-written (batch 32). */
class HomePartsTest extends TestCase
{
    use HomeSetup;
    use RefreshDatabase;

    public function test_common_and_own_costs_of_a_family_make_all_expenses(): void
    {
        $this->setUpHome('family');
        [$son] = Members::add($this->home, $this->homeOwner, ['name' => 'তানভীর', 'relation' => 'son']);
        $this->homeEntry('expense', '5130', 6000_00, '2026-12-03');
        FamilyCosts::mark($this->homeEntry('expense', '5190', 2500_00, '2026-12-05'), (string) $son->getKey());

        $r = HomeReport::month($this->home, '2026-12');
        $this->assertSame([6000_00, 2500_00], [$r['members']['common'], $r['members']['own']]);
        $this->assertSame($r['now']['out'], $r['members']['common'] + $r['members']['own']);
        $this->assertSame('তানভীর', $r['members']['rows'][1]['name']);
        $this->get(route('panel.home_reports.index'))->assertOk()->assertSee('কার কত খরচ')->assertSee('তানভীর');
        $this->get(route('panel.home_reports.year', ['export' => 'csv']))->assertOk()->assertSee('তানভীর', false);
    }

    public function test_savings_stand_by_name_and_go_to_the_line_of_their_kind(): void
    {
        $this->setUpHome();
        $save = fn (string $kind, string $name, int $paisa) => Savings::save($this->home, null, ['kind' => $kind, 'name' => $name, 'from_on' => '2026-12-01', 'until_on' => '2027-12-01', 'first_paisa' => $paisa, 'first_on' => '2026-12-02', 'account_id' => $this->homeAccount('1020')], $this->homeUserId);
        $save('dps', 'মেয়ের নামে DPS', 3000_00);
        $save('fdr', 'জমানো FDR', 9000_00);

        $w = Wealth::of($this->home, '2026-12-24');
        $this->assertSame([['জমানো FDR', 9000_00, 'fdr'], ['মেয়ের নামে DPS', 3000_00, 'dps']], array_map(fn ($r) => [$r['name'], $r['paisa'], $r['kind']], $w['have']['savings']));
        $this->assertSame(60000_00, $w['net']);
        $this->assertSame(0, HomeReport::month($this->home, '2026-12')['now']['out']);
        $f = TaxFigures::of($this->home, 2026, TaxSheets::content($this->home, 2026));
        $this->assertSame([3000_00, 9000_00], [$f['assets']['f2']['counted'], $f['assets']['f4']['counted']]);
    }

    public function test_the_demo_runs_twice_without_doubling(): void
    {
        $this->setUpHome();
        HomeTaxDemo::fill($this->home, $this->homeUserId);
        HomeTaxDemo::fill($this->home, $this->homeUserId);

        $this->assertSame(1, HomeTaxSheet::query()->count());
        $this->get(route('panel.home_tax.show', 2025))->assertOk()->assertSee('নমুনা: গ্রামের জমি')->assertSee('৳৪,৮০,০০০');
        $this->get(route('panel.home_tax.edit', [2026, 'wealth']))->assertOk()->assertSee('এখনো ঠিক আছে?');
    }
}
