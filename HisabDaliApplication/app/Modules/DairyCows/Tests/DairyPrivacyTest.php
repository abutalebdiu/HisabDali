<?php

namespace App\Modules\DairyCows\Tests;

use App\Modules\CarePlans\Support\CareNews;
use App\Modules\CarePlans\Support\CareTasks;
use App\Modules\DairyBreeding\Support\Breeding;
use App\Modules\DairyMilk\Support\Milkings;
use App\Modules\Livestock\Models\LivestockRecord;
use App\Modules\Livestock\Models\LivestockUnit;
use App\Modules\Reports\Support\ReportAccess;
use App\Modules\Reports\Support\ReportRegistry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M58 What a helper may not see or change on a dairy farm, what of M30 is not here, and values no form would send. Added by hand (batch 35, review). */
class DairyPrivacyTest extends TestCase
{
    use DairySetup;
    use RefreshDatabase;

    private const HELPER = ['agri.livestock.unit.view', 'agri.livestock.record.create', 'agri.livestock.plan.view'];

    public function test_a_helper_sees_no_cost_on_the_pages_of_records(): void
    {
        $cow = $this->dairyCow();
        $record = $this->record($cow, 'treatment', ['name' => 'ইনজেকশন', 'source' => 'bought', 'cost_paisa' => 35000, 'pay' => 'now', 'payment_account_id' => $this->account('1010')]);
        $pages = [route('panel.livestock.records.show', $record), route('panel.livestock.records.index'), route('panel.livestock.show', $cow), route('panel.dairy_cows.show', $cow), route('panel.dairy_health.index')];
        $this->get($pages[0])->assertOk()->assertSee('৳৩৫০');
        $this->get($pages[1])->assertOk()->assertSee('৳৩৫০');

        $this->only(self::HELPER);
        foreach ($pages as $url) {
            $this->get($url)->assertOk()->assertSee('ইনজেকশন')->assertDontSee('৳')->assertDontSee('৩৫০');
        }

        $this->only([...self::HELPER, 'agri.livestock.profit.view']);
        $this->get($pages[0])->assertOk()->assertSee('৳৩৫০');
    }

    public function test_ponds_and_the_report_of_fish_stay_with_the_module_of_animals(): void
    {
        $this->get(route('panel.livestock.create'))->assertOk()->assertDontSee('form=pond', false);
        $this->get(route('panel.livestock.create', ['form' => 'pond']))->assertOk()->assertDontSee('name="water_area"', false);
        $this->post(route('panel.livestock.store'), ['form_key' => (string) Str::uuid(), 'form' => 'pond', 'kind' => 'fish', 'name' => 'পুকুর', 'got' => 'had', 'got_on' => '2026-12-01', 'ownership' => 'own'])->assertSessionHasErrors('form');
        $this->assertSame(0, LivestockUnit::query()->count());
        $sees = fn ($user, $business, string $key) => ReportAccess::canView($business, $user, ReportRegistry::find($key));
        $this->assertSame([false, true, false], array_map(fn (string $k) => $sees($this->user, $this->business, $k), ['agri.livestock.profit', 'agri.livestock.dairy_costs', 'agri.livestock.poultry_profit']));

        [$user, $farm] = $this->owner('farm');
        $this->livestockOn($farm);
        $this->get(route('panel.livestock.create', ['form' => 'pond']))->assertOk()->assertSee('name="water_area"', false);
        $this->get(route('panel.livestock.create'))->assertOk()->assertSee('form=pond', false);
        $this->assertSame([true, false], array_map(fn (string $k) => $sees($user, $farm, $k), ['agri.livestock.profit', 'agri.livestock.dairy_costs']));
    }

    public function test_a_helper_changes_only_the_milk_he_wrote(): void
    {
        $cow = $this->dairyCow();
        $id = (string) $cow->id;
        $this->milk($cow, '2026-12-22', 'morning', 6);
        $this->only(self::HELPER);
        $send = fn (string $time, string $litre, string $was) => $this->from(route('panel.dairy_milk.index'))->post(route('panel.dairy_milk.save'), ['day' => '2026-12-22', 'time' => $time, 'milk' => [$id => $litre], 'was' => [$id => $was]]);
        $send('morning', '৭', '6')->assertSessionHasErrors('milk');
        $send('morning', '', '6')->assertSessionHasErrors('milk');
        $this->assertSame(6.0, $this->litre($cow, '2026-12-22', 'morning'));
        $this->get(route('panel.dairy_milk.index'))->assertOk();
        // Leaving it as it is is no change, and his own he puts right.
        $send('morning', '৬', '6')->assertSessionHasNoErrors();
        $send('evening', '৪', '')->assertSessionHasNoErrors();
        $send('evening', '৪.৫', '4')->assertSessionHasNoErrors();
        $this->assertSame([6.0, 4.5], [$this->litre($cow, '2026-12-22', 'morning'), $this->litre($cow, '2026-12-22', 'evening')]);

        $this->only([...self::HELPER, 'agri.livestock.record.cancel']);
        $send('morning', '৭', '6')->assertSessionHasNoErrors();
        $this->assertSame(7.0, $this->litre($cow, '2026-12-22', 'morning'));
        $this->assertSame(1, LivestockRecord::query()->standing()->where('kind', 'milk')->where('details->at', 'morning')->count());
        $this->assertSame(0, Milkings::write($this->business, '2026-12-22', 'morning', [], [], [], [], (string) $this->user->id, false));
    }

    public function test_excel_needs_the_right_to_export(): void
    {
        $this->milk($this->dairyCow(), '2026-12-22', 'morning', 6);
        $files = [route('panel.dairy_cows.export'), route('panel.dairy_milk.export')];
        $this->get(route('panel.dairy_cows.index'))->assertOk()->assertSee('dairy_cows/export', false);
        $this->only(self::HELPER);
        foreach ($files as $file) {
            $this->get($file)->assertForbidden();
        }
        $this->get(route('panel.dairy_cows.index'))->assertOk()->assertDontSee('dairy_cows/export', false);
        $this->get(route('panel.dairy_milk.month'))->assertOk()->assertDontSee('dairy_milk/export', false);
        $this->get(route('panel.dairy_cows.print'))->assertOk();
        $this->only([...self::HELPER, 'core.report.report.export']);
        $this->get($files[0])->assertOk();
        $this->get(route('panel.dairy_milk.month'))->assertOk()->assertSee('dairy_milk/export', false);
    }

    public function test_the_notice_of_vaccines_goes_only_to_who_may_see_the_plans(): void
    {
        $cow = $this->dairyCow();
        CareTasks::add(collect([$cow]), null, ['form_key' => (string) Str::uuid(), 'kind' => 'vaccine', 'name' => 'ক্ষুরা রোগের টিকা', 'due_on' => '2026-12-22'], (string) $this->user->id);
        $this->only(['agri.livestock.unit.view', 'agri.livestock.record.create']);
        $helper = (string) auth()->id();
        $this->assertSame(1, CareNews::run());
        $this->assertSame([1, 0], [DB::table('notifications')->where('user_id', $this->user->id)->where('channel', 'in_app')->count(), DB::table('notifications')->where('user_id', $helper)->count()]);
    }

    public function test_values_no_form_would_send(): void
    {
        $cow = $this->dairyCow();
        // A calving of the year one is no day of a calf that comes.
        $key = fn () => ['form_key' => (string) Str::uuid(), 'on' => '2026-12-20'];
        $this->post(route('panel.dairy_breeding.store', [$cow, 'known']), $key() + ['expected_on' => '0001-01-01'])->assertSessionHasErrors('expected_on');
        $this->post(route('panel.dairy_breeding.store', [$cow, 'known']), $key() + ['expected_on' => '২০২৭-০২-১০'])->assertSessionHasNoErrors();
        $this->assertSame('2027-02-10', Breeding::latest($cow)->expected_on->toDateString());

        // A list in a field that this form did not ask for: refused for its own reason, and the page of the form opens.
        $list = ['x' => ['y' => 'z']];
        $this->from($at = route('panel.dairy_cows.create'))->post(route('panel.dairy_cows.store'), ['form_key' => 'x', 'got' => 'had', 'price' => $list, 'pay' => $list, 'paid' => $list, 'party_id' => $list, 'party_name' => $list])->assertRedirect($at)->assertSessionHasErrors('form_key');
        $this->get($at)->assertOk();
        $this->from($at = route('panel.dairy_feed.index'))->post(route('panel.dairy_feed.store'), ['form_key' => 'x', 'source' => 'none', 'cost' => $list, 'pay' => $list, 'party_id' => $list])->assertRedirect($at)->assertSessionHasErrors('form_key');
        $this->get($at)->assertOk();
    }
}
