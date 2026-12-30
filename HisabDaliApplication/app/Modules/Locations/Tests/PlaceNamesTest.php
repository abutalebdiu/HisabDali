<?php

namespace App\Modules\Locations\Tests;

use App\Models\Union;
use App\Models\Upazila;
use App\Modules\Locations\Database\Seeders\LocationSeeder;
use App\Modules\Settings\ShopRules;
use App\Support\Site\Locations;
use App\Support\Site\Unions;
use App\Support\Site\Upazilas;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Tests\TestCase;

/**
 * The drop-downs of the whole site read the place tables (batch 50): new
 * upazilas at sign-up, no retired one and no metropolitan thana, former names
 * understood, no query once the names are kept, the first list as fall-back.
 */
class PlaceNamesTest extends TestCase
{
    use LocationTree;
    use RefreshDatabase;

    public function test_without_rows_the_first_list_answers(): void
    {
        $this->assertSame(['ঢাকা উত্তর সিটি কর্পোরেশন', 'Dhaka North City Corporation'], Upazilas::of('dhaka')[0]);
        $this->assertCount(64, Upazilas::all());
        $this->assertTrue(Upazilas::valid('dhaka', 'সাভার'));
        $this->assertSame([], Upazilas::of('nowhere'));
        $this->assertSame([], Upazilas::of(null));
        $this->assertSame([], Unions::of('dhaka', 'সাভার'));
        $this->assertFalse(Unions::valid('dhaka', 'সাভার', 'আশুলিয়া'));
    }

    public function test_sign_up_offers_the_places_of_the_tables_and_no_thana(): void
    {
        $this->withoutVite();
        $this->seed(LocationSeeder::class);

        // City corporations first, then by English name; new since 2026; a thana of the police is no step.
        $this->assertSame(['Bogura City Corporation', 'Adamdighi'], array_column(array_slice(Upazilas::of('bogura'), 0, 2), 1));
        $this->assertContains('মোকামতলা', Upazilas::names('bogura'));
        $this->assertNotContains('ধানমন্ডি', Upazilas::names('dhaka'));
        $this->assertTrue(Upazila::where('name_bn', 'ধানমন্ডি')->where('type', 'thana')->exists());

        $this->get(route('register'))->assertOk()->assertSee('value="ফটিকছড়ি উত্তর"', false)->assertSee('value="দোহার"', false)->assertDontSee('value="ধানমন্ডি"', false);
        $rule = fn (string $name) => Validator::make(['u' => $name], ['u' => [Upazilas::rule('dhaka')]])->passes();
        $this->assertTrue($rule('দোহার'));

        Upazila::findByDistrictKey('dhaka', 'দোহার')->forceFill(['status' => 'retired'])->save();
        $this->get(route('register'))->assertOk()->assertDontSee('value="দোহার"', false);
        $this->assertFalse($rule('দোহার'));
        // An old record still says its name, in both languages.
        app()->setLocale('en');
        $this->assertSame('Dohar', Upazilas::label('dhaka', 'দোহার'));
    }

    public function test_unions_of_an_upazila(): void
    {
        $this->seed(LocationSeeder::class);

        $this->assertCount(13, Unions::of('dhaka', 'সাভার'));
        $this->assertSame(['সাভার পৌরসভা', 'Savar Pourashava'], Unions::of('dhaka', 'সাভার')[12]);
        $this->assertTrue(Unions::valid('dhaka', 'সাভার', 'আশুলিয়া'));
        $this->assertFalse(Unions::valid('gazipur', 'সাভার', 'আশুলিয়া'));
        $this->assertTrue(Validator::make(['x' => 'আশুলিয়া'], ['x' => [Unions::rule('dhaka', 'সাভার')]])->passes());
        $this->assertTrue(Validator::make(['x' => 'কোথাও না'], ['x' => [Unions::rule('dhaka', ['সাভার'])]])->fails());
        $this->assertSame([], Unions::of('dhaka', 'ঢাকা উত্তর সিটি কর্পোরেশন'));

        Union::query()->where('name_bn', 'আশুলিয়া')->sole()->update(['name_bn' => 'নতুন আশুলিয়া']);
        $this->assertTrue(Unions::valid('dhaka', 'সাভার', 'আশুলিয়া'));
        $this->assertSame('নতুন আশুলিয়া', Unions::label('dhaka', 'সাভার', 'আশুলিয়া'));
        $this->assertSame('নতুন আশুলিয়া', Unions::current('dhaka', 'সাভার', 'আশুলিয়া'));
    }

    public function test_a_former_name_is_the_place_of_today(): void
    {
        $this->withoutVite();
        $tree = $this->locationTree();
        ['business' => $business] = $this->signInOwner();
        $tree['savar']->update(['name_bn' => 'সাভার নতুন']);
        $tree['savar']->update(['name_bn' => 'সাভার মহানগর']);

        $this->assertSame(['সাভার', 'সাভার নতুন'], $tree['savar']->refresh()->former_names);
        $this->assertTrue(Upazilas::valid('dhaka', 'সাভার'));
        $this->assertSame('সাভার মহানগর', Upazilas::label('dhaka', 'সাভার'));
        $this->assertSame(['সাভার মহানগর', 'ধামরাই'], [Upazilas::current('dhaka', 'সাভার নতুন'), Upazilas::current('dhaka', 'ধামরাই')]);
        $this->assertEqualsCanonicalizing(['সাভার মহানগর', 'সাভার', 'সাভার নতুন'], Upazilas::spellings('dhaka', 'সাভার'));
        $this->assertTrue($tree['savar']->is(Upazila::findByDistrictKey('dhaka', 'সাভার')));
        $this->assertTrue($tree['savar']->is(Upazila::findByDistrictKey('dhaka', 'সাভার উপজেলা')));
        // The delivery charge "same upazila" with one old and one new record.
        ShopRules::fake(['upazila_enabled' => true]);
        $this->assertSame('upazila', Locations::tier('dhaka', 'dhaka', ['সাভার', 'Savar'], 'সাভার মহানগর'));
        ShopRules::fake(null);

        // The business still stores the old name; its form shows the present one, and saving works.
        $this->assertSame('সাভার', $business->fresh()->upazila);
        $this->get(route('panel.business.edit'))->assertOk()->assertSee('<option value="সাভার মহানগর" selected>', false);

        // A new place with the old name has it from then on.
        Upazila::create(['district_id' => $tree['district']->id, 'type' => 'upazila', 'name_bn' => 'সাভার', 'name_en' => 'Savar B']);
        $this->assertSame('সাভার', Upazilas::label('dhaka', 'সাভার'));
    }

    public function test_the_names_cost_no_query_once_kept(): void
    {
        $this->seed(LocationSeeder::class);
        Upazilas::all();
        Unions::of('dhaka', 'সাভার');
        DB::enableQueryLog();
        Upazilas::label('dhaka', 'সাভার');
        Upazilas::names('khulna');
        Unions::label('dhaka', 'সাভার', 'আশুলিয়া');
        $this->assertSame([], DB::getQueryLog());

        // With the app's cache in the database the names are kept in a file.
        config(['cache.default' => 'database']);
        Cache::store('file')->flush();
        Upazilas::names('khulna');
        $this->app->forgetScopedInstances();
        DB::flushQueryLog();
        $this->assertNotEmpty(Upazilas::names('khulna'));
        $this->assertSame([], DB::getQueryLog());
        Cache::store('file')->flush();
    }
}
