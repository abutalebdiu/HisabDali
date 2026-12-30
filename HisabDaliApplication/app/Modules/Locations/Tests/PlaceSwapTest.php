<?php

namespace App\Modules\Locations\Tests;

use App\Models\Union;
use App\Models\Upazila;
use App\Modules\Locations\Database\Seeders\LocationSeeder;
use App\Modules\Locations\Models\LocationImport;
use App\Modules\Locations\Support\PlaceTwins;
use App\Modules\Locations\Support\PlaceUse;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** M03.02, M03.05, M03.09 A name that goes to a neighbour takes records along, and two upazilas that may be one. Added by hand (batch 51). */
class PlaceSwapTest extends TestCase
{
    use LocationTree;
    use RefreshDatabase;

    private const HEAD = 'type,geo_code,parent_geo_code,parent_name_bn,name_bn,name_en,lat,lng,valid_from,district_geo_code,police';

    private array $tree;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Storage::fake('local');
        $this->tree = $this->locationTree();
        // The owner, the business and one more person live in Savar.
        ['user' => $user, 'business' => $business] = $this->signInOwner();
        DB::table('users')->where('id', $user->id)->update(['district' => 'dhaka', 'upazila' => 'সাভার']);
        DB::table('businesses')->where('id', $business->id)->update(['district' => 'dhaka', 'upazila' => 'সাভার']);
        $this->signInAdmin(['operations']);
    }

    private function bring(string $rows): LocationImport
    {
        $this->post(route('admin.location_imports.store'), ['level_type' => 'upazila', 'scope' => '', 'source' => 'bbs', 'source_note' => 'পরীক্ষা', 'file' => UploadedFile::fake()->createWithContent('list.csv', self::HEAD."\n".$rows)])
            ->assertSessionHasNoErrors()->assertRedirect();

        return LocationImport::query()->latest('id')->firstOrFail();
    }

    public function test_names_that_change_places_are_marked_and_wait_for_their_own_tick(): void
    {
        $import = $this->bring("upazila,302672,3026,,ধামরাই,Dhamrai,,,,,\nupazila,302614,3026,,সাভার,Savar,,,,,\n");
        $this->assertSame(['ready', 2, 2, 2], [$import->status, $import->counted('renamed'), $import->counted('swapped'), $import->counted('swap_records')], (string) $import->reason);
        $page = route('admin.location_imports.show', $import->id);
        $this->get($page)->assertOk()->assertSee('২টা নাম এক এলাকা থেকে পাশের এলাকায় যাচ্ছে')->assertSee('"সাভার" নামে এখন "সাভার" বোঝায়। ২টা তথ্যে')->assertSee('name="swaps"', false);
        $this->withSession(['locale' => 'en'])->get($page)->assertOk()->assertSee('2 names go from one place to the place beside it. 2 records')->assertDontSee('location_imports.');
        $this->withSession(['locale' => 'bn']);

        $this->post(route('admin.location_imports.apply', $import->id))->assertRedirect()->assertSessionHas('error', __('location_imports.errors.swaps', [], 'bn'));
        $this->assertSame(['ready', 'সাভার'], [$import->refresh()->status, $this->tree['savar']->refresh()->name_bn]);

        $this->post(route('admin.location_imports.apply', $import->id), ['swaps' => '1'])->assertSessionMissing('error');
        $this->assertSame(['applied', 'ধামরাই', 'সাভার'], [$import->refresh()->status, $this->tree['savar']->refresh()->name_bn, $this->tree['dhamrai']->refresh()->name_bn], (string) $import->reason);
    }

    public function test_a_plain_new_name_asks_for_nothing_more(): void
    {
        $import = $this->bring("upazila,302672,3026,,সাভার মহানগর,Savar,,,,,\n");
        $this->assertSame([1, 0], [$import->counted('renamed'), $import->counted('swapped')]);
        $this->get(route('admin.location_imports.show', $import->id))->assertOk()->assertDontSee('name="swaps"', false);
        $this->post(route('admin.location_imports.apply', $import->id));
        $this->assertSame('applied', $import->refresh()->status);
    }

    public function test_an_admin_who_gives_the_name_of_a_neighbour_is_told_how_many_records_go(): void
    {
        $form = fn (array $change) => $change + ['parent_id' => $this->tree['district']->id, 'type' => 'upazila', 'name_bn' => 'ধামরাই', 'name_en' => 'Dhamrai', 'geo_code' => '302614', 'lat' => '', 'lng' => '', 'valid_from' => ''];
        $dhamrai = route('admin.locations.update', ['upazila', $this->tree['dhamrai']->id]);

        // The name a neighbour has today is refused, tick or no tick.
        $this->put($dhamrai, $form(['name_bn' => 'সাভার', 'take_name' => '1']))->assertSessionHasErrors('name_bn');

        // Savar gets a new name; the two records still say "Savar" and mean it.
        $this->put(route('admin.locations.update', ['upazila', $this->tree['savar']->id]), $form(['name_bn' => 'সাভার মহানগর', 'name_en' => 'Savar', 'geo_code' => '302672']))->assertSessionHasNoErrors();
        $this->from(route('admin.locations.edit', ['upazila', $this->tree['dhamrai']->id]))->put($dhamrai, $form(['name_bn' => 'সাভার']))->assertSessionHasErrors('take_name');
        $this->assertSame('ধামরাই', $this->tree['dhamrai']->refresh()->name_bn);
        $this->followingRedirects()->from(route('admin.locations.edit', ['upazila', $this->tree['dhamrai']->id]))->put($dhamrai, $form(['name_bn' => 'সাভার']))->assertOk()->assertSee('"সাভার" নামে এখন "সাভার মহানগর" বোঝায়, আর ২টা তথ্যে')->assertSee('name="take_name"', false);
        $this->followRedirects = false;
        // The same for a new place.
        $this->post(route('admin.locations.store', 'upazila'), $form(['name_bn' => 'সাভার', 'geo_code' => '302699']))->assertSessionHasErrors('take_name');

        $this->put($dhamrai, $form(['name_bn' => 'সাভার', 'take_name' => '1']))->assertSessionHasNoErrors();
        $this->assertSame('সাভার', $this->tree['dhamrai']->refresh()->name_bn);
        // A name nobody's records have needs no tick.
        $this->put($dhamrai, $form(['name_bn' => 'নতুন ধামরাই']))->assertSessionHasNoErrors();
    }

    public function test_upazilas_that_may_be_one_are_shown_with_the_way_to_put_them_together(): void
    {
        $this->get(route('admin.locations.index'))->assertOk()->assertDontSee('id="twins"', false);
        $import = $this->bring("upazila,,3026,,সাভর,Shabhar,,,,,\nupazila,,3026,,কেরানীগঞ্জ,Keraniganj,,,,,\n");
        $this->assertSame([2, 1], [$import->counted('new'), $import->counted('twin')]);
        $this->get(route('admin.location_imports.show', $import->id))->assertOk()->assertSee('তালিকায় কাছাকাছি আছে: সাভার (Savar)');
        $this->post(route('admin.location_imports.apply', $import->id));
        $new = Upazila::query()->where('name_bn', 'সাভর')->sole();

        $merge = route('admin.locations.change', ['upazila', $new->id, 'target' => $this->tree['savar']->id]);
        $this->get(route('admin.locations.index'))->assertOk()->assertSee('id="twins"', false)->assertSee(e($merge), false);
        $this->get(route('admin.location_imports.show', $import->id))->assertOk()->assertSee(e($merge), false);
        $this->get($merge)->assertOk()->assertSee('value="'.$this->tree['savar']->id.'" selected', false);
        $this->withSession(['locale' => 'en'])->get(route('admin.locations.index'))->assertOk()->assertDontSee('locations.twins');
        $this->withSession(['locale' => 'bn']);
        // Only told: both stay until an admin puts them together.
        $this->assertSame(['active', 'active'], [$new->refresh()->status, $this->tree['savar']->refresh()->status]);

        $this->patch(route('admin.locations.merge', ['upazila', $new->id]), ['target_id' => $this->tree['savar']->id, 'move_children' => '1', 'effective_date' => now('Asia/Dhaka')->toDateString(), 'reason' => 'একই জায়গা'])->assertSessionHasNoErrors();
        $this->get(route('admin.locations.index'))->assertOk()->assertDontSee('id="twins"', false);
    }

    public function test_which_names_are_alike(): void
    {
        $this->assertSame(['english', 'letters'], PlaceTwins::alike(['টাঙ্গাইল সদর', 'Tangail Sadar', null, null], ['টাঙ্গাইল', 'Tangail', null, null]));
        $this->assertSame(['centre'], PlaceTwins::alike(['সাভার', 'Savar', '23.850000', '90.260000'], ['নতুন শহর', 'Notun', '23.851000', '90.262000']));
        $this->assertSame([], PlaceTwins::alike(['সাভার', 'Savar', '23.85', '90.26'], ['ধামরাই', 'Dhamrai', '23.91', '90.21']));
    }

    /** The upazilas the app ships are all different places. */
    public function test_no_pair_of_the_shipped_list_is_alike(): void
    {
        $this->seed(LocationSeeder::class);
        $this->assertSame([], PlaceTwins::pairs()->map(fn (array $p) => $p['from']->name_bn.' = '.$p['to']->name_bn.' ('.implode(', ', $p['why']).')')->all());
    }

    /** A table that keeps the name of an upazila or a union must be counted too. */
    public function test_every_table_with_the_name_of_a_place_is_counted(): void
    {
        $columns = DB::select("select table_name t, column_name c from information_schema.columns where data_type not in ('integer', 'bigint') and table_schema = current_schema() and (column_name like '%upazila%' or column_name like '%union%') and column_name not like '%\\_id' and column_name not like '%\\_ids' and table_name not in ('upazilas', 'unions')");
        $known = [];
        foreach (PlaceUse::UPAZILAS as $table => $c) {
            foreach (array_slice($c, 1) as $one) {
                $known[] = $table.'.'.$one;
            }
        }
        foreach (PlaceUse::UNIONS as $table => $c) {
            $known[] = $table.'.'.$c[2];
        }
        $this->assertSame([], array_values(array_diff(array_map(fn ($r) => $r->t.'.'.$r->c, $columns), $known)), 'add the table to PlaceUse');
        $this->assertSame([], array_values(array_diff($known, array_map(fn ($r) => $r->t.'.'.$r->c, $columns))), 'no such column');
        // Every one can be asked.
        $this->assertSame(2, PlaceUse::ofUpazila('dhaka', 'সাভার'));
        $this->assertSame(0, PlaceUse::ofUnion('dhaka', 'সাভার', 'আশুলিয়া'));
    }
}
