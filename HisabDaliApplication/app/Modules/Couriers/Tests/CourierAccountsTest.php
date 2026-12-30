<?php

namespace App\Modules\Couriers\Tests;

use App\Modules\Couriers\Models\CourierArea;
use App\Modules\Couriers\Models\Parcel;
use App\Modules\Couriers\Models\SellerCourier;
use App\Modules\Couriers\Support\Couriers;
use App\Modules\Couriers\Support\Parcels;
use App\Modules\Locations\Tests\LocationTree;
use App\Support\Site\Upazilas;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** M19.04 A seller's keys, Pathao, and where a courier goes. Added by hand (batch 17). */
class CourierAccountsTest extends TestCase
{
    use LocationTree;
    use CourierTestSetup;
    use RefreshDatabase;

    public function test_keys_are_hidden_kept_when_left_empty_and_all_needed_to_switch_on(): void
    {
        $courier = $this->courier('steadfast');
        $url = route('panel.seller_couriers.save', $courier);
        $this->put($url, ['enabled' => '1', 'keys' => ['api_key' => 'ak-111']])->assertSessionHasErrors('steadfast.enabled');
        $this->assertSame(0, SellerCourier::query()->count());

        $this->put($url, ['enabled' => '1', 'keys' => ['api_key' => 'ak-111', 'secret_key' => 'sk-222', 'other' => 'x']])->assertSessionHasNoErrors();
        $this->put($url, ['enabled' => '1', 'auto_finish' => '1', 'keys' => ['api_key' => '', 'secret_key' => '']])->assertSessionHasNoErrors();
        $row = SellerCourier::query()->sole();
        $this->assertSame([['api_key' => 'ak-111', 'secret_key' => 'sk-222'], true], [$row->credentials, $row->auto_finish]);

        // In the table, the page, the history and the data copy there is no key.
        $this->assertStringNotContainsString('sk-222', json_encode(DB::table('seller_couriers')->get()));
        $page = $this->get(route('panel.seller_couriers.index'))->assertOk()->assertSee(route('courier.notice', $row->notice_key));
        $this->assertStringNotContainsString('sk-222', $page->getContent().json_encode(DB::table('audit_logs')->get()));
        $this->assertStringNotContainsString('ak-111', $page->getContent().json_encode(DB::table('audit_logs')->get()));
    }

    public function test_the_keys_are_tried_and_deleted(): void
    {
        $this->account();
        $courier = $this->courier('steadfast');
        Http::fake([self::STEADFAST.'/get_balance' => Http::sequence()->push(['status' => 200, 'current_balance' => 0])->push(['message' => 'Unauthorized'], 401)]);
        $this->post(route('panel.seller_couriers.check', $courier))->assertSessionHas('success');
        $this->post(route('panel.seller_couriers.check', $courier))->assertSessionHas('error', __('parcel.errors.keys'));
        $this->assertFalse(SellerCourier::query()->sole()->check_ok);
        $this->delete(route('panel.seller_couriers.forget', $courier))->assertSessionHas('success');
        $this->assertSame(0, SellerCourier::query()->count());
        // One without a server has no account.
        $this->put(route('panel.seller_couriers.save', $this->courier('sundarban')), ['enabled' => '1'])->assertNotFound();
    }

    public function test_pathao_gets_a_pass_once_the_places_numbers_and_whole_taka(): void
    {
        $this->account('pathao');
        $courier = $this->courier('pathao');
        Couriers::saveAreas($courier, 'dhaka', ['' => ['served' => null, 'their_city' => '1', 'their_zone' => null, 'their_area' => null], 'ধামরাই' => ['served' => null, 'their_city' => null, 'their_zone' => '298', 'their_area' => null]]);
        Http::fake([
            self::PATHAO.'/issue-token' => Http::response(['token_type' => 'Bearer', 'expires_in' => 7776000, 'access_token' => 'tok-1', 'refresh_token' => 'r']),
            self::PATHAO.'/orders' => Http::response(['message' => 'Order Created Successfully', 'type' => 'success', 'code' => 200, 'data' => ['consignment_id' => 'DT2212AB', 'merchant_order_id' => 'x', 'order_status' => 'Pending', 'delivery_fee' => 80]]),
            self::PATHAO.'/orders/DT2212AB/info' => Http::sequence()->push(['data' => ['order_status_slug' => 'In_Transit']])->push(['data' => ['order_status_slug' => 'Something_New']])->push(['data' => ['order_status_slug' => 'Return']]),
        ]);
        $parcel = Parcels::book($this->business, $this->packed(), $courier, ['grams' => 5200, 'note' => 'সাবধানে'], $this->ownerId);
        $this->assertSame(['DT2212AB', 8000, Parcel::BOOKED], [$parcel->consignment_no, $parcel->charge_paisa, $parcel->state]);
        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/orders') && $r->hasHeader('Authorization', 'Bearer tok-1') && $r['store_id'] === 77 && $r['recipient_city'] === 1 && $r['recipient_zone'] === 298
            && ! isset($r['recipient_area']) && $r['amount_to_collect'] === 600 && $r['item_weight'] === '5.2');

        $this->given($parcel);
        $this->assertSame(Parcel::MOVING, Parcels::look($parcel->refresh())->state);
        // A word we do not know is written down and moves nothing.
        $this->assertSame([Parcel::MOVING, 'Something_New'], [Parcels::look($parcel)->state, $parcel->refresh()->their_state]);
        $this->assertSame(Parcel::RETURNING, Parcels::look($parcel)->state);
        $this->assertCount(1, Http::recorded(fn (Request $r) => str_ends_with($r->url(), '/issue-token')));

        // With paisa it is never sent as another sum.
        $odd = $this->packed();
        DB::table('seller_orders')->where('id', $odd->id)->update(['items_paisa' => $odd->items_paisa + 50, 'total_paisa' => $odd->total_paisa + 50]);
        $this->assertSame('whole_taka', $this->why(fn () => Parcels::book($this->business, $odd->refresh(), $courier, [], $this->ownerId)));
        $this->assertNull(Parcels::of($odd));
    }

    public function test_keys_that_stopped_working_are_told_once_and_do_not_hold_up_the_round(): void
    {
        $this->given($this->booked());
        $this->given($this->booked($this->packed(), '1424200'));
        Http::fake([self::STEADFAST.'/status_by_cid/*' => Http::response(['message' => 'Unauthorized'], 401)]);
        $this->travel(61)->minutes();
        Parcels::run();
        Http::assertSentCount(1);
        $this->travel(61)->minutes();
        Parcels::run();
        $this->assertSame(1, $this->heard($this->ownerId, 'parcel.for_seller'));
        $this->assertFalse(SellerCourier::query()->sole()->check_ok);
    }

    public function test_the_admin_sets_areas_by_page_and_by_list(): void
    {
        $courier = $this->courier('redx');
        $this->signInFor('admin');
        $this->get(route('admin.couriers.show', $courier))->assertOk()->assertSee(__('couriers.areas.title'));
        $this->get(route('admin.couriers.areas.edit', [$courier, 'dhaka']))->assertOk()->assertSee('ধামরাই');
        $this->get(route('admin.couriers.areas.edit', [$courier, 'atlantis']))->assertNotFound();
        $this->put(route('admin.couriers.areas.save', [$courier, 'dhaka']), ['areas' => ['_' => ['served' => 'no'], '0' => ['served' => '', 'their_city' => '']]])->assertSessionHasNoErrors();
        $this->assertFalse(Couriers::serves($courier, 'dhaka', 'সাভার'));
        $this->assertSame(1, CourierArea::query()->count());
        $this->put(route('admin.couriers.areas.save', [$courier, 'dhaka']), ['areas' => ['_' => ['served' => 'maybe']]])->assertSessionHasErrors('areas._.served');
        // Back to "as usual": the row goes.
        $this->put(route('admin.couriers.areas.save', [$courier, 'dhaka']), ['areas' => ['_' => ['served' => '']]])->assertSessionHasNoErrors();
        $this->assertSame(0, CourierArea::query()->count());

        $send = fn (string $csv) => $this->post(route('admin.couriers.areas.import', $courier), ['file' => UploadedFile::fake()->createWithContent('areas.csv', "\xEF\xBB\xBF".$csv)]);
        $send("District,Upazila,Served,City,Zone\nDhaka,,yes,1,\nঢাকা,সাভার,না,,298\nTangail,Madhupur,হ্যাঁ,,\n")->assertSessionHasNoErrors();
        $this->assertSame(3, CourierArea::query()->count());
        $this->assertSame([true, false, true], [Couriers::serves($courier, 'dhaka', 'ধামরাই'), Couriers::serves($courier, 'dhaka', 'সাভার'), Couriers::serves($courier, 'tangail', 'মধুপুর')]);
        $this->assertSame(['city' => '1', 'zone' => '298', 'area' => null], Couriers::theirArea($courier, 'dhaka', 'সাভার'));

        // One wrong row: nothing of the file.
        $send("District,Served\nSylhet,yes\nNowhere,yes\n")->assertSessionHasErrors('file');
        $send("Name,Served\nSylhet,yes\n")->assertSessionHasErrors('file');
        $this->assertSame(3, CourierArea::query()->count());
    }

    public function test_a_company_with_parcels_stays_and_an_unsafe_address_is_refused(): void
    {
        $this->byHand();
        $courier = $this->courier('sundarban');
        $this->signInFor('admin');
        $this->delete(route('admin.couriers.destroy', $courier))->assertSessionHas('error', __('couriers.in_use'));
        $form = ['name_bn' => 'সুন্দরবন কুরিয়ার', 'name_en' => 'Sundarban', 'driver' => 'none', 'covers' => 'all', 'late_days' => '৩', 'sort' => '40', 'active' => '1'];

        foreach (['http://x.example.com/{no}', 'https://x.example.com/track', 'javascript:alert({no})', 'https://x.example.com/"onclick={no}'] as $bad) {
            $this->put(route('admin.couriers.update', $courier), $form + ['track_url' => $bad])->assertSessionHasErrors('track_url');
        }

        foreach (['https://x.example.com/t/{no}', 'https://x.example.com/?id={no}&lang=bn'] as $good) {
            $this->put(route('admin.couriers.update', $courier), $form + ['track_url' => $good])->assertSessionHasNoErrors();
        }
    }

    /** Batch 50: what was written under a former name shows on the page, and saving leaves one row. */
    public function test_an_area_of_a_renamed_upazila(): void
    {
        $courier = $this->courier('redx');
        $this->signInFor('admin');
        $tree = $this->locationTree();
        Couriers::saveAreas($courier, 'dhaka', ['সাভার' => ['served' => false, 'their_city' => '77', 'their_zone' => null, 'their_area' => null]]);
        $tree['savar']->update(['name_bn' => 'সাভার মহানগর']);
        $this->assertFalse(Couriers::serves($courier, 'dhaka', 'সাভার মহানগর'));
        $this->assertSame(['সাভার মহানগর'], Couriers::areasOf($courier, 'dhaka')->keys()->all());
        $this->get(route('admin.couriers.areas.edit', [$courier, 'dhaka']))->assertOk()->assertSee('value="77"', false);

        $at = array_search('সাভার মহানগর', Upazilas::names('dhaka'), true);
        $this->put(route('admin.couriers.areas.save', [$courier, 'dhaka']), ['areas' => [$at => ['served' => 'yes', 'their_city' => '78']]])->assertSessionHasNoErrors();
        $this->assertSame(['সাভার মহানগর', true, '78'], [CourierArea::query()->sole()->upazila, Couriers::serves($courier, 'dhaka', 'সাভার'), Couriers::theirArea($courier, 'dhaka', 'সাভার')['city']]);
    }
}
