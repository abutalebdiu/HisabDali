<?php

namespace App\Modules\MillRuns\Tests;

use App\Models\Voucher;
use App\Modules\MillRuns\Database\Seeders\RiceMillDemoSeeder;
use App\Modules\MillRuns\Models\MillGood;
use App\Modules\MillRuns\Models\MillRun;
use App\Modules\MillRuns\Support\MillFigures;
use App\Modules\MillRuns\Support\MillSettings;
use App\Modules\PaddyBuys\Models\PaddyBuy;
use App\Modules\Reports\Support\ModuleSwitch;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** M61 The demo mill fills once, its pages open, and the dashboard follows what the business does. Added by hand (batch 37). */
class RiceMillDemoTest extends TestCase
{
    use MillSetup;
    use RefreshDatabase;

    public function test_the_demo_is_filled_once_and_every_page_of_it_opens(): void
    {
        $this->user->forceFill(['mobile' => '+8801711000001'])->save();
        $this->seed(RiceMillDemoSeeder::class);
        $mill = RiceMillDemoSeeder::business();
        $count = fn () => array_map(fn (string $m) => $m::query()->withoutGlobalScopes()->where('business_id', $mill->id)->count(), [MillGood::class, PaddyBuy::class, MillRun::class, Voucher::class]);
        $first = $count();
        $this->assertSame([6, 3, 3], array_slice($first, 0, 3));
        $this->seed(RiceMillDemoSeeder::class);
        $this->assertSame($first, $count());

        $this->business = $mill;
        $this->asMember($this->user, $mill);
        $this->assertGreaterThan(0, $this->net('1010'), 'The demo cash is not below zero.');
        $this->assertBooksHoldTheStock();
        $r = MillFigures::report($mill, '2026-11-01', '2026-12-31');
        $this->assertSame([7200000, 4650000], [$r['mill']['in'], $r['out']['rice']['kg']]);
        // What a new mill has on by itself; the common pages of buying and selling are open for everybody.
        $this->assertSame([true, true], array_map(fn (string $m) => ModuleSwitch::on($mill, $m), ['core.inventory', 'agri.rice_mill']));
        $this->get(route('panel.sales.create'))->assertOk();

        foreach (['panel.home', 'panel.mill_goods.index', 'panel.paddy_buys.index', 'panel.paddy_buys.create', 'panel.mill_runs.index', 'panel.mill_runs.create', 'panel.mill_settings.edit'] as $page) {
            $this->clean($this->get(route($page)));
        }

        $this->clean($this->get(route('panel.mill_runs.report', ['period' => 'custom', 'from' => '2026-11-01', 'to' => '2026-12-22'])))->assertSee('৬৪.৬%');
        PaddyBuy::query()->pluck('id')->each(fn ($id) => $this->clean($this->get(route('panel.paddy_buys.show', $id)))->assertSee('নমুনা'));
        MillRun::query()->pluck('id')->each(fn ($id) => $this->clean($this->get(route('panel.mill_runs.show', $id)))->assertSee('নমুনা'));
    }

    public function test_the_first_page_shows_only_what_the_business_does(): void
    {
        $home = $this->clean($this->get(route('panel.home')));
        $home->assertSee('ধান কিনলাম')->assertSee('প্রথম ধান কেনা লিখুন');
        MillSettings::save($this->business, ['storage'], null);
        $this->clean($this->get(route('panel.home')))->assertDontSee('ধান কিনলাম')->assertDontSee('প্রথম ধান কেনা লিখুন');
        MillSettings::save($this->business, ['mill'], null);
        $this->clean($this->get(route('panel.home')))->assertSee('ভাঙালাম')->assertDontSee('হিমাগারের ঘর যোগ করুন');
    }
}
