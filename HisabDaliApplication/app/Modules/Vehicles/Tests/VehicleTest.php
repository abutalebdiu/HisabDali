<?php

namespace App\Modules\Vehicles\Tests;

use App\Models\Asset;
use App\Models\AuditLog;
use App\Models\Document;
use App\Modules\Assets\Database\Seeders\AssetTypeSeeder;
use App\Modules\Assets\Support\AssetRegister;
use App\Modules\Assets\Support\AssetRuleException;
use App\Modules\EntityTypes\Database\Seeders\EntityTypeSeeder;
use App\Modules\Parties\Models\Party;
use App\Modules\Vehicles\Models\VehicleDetail;
use App\Modules\Vehicles\Support\Vehicles;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** M37.01 Vehicles: numbers in Bangla and English, names, private numbers, old doubles, rights, another business. Added by hand (batch 21). */
class VehicleTest extends TestCase
{
    use RefreshDatabase, VehicleTestSetup;

    protected function setUp(): void
    {
        parent::setUp();
        $this->clockAt('2026-12-22 12:00');
    }

    private function fields(array $data = []): array
    {
        return array_replace(['vehicle_kind' => 'cng', 'reg_no' => 'ঢাকা মেট্রো-থ ১১-২৩৪৫', 'name' => '', 'ownership' => 'own'], $data);
    }

    public function test_a_vehicle_is_added_with_bangla_digits_and_named_by_its_number(): void
    {
        [, $business] = $this->owner();
        $this->get(route('panel.vehicles.index'))->assertOk()->assertSee(__('vehicles.none'));
        $this->get(route('panel.vehicles.create'))->assertOk()->assertSee('ইজিবাইক');
        $this->post(route('panel.vehicles.store'), $this->fields(['made_year' => '২০২১', 'seats' => '৩', 'engine_no' => 'eng-৪৫৬৭', 'chassis_no' => 'CH998877', 'purchase_cost' => '৪,৫০,০০০', 'purchase_date' => '2021-07-01', 'colour' => 'সবুজ', 'photo' => $this->picture()]))
            ->assertSessionHasNoErrors()->assertRedirect();

        $vehicle = Vehicles::query($business)->sole();
        $detail = VehicleDetail::query()->sole();
        $this->assertSame(['সিএনজি ঢাকা মেট্রো-থ ১১-২৩৪৫', 'DHAKAMETROTHA112345', 'cng', 45000000, false], [$vehicle->name, $vehicle->reg_key, Vehicles::kindOf($vehicle), $vehicle->purchase_cost_paisa, $vehicle->reg_double]);
        $this->assertSame([2021, 3, 'ENG-4567', 'CH998877'], [$detail->made_year, $detail->seats, $detail->engine_no, $detail->chassis_no]);
        $this->assertSame('সিএনজি ঢাকা মেট্রো-থ ১১-২৩৪৫', Vehicles::label($vehicle));
        $this->assertSame(1, Document::forOwner($vehicle)->where('kind', 'photo')->count());
        $this->get(route('panel.vehicles.show', $vehicle))->assertOk()->assertSee('ENG-4567')->assertSee(__('vehicles.nobody'))->assertSee('সবুজ')->assertSee('৳৪,৫০,০০০');
        $this->get(route('panel.assets.show', $vehicle))->assertOk()->assertSee(route('panel.vehicles.show', $vehicle))->assertDontSee('ENG-4567');

        // Found in both ways of writing, and by a part of it.
        foreach (['Dhaka Metro Tha', '২৩৪৫', '2345', 'মেট্রো-থ', 'সিএনজি', (string) $vehicle->code] as $term) {
            $this->get(route('panel.vehicles.index', ['q' => $term]))->assertOk()->assertSee(route('panel.vehicles.show', $vehicle));
        }
        $this->get(route('panel.vehicles.index', ['q' => '9999']))->assertOk()->assertSee(__('ui.no_match'));
        $this->get(route('panel.vehicles.index', ['kind' => 'truck']))->assertOk()->assertSee(__('ui.no_match'));
        $this->get(route('panel.vehicles.index', ['kind' => 'cng', 'papers' => 'missing']))->assertOk()->assertSee(route('panel.vehicles.show', $vehicle));
        $this->get(route('panel.vehicles.index', ['papers' => 'over']))->assertOk()->assertDontSee(route('panel.vehicles.show', $vehicle));
    }

    public function test_the_same_number_in_english_is_refused_on_every_way_in(): void
    {
        [, $business] = $this->owner();
        $first = $this->vehicle($business, 'ঢাকা থ ১১-২৩৪৫');
        $this->from('/x')->post(route('panel.vehicles.store'), $this->fields(['reg_no' => 'Dhaka Tha 11 2345']))->assertSessionHasErrors('reg_no');
        $this->post(route('panel.assets.store'), ['asset_type' => 'vehicle', 'name' => 'অন্য গাড়ি', 'ownership' => 'own', 'attributes' => ['reg_no' => 'DHAKA-THA-11-2345']])->assertSessionHasErrors('attributes.reg_no');
        $this->assertSame(1, Vehicles::query($business)->count());

        try {
            AssetRegister::create('vehicle', ['name' => 'আরেকটি', 'ownership' => 'own'], ['reg_no' => 'dhaka tha 112345'], $business);
            $this->fail('the register itself refuses it too');
        } catch (AssetRuleException $e) {
            $this->assertStringContainsString($first->code, $e->getMessage());
        }

        // A sold one gives its number free, and then cannot come back with it.
        AssetRegister::changeStatus($first, Asset::SOLD, 'বিক্রি করেছি');
        $this->post(route('panel.vehicles.store'), $this->fields(['reg_no' => 'Dhaka Tha 11 2345']))->assertSessionHasNoErrors();
        $this->expectException(AssetRuleException::class);
        AssetRegister::restore($first->fresh());
    }

    public function test_a_name_is_needed_without_a_number_and_moves_with_the_number(): void
    {
        [, $business] = $this->owner();
        $this->post(route('panel.vehicles.store'), $this->fields(['vehicle_kind' => 'easybike', 'reg_no' => '']))->assertSessionHasErrors(['name' => __('vehicles.errors.name_needed')]);
        $this->post(route('panel.vehicles.store'), $this->fields(['reg_no' => 'ঢাকা থ']))->assertSessionHasErrors('reg_no');
        $this->post(route('panel.vehicles.store'), $this->fields(['vehicle_kind' => 'rocket']))->assertSessionHasErrors('vehicle_kind');
        $this->post(route('panel.vehicles.store'), $this->fields(['vehicle_kind' => 'easybike', 'reg_no' => '', 'name' => 'লাল গাড়ি']))->assertSessionHasNoErrors();
        $bike = Vehicles::query($business)->sole();
        $this->assertSame([null, 'ইজিবাইক লাল গাড়ি'], [$bike->reg_key, Vehicles::label($bike)]);
        // Two without a number are fine, two of one name are not.
        $this->post(route('panel.vehicles.store'), $this->fields(['vehicle_kind' => 'easybike', 'reg_no' => '', 'name' => 'লাল  গাড়ি']))->assertSessionHasErrors('name');
        $this->post(route('panel.vehicles.store'), $this->fields(['vehicle_kind' => 'easybike', 'reg_no' => '', 'name' => 'নীল গাড়ি']))->assertSessionHasNoErrors();

        $this->post(route('panel.vehicles.store'), $this->fields())->assertSessionHasNoErrors();
        $cng = Vehicles::query($business)->whereNotNull('reg_key')->sole();
        $this->put(route('panel.vehicles.update', $cng), $this->fields(['name' => $cng->name, 'reg_no' => 'ঢাকা মেট্রো-থ ১১-৯৯৯৯', 'brand' => 'Bajaj']))->assertSessionHasNoErrors()->assertRedirect(route('panel.vehicles.show', $cng));
        $this->assertSame(['সিএনজি ঢাকা মেট্রো-থ ১১-৯৯৯৯', 'DHAKAMETROTHA119999'], [$cng->fresh()->name, $cng->fresh()->reg_key]);
        // The same when the page is in English now.
        app()->setLocale('en');
        $this->withSession(['locale' => 'en'])->put(route('panel.vehicles.update', $cng), $this->fields(['name' => $cng->fresh()->name, 'reg_no' => 'Dhaka Metro-Tha 11-7777']))->assertSessionHasNoErrors();
        $this->assertSame('CNG Dhaka Metro-Tha 11-7777', $cng->fresh()->name);
        app()->setLocale('bn');
        $this->withSession(['locale' => 'bn']);
        // A name of its own stays.
        $this->put(route('panel.vehicles.update', $cng), $this->fields(['name' => 'বড় ভাইয়ের সিএনজি', 'reg_no' => 'ঢাকা মেট্রো-থ ১১-৯৯৯৯']))->assertSessionHasNoErrors();
        $this->put(route('panel.vehicles.update', $cng), $this->fields(['name' => 'বড় ভাইয়ের সিএনজি', 'reg_no' => 'ঢাকা মেট্রো-থ ১১-৮৮৮৮']))->assertSessionHasNoErrors();
        $this->assertSame('বড় ভাইয়ের সিএনজি', $cng->fresh()->name);
    }

    public function test_hired_needs_somebody_and_other_fields_of_the_asset_stay(): void
    {
        [, $business] = $this->owner();
        $party = Party::query()->create(['name' => 'গাড়ির মালিক']);
        $this->post(route('panel.vehicles.store'), $this->fields(['ownership' => 'hired']))->assertSessionHasErrors('owner_party_id');
        $vehicle = $this->vehicle($business);
        AssetRegister::update($vehicle, ['address' => 'গলির মাথা'], ['color_code' => 'x7'] + $vehicle->typeAttributes(), $business);
        $this->put(route('panel.vehicles.update', $vehicle), $this->fields(['reg_no' => 'ঢাকা থ ১১-২৩৪৫', 'ownership' => 'hired', 'owner_party_id' => $party->id, 'purchase_cost' => '500']))->assertSessionHasNoErrors();
        $fresh = $vehicle->fresh();
        $this->assertSame(['hired', (string) $party->id, null, 'গলির মাথা', 'x7'], [$fresh->ownership, (string) $fresh->owner_party_id, $fresh->purchase_cost_paisa, $fresh->address, $fresh->typeAttribute('color_code')]);
        $this->get(route('panel.vehicles.show', $vehicle))->assertOk()->assertSee('গাড়ির মালিক');
    }

    public function test_private_numbers_and_rights(): void
    {
        [, $business] = $this->owner();
        $vehicle = $this->vehicle($business, data: ['engine_no' => 'ENGSECRET1', 'chassis_no' => 'CHASECRET2', 'purchase_cost_paisa' => 100]);
        Vehicles::save($business, $vehicle, ['vehicle_kind' => 'cng', 'reg_no' => 'ঢাকা থ ১১-২৩৪৫', 'name' => $vehicle->name, 'ownership' => 'own', 'engine_no' => 'ENGSECRET3', 'colour' => 'নীল']);
        $log = AuditLog::query()->where('event', 'transport.vehicle.vehicle.updated')->sole();
        $this->assertSame([['colour' => [null, 'নীল']], ['numbers' => ['engine_no']]], [$log->changes, $log->meta]);
        $this->assertStringNotContainsString('SECRET', json_encode(AuditLog::query()->withoutGlobalScopes()->get()->toArray()));

        $this->signInStaff($business, 'viewer');
        $this->get(route('panel.vehicles.show', $vehicle))->assertOk()->assertSee('নীল')->assertDontSee('ENGSECRET3')->assertDontSee('CHASECRET2')->assertDontSee(route('panel.vehicles.edit', $vehicle));
        $this->get(route('panel.vehicles.create'))->assertForbidden();
        $this->put(route('panel.vehicles.update', $vehicle), $this->fields())->assertForbidden();
        $this->get(route('panel.vehicle_papers.settings'))->assertForbidden();
        $this->signInStaff($business, 'manager');
        $this->get(route('panel.vehicles.show', $vehicle))->assertOk()->assertSee('ENGSECRET3');

        // Another business, and a business without M37.
        [, $other] = $this->owner();
        $this->get(route('panel.vehicles.show', $vehicle))->assertNotFound();
        $this->put(route('panel.vehicles.update', $vehicle), $this->fields())->assertNotFound();
        $this->get(route('panel.vehicles.index', ['q' => '2345']))->assertOk()->assertDontSee('২৩৪৫');
        $this->assertSame(0, Vehicles::query($other)->count());
        // The same number in another business is somebody else's matter.
        $this->post(route('panel.vehicles.store'), $this->fields(['reg_no' => 'ঢাকা থ ১১-২৩৪৫']))->assertSessionHasNoErrors();
        $this->owner('retail');
        $this->assertNotSame(200, $this->get(route('panel.vehicles.index'))->status());
        // An asset that is no vehicle has no vehicle page.
        [, $third] = $this->owner();
        $pump = AssetRegister::create('machine', ['name' => 'পাম্প', 'ownership' => 'own'], [], $third);
        $this->get(route('panel.vehicles.show', $pump))->assertNotFound();
    }

    public function test_old_vehicles_with_the_same_number_are_marked_not_lost(): void
    {
        [, $business] = $this->owner();
        $ids = [];
        // Rows as batch 20 left them: the same number twice, written differently, and one already closed.
        foreach ([['গাড়ি ক', 'ঢাকা থ ১১-২৩৪৫', 'active'], ['গাড়ি খ', 'Dhaka Tha 11-2345', 'active'], ['গাড়ি গ', 'ঢাকা থ ১১-২৩৪৫', 'archived'], ['গাড়ি ঘ', '', 'active']] as $i => [$name, $reg, $status]) {
            $asset = (new Asset)->forceFill(['business_id' => $business->id, 'asset_type' => 'vehicle', 'name' => $name, 'code' => 'AS-00'.($i + 1), 'status' => $status, 'attributes' => array_filter(['reg_no' => $reg]), 'created_at' => now()->addMinutes($i)]);
            $asset->save();
            $ids[] = (string) $asset->id;
        }
        $migration = require base_path('app/Modules/Vehicles/Database/Migrations/2026_12_26_104000_create_vehicle_details_table.php');
        $migration->down();
        $migration->up();
        $rows = DB::table('assets')->whereIn('id', $ids)->orderBy('code')->get();
        $this->assertSame([['DHAKATHA112345', false], ['DHAKATHA112345', true], ['DHAKATHA112345', false], [null, false]], $rows->map(fn ($r) => [$r->reg_key, $r->reg_double])->all());

        $this->get(route('panel.vehicles.index'))->assertOk()->assertSee(__('vehicles.double'));
        [$first, $second] = [Asset::query()->find($ids[0]), Asset::query()->find($ids[1])];
        // Both can still be changed; a third one is refused; after a change of the number the mark is gone.
        foreach ([[$first, 'ঢাকা থ ১১-২৩৪৫'], [$second, 'Dhaka Tha 11-2345']] as [$vehicle, $reg]) {
            $this->put(route('panel.vehicles.update', $vehicle), $this->fields(['reg_no' => $reg, 'name' => $vehicle->name, 'colour' => 'সবুজ']))->assertSessionHasNoErrors();
        }
        $this->assertSame([false, true], [$first->fresh()->reg_double, $second->fresh()->reg_double]);
        $this->post(route('panel.vehicles.store'), $this->fields(['reg_no' => 'ঢাকা থ ১১-২৩৪৫']))->assertSessionHasErrors('reg_no');
        $this->put(route('panel.vehicles.update', $second), $this->fields(['reg_no' => 'ঢাকা থ ১১-২৩৫৪', 'name' => 'গাড়ি খ']))->assertSessionHasNoErrors();
        $this->assertFalse($second->fresh()->reg_double);
        $this->get(route('panel.vehicles.index'))->assertOk()->assertDontSee(__('vehicles.double'));
    }

    public function test_the_kinds_of_the_asset_form_grow_without_losing_any(): void
    {
        $this->owner();
        (new EntityTypeSeeder)->run();
        (new AssetTypeSeeder)->run();
        $keys = \App\Models\FieldDefinition::query()->where('type_key', 'vehicle')->where('field_key', 'vehicle_kind')->sole()->optionKeys();
        $this->assertSame(['van', 'pickup', 'truck', 'motorcycle', 'boat', 'cng', 'auto', 'easybike', 'car', 'micro', 'bus', 'other'], $keys);
        (new AssetTypeSeeder)->run();
        $this->assertCount(12, \App\Models\FieldDefinition::query()->where('field_key', 'vehicle_kind')->sole()->optionKeys());
        $this->assertEqualsCanonicalizing($keys, \App\Modules\Vehicles\Support\VehicleSettings::KINDS);
    }

    public function test_every_page_in_english_has_its_words(): void
    {
        [$user, $business] = $this->owner();
        $user->forceFill(['locale' => 'en'])->save();
        app()->setLocale('en');
        $vehicle = $this->vehicle($business, 'Dhaka Tha 11-2345', 'cng', ['brand' => 'Bajaj', 'fuel' => 'cng', 'seats' => 3, 'load_kg' => 200, 'made_year' => 2020, 'route' => 'A', 'stand' => 'B', 'colour' => 'Green', 'purchase_date' => '2020-01-01', 'notes' => 'n']);
        foreach (['panel.vehicles.index', 'panel.vehicles.create', 'panel.vehicle_papers.index', 'panel.vehicle_papers.print', 'panel.vehicle_papers.settings'] as $route) {
            $this->clean($this->withSession(['locale' => 'en'])->get(route($route))->assertOk()->getContent(), $route);
        }
        $this->clean($this->get(route('panel.vehicles.show', $vehicle))->assertOk()->assertSee('CNG Dhaka Tha 11-2345')->getContent(), 'show');
        $this->clean($this->get(route('panel.vehicles.edit', $vehicle))->assertOk()->getContent(), 'edit');
        $this->assertSame(array_keys(\Illuminate\Support\Arr::dot(require base_path('app/Modules/Vehicles/lang/bn/vehicles.php'))), array_keys(\Illuminate\Support\Arr::dot(require base_path('app/Modules/Vehicles/lang/en/vehicles.php'))));
    }

    /** No key of a lang file left in the page. */
    private function clean(string $html, string $page): void
    {
        $this->assertDoesNotMatchRegularExpression('/>\s*(vehicles|drivers|vehicle_duties|documents|ui|assets)\.[a-z_.]+\s*</', $html, $page);
        $this->assertStringContainsString('lang="en"', $html, $page);
    }
}
