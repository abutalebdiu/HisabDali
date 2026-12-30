<?php

namespace App\Modules\Locations\Tests;

use App\Models\AuditLog;
use App\Models\District;
use App\Models\Union;
use App\Models\Upazila;
use App\Models\User;
use App\Modules\Locations\Support\LocationSearch;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** M03.02, M03.03 (batch 50): metropolitan thanas and the wards they cover, and the kinds of a place in groups. */
class MetroThanaTest extends TestCase
{
    use LocationTree;
    use RefreshDatabase;

    private array $tree;

    private Upazila $city;

    private Union $ward;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->tree = $this->locationTree();
        $this->city = Upazila::create(['district_id' => $this->tree['district']->id, 'type' => 'city_corporation', 'name_bn' => 'ঢাকা উত্তর সিটি কর্পোরেশন', 'name_en' => 'Dhaka North City Corporation']);
        $this->ward = Union::create(['upazila_id' => $this->city->id, 'type' => 'ward', 'name_bn' => 'ওয়ার্ড ১২', 'name_en' => 'Ward 12']);
        $this->signInFor('admin');
    }

    private function thana(string $bn, string $en, array $wards = [], array $more = [])
    {
        return $this->post(route('admin.locations.store', 'upazila'), $more + ['parent_id' => $this->tree['district']->id, 'type' => 'thana', 'name_bn' => $bn, 'name_en' => $en, 'police' => 'dmp', 'linked_ward_ids' => $wards]);
    }

    public function test_a_ward_of_two_thanas(): void
    {
        $this->get(route('admin.locations.create', ['upazila', 'parent' => $this->tree['district']->id]))->assertOk()->assertSee('ওয়ার্ড ১২');
        $this->thana('মিরপুর', 'Mirpur', [$this->ward->id])->assertSessionHasNoErrors();
        $this->thana('পল্লবী', 'Pallabi', [$this->ward->id])->assertSessionHasNoErrors();
        $mirpur = Upazila::where('name_en', 'Mirpur')->sole();
        $this->assertSame(['DMP', 1], [$mirpur->police, $mirpur->wards()->count()]);
        $this->assertSame(2, AuditLog::where('event', 'core.location.link.added')->count());

        // AC-M03.02-03 and the second line of the address.
        $this->getJson(route('admin.locations.api_show', ['union', $this->ward->id]))->assertOk()->assertJsonCount(2, 'data.metro_thanas')->assertJsonPath('data.metro_thanas.0.name_bn', 'পল্লবী')->assertJsonPath('data.display_label', 'ওয়ার্ড ১২, ঢাকা উত্তর সিটি কর্পোরেশন, ঢাকা');
        $this->getJson(route('locations.api_children', ['union', 'parent' => $this->city->id]))->assertOk()->assertJsonCount(2, 'data.0.metro_thanas');
        $this->get(route('admin.locations.show', ['union', $this->ward->id]))->assertOk()->assertSee('থানা: পল্লবী, মিরপুর');
        $this->get(route('admin.locations.show', ['upazila', $mirpur->id]))->assertOk()->assertSee('ওয়ার্ড ১২')->assertSee('DMP');

        // A tick taken off is taken off, and stays in the log.
        $this->get(route('admin.locations.edit', ['upazila', $mirpur->id]))->assertOk()->assertSee('value="'.$this->ward->id.'" checked', false);
        $this->put(route('admin.locations.update', ['upazila', $mirpur->id]), ['parent_id' => $this->tree['district']->id, 'type' => 'thana', 'name_bn' => 'মিরপুর', 'name_en' => 'Mirpur', '_ticks' => ['linked_ward_ids']])->assertSessionHasNoErrors();
        $this->assertSame(0, $mirpur->wards()->count());
        $this->assertSame(1, AuditLog::where('event', 'core.location.link.removed')->count());
    }

    public function test_the_thana_is_an_extra_line_on_a_persons_address(): void
    {
        $this->thana('মিরপুর', 'Mirpur', [$this->ward->id])->assertSessionHasNoErrors();
        $user = User::factory()->create(['location_level' => 'union', 'location_id' => $this->ward->id]);
        $this->actingAs($user)->get(route('account.profile.edit'))->assertOk()->assertSee('থানা: মিরপুর');
    }

    /** AC-M03.02-02. */
    public function test_a_ward_of_another_district_is_refused(): void
    {
        $other = District::create(['division_id' => $this->tree['division']->id, 'key' => 'gazipur', 'name_bn' => 'গাজীপুর', 'name_en' => 'Gazipur', 'geo_code' => '3033']);
        $city = Upazila::create(['district_id' => $other->id, 'type' => 'city_corporation', 'name_bn' => 'গাজীপুর সিটি কর্পোরেশন', 'name_en' => 'Gazipur City Corporation']);
        $ward = Union::create(['upazila_id' => $city->id, 'type' => 'ward', 'name_bn' => 'ওয়ার্ড ১']);

        $this->thana('মিরপুর', 'Mirpur', [$this->ward->id, $ward->id])->assertSessionHasErrors(['linked_ward_ids' => 'অন্য জেলার ওয়ার্ড এই থানার সাথে যুক্ত করা যাবে না']);
        // A union is no ward of a city, and nonsense is refused.
        $this->thana('মিরপুর', 'Mirpur', [$this->tree['union']->id])->assertSessionHasErrors('linked_ward_ids');
        $this->thana('মিরপুর', 'Mirpur', ['x'])->assertSessionHasErrors('linked_ward_ids.0');
        $this->thana('মিরপুর', 'Mirpur', [], ['police' => 'পুলিশ'])->assertSessionHasErrors('police');
        $this->assertSame(0, Upazila::where('type', 'thana')->count());
    }

    /** FR-M03.02-03. */
    public function test_a_thana_is_no_step_of_an_address(): void
    {
        $this->thana('মিরপুর', 'Mirpur')->assertSessionHasNoErrors();
        $thana = Upazila::where('type', 'thana')->sole();
        $district = $this->tree['district']->id;

        $this->assertArrayNotHasKey($thana->id, Upazila::options($district));
        // AC-M03.02-01: two groups.
        $this->assertSame(['সিটি কর্পোরেশন', 'উপজেলা'], array_keys(Upazila::groupedOptions($district)));
        $this->assertSame(['ইউনিয়ন', 'পৌরসভা'], array_keys(Union::groupedOptions($this->tree['savar']->id)));
        $this->getJson(route('admin.locations.api_children', ['upazila', 'parent' => $district]))->assertOk()->assertJsonCount(3, 'data')->assertJsonMissing(['name_en' => 'Mirpur'])->assertJsonPath('data.0.type', 'city_corporation');
        $this->getJson(route('admin.locations.api_search', ['q' => 'mirpur']))->assertOk()->assertJsonCount(0, 'data');
        $this->assertCount(1, LocationSearch::run('mirpur', withThanas: true));
        $this->get(route('admin.locations.index', ['q' => 'মিরপুর']))->assertOk()->assertSee('মিরপুর, ঢাকা');
        $this->assertNull(Upazila::findByDistrictKey('dhaka', 'মিরপুর থানা'));

        // Nothing under it, no ward under an upazila (AC-M03.03-02), and an upazila with unions does not become one.
        $union = ['type' => 'union', 'name_bn' => 'নতুন', 'name_en' => 'Notun'];
        $this->post(route('admin.locations.store', 'union'), ['parent_id' => $thana->id] + $union)->assertSessionHasErrors('type');
        $this->post(route('admin.locations.store', 'union'), ['parent_id' => $this->tree['savar']->id, 'type' => 'ward', 'name_bn' => 'ওয়ার্ড ১'])->assertSessionHasErrors('type');
        $this->put(route('admin.locations.update', ['upazila', $this->tree['savar']->id]), ['parent_id' => $district, 'type' => 'thana', 'name_bn' => 'সাভার', 'name_en' => 'Savar', 'geo_code' => '302672'])->assertSessionHasErrors('type');
    }

    public function test_the_page_of_an_upazila_shows_its_kinds_in_groups(): void
    {
        $url = fn (array $q = []) => route('admin.locations.show', ['upazila', $this->tree['savar']->id] + $q);
        $this->get($url())->assertOk()->assertSee('সব ধরন (২)')->assertSee('ইউনিয়ন (১)')->assertSee('পৌরসভা (১)')->assertSeeInOrder(['আশুলিয়া', 'সাভার পৌরসভা']);
        $this->get($url(['kind' => 'pourashava']))->assertOk()->assertSee('সাভার পৌরসভা')->assertDontSee('আশুলিয়া');
        $this->withSession(['locale' => 'en'])->get($url())->assertOk()->assertDontSee('locations.');
    }

    public function test_a_form_opened_before_another_change_is_refused(): void
    {
        $savar = $this->tree['savar'];
        $form = ['parent_id' => $this->tree['district']->id, 'type' => 'upazila', 'name_bn' => 'সাভার', 'name_en' => 'Savar Town', 'geo_code' => '302672'];
        $this->get(route('admin.locations.edit', ['upazila', $savar->id]))->assertOk()->assertSee('name="seen" value="'.$savar->fresh()->updated_at->timestamp.'"', false)->assertSee('০টি ব্যবসা');
        $this->put(route('admin.locations.update', ['upazila', $savar->id]), $form + ['seen' => '123'])->assertSessionHasErrors('name_bn');
        $this->put(route('admin.locations.update', ['upazila', $savar->id]), $form + ['seen' => (string) $savar->fresh()->updated_at->timestamp])->assertSessionHasNoErrors();
        $this->assertSame('Savar Town', $savar->fresh()->name_en);
        $this->assertSame(1, AuditLog::where('event', 'core.location.location.updated')->count());
    }
}
