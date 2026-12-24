<?php

namespace App\Modules\CommunityWorks\Tests;

use App\Modules\CommunityWorks\Models\CommunityWork;
use App\Modules\Flats\Tests\BuildingSetup;
use App\Modules\Funds\Support\FundBook;
use App\Modules\Funds\Support\FundMoves;
use App\Modules\Funds\Support\Funds;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M50.04 A big repair of a building, paid out of the reserve fund. Added by hand (batch 31). */
class BuildingWorkTest extends TestCase
{
    use BuildingSetup;
    use RefreshDatabase;

    public function test_a_repair_is_paid_from_the_reserve_fund(): void
    {
        $this->setUpBuilding();
        $business = $this->building;
        $user = (string) auth()->id();
        $reserve = FundBook::reserve($business, $user);
        FundMoves::move($business, null, (string) $reserve->getKey(), 500_00, '2026-12-20', 'শুরুর টাকা', $user);
        $this->get(route('panel.building_works.create'))->assertOk()->assertSee('name="fund_id"', false)->assertDontSee('name="is_event"', false);
        $this->post(route('panel.building_works.store'), ['name' => 'লিফট মেরামত', 'is_event' => '1', 'budget' => '1000', 'fund_id' => (string) $reserve->getKey(), 'starts_on' => '2026-12-20', 'started' => '1', 'form_key' => (string) Str::uuid()])->assertSessionHasNoErrors();
        $work = CommunityWork::query()->with('operation')->sole();
        $this->assertSame([false, 'active'], [$work->is_event, $work->state()]);
        $this->assertStringStartsWith('BW', $work->number());

        $this->get(route('panel.building_works.cost', $work))->assertOk();
        $heading = (string) DB::table('accounts')->where('business_id', $business->getKey())->where('code', '5969')->value('id');
        $cash = (string) DB::table('accounts')->where('business_id', $business->getKey())->where('code', '1010')->value('id');
        $cost = fn (string $amount) => $this->post(route('panel.building_works.cost.store', $work), ['form_key' => (string) Str::uuid(), 'amount' => $amount, 'day' => '2026-12-22', 'heading_id' => $heading, 'account_id' => $cash, 'fund_id' => (string) $reserve->getKey(), 'words' => 'মোটর']);
        $cost('600')->assertSessionHasErrors('fund_id');
        $cost('৪০০')->assertSessionHasNoErrors();
        $this->assertSame(100_00, Funds::money((string) $business->getKey(), (string) $reserve->getKey()));

        foreach (['index', 'report'] as $page) {
            $this->get(route('panel.building_works.'.$page))->assertOk()->assertSee('লিফট মেরামত');
        }
        $this->get(route('panel.building_works.show', $work))->assertOk()->assertSee(__('flat_costs.work.title'));
        $this->get(route('panel.building_works.print', $work))->assertOk();
        $this->get(route('panel.club_programs.index'))->assertRedirect(route('panel.home'));
    }
}
