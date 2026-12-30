<?php

namespace App\Modules\Settings\Tests;

use App\Models\Setting;
use App\Modules\Settings\ShopRules;
use App\Support\Site\SampleCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** M19.09 Shop rules at /admin/settings/shop. */
class ShopRulesTest extends TestCase
{
    use RefreshDatabase;

    /** A full valid form, starting values with Bangla digits. */
    private function form(array $changes = []): array
    {
        $scope = [];
        foreach (SampleCatalog::categories() as $category) {
            if ($category['slug'] !== 'vehicles') {
                $scope[$category['slug']] = $category['scope'];
            }
        }

        return array_replace([
            'charge_upazila' => '৩০', 'charge_district' => '৫০', 'charge_division' => '১০০', 'charge_country' => '১৫০',
            'basis' => 'order', 'free_min' => '১০০০', 'scope' => $scope,
            'seller_may_narrow' => '1', 'vehicle_fee' => '৫০০', 'vehicle_days' => '৩০',
        ], $changes);
    }

    protected function setUp(): void
    {
        parent::setUp();
        ShopRules::fake(null);
        $this->signInAdmin();
    }

    protected function tearDown(): void
    {
        ShopRules::fake(null);
        parent::tearDown();
    }

    public function test_page_shows_the_starting_values(): void
    {
        $this->get(route('admin.settings.shop'))
            ->assertOk()
            ->assertSee(__('settings.shop.title'))
            ->assertSee('name="charge_district"', false);

        $this->assertSame(['district' => 50, 'division' => 100, 'country' => 150], ShopRules::charges());
        $this->assertNull(ShopRules::freeFrom());
        $this->assertNull(ShopRules::vehicleFee());
    }

    public function test_saved_rules_change_the_shop_at_once(): void
    {
        $this->put(route('admin.settings.shop.update'), $this->form([
            'upazila_enabled' => '1', 'free_enabled' => '1', 'free_min' => '৩০০',
            'vehicle_fee_enabled' => '1', 'basis' => 'item',
        ]))->assertRedirect(route('admin.settings.shop'))->assertSessionHasNoErrors();

        $this->assertEquals(['upazila' => 30, 'district' => 50, 'division' => 100, 'country' => 150], Setting::find(ShopRules::KEY)->value['charges']);

        ShopRules::fake(null);
        $this->assertSame(300, ShopRules::freeFrom());
        $this->assertSame(500, ShopRules::vehicleFee());

        // Rice (Naogaon, ৳136) pays the country rate per product; oil (Ma Store, Dhaka North) is over ৳300 and goes free.
        $cart = SampleCatalog::cart(['miniket-rice' => 2, 'mustard-oil' => 1], 'dhaka', 'ঢাকা উত্তর সিটি কর্পোরেশন');
        $this->assertSame(150, $cart['delivery']);
        $this->assertTrue($cart['groups']['ma-store']['free']);
        $this->assertSame('upazila', $cart['groups']['ma-store']['tier']);
    }

    /** M19.08, M18.03, M18.04 (batch 15). */
    public function test_heavy_goods_and_online_payment_rules(): void
    {
        $this->get(route('admin.settings.shop'))->assertOk()->assertSee('name="heavy_from_kg"', false)->assertSee('name="release_days"', false);
        $this->assertSame([false, 10, 30, 3, 72], array_map(ShopRules::get(...), ['heavy_enabled', 'heavy_from_kg', 'unpaid_minutes', 'release_days', 'refund_hours']));
        $heavy = ['heavy_enabled' => '1', 'heavy_when_free' => '1', 'heavy_from_kg' => '২০', 'heavy_district' => '৩', 'heavy_division' => '৬', 'heavy_country' => '৯'];
        $this->put(route('admin.settings.shop.update'), $this->form($heavy + ['unpaid_minutes' => '৪৫', 'release_days' => '৭', 'refund_hours' => '৪৮']))->assertSessionHasNoErrors();
        ShopRules::fake(null);
        $this->assertEquals([true, 20, 3, 6, 9, 45, 7, 48], array_map(ShopRules::get(...), ['heavy_enabled', 'heavy_from_kg', 'heavy_district', 'heavy_division', 'heavy_country', 'unpaid_minutes', 'release_days', 'refund_hours']));
        $this->put(route('admin.settings.shop.update'), $this->form(['heavy_division' => '১'] + $heavy))->assertSessionHasErrors('heavy_division');
        $this->put(route('admin.settings.shop.update'), $this->form(['unpaid_minutes' => '5', 'refund_hours' => '0']))->assertSessionHasErrors(['unpaid_minutes', 'refund_hours']);
    }

    public function test_a_wider_area_cannot_cost_less(): void
    {
        $this->put(route('admin.settings.shop.update'), $this->form(['charge_division' => '40']))
            ->assertSessionHasErrors('charge_division');

        $this->put(route('admin.settings.shop.update'), $this->form(['upazila_enabled' => '1', 'charge_upazila' => '60']))
            ->assertSessionHasErrors('charge_district');
    }

    public function test_the_old_three_days_for_wrong_goods_become_seven_and_another_number_stays(): void
    {
        $this->assertSame(7, ShopRules::get('wrong_days'));
        $move = require app_path('Modules/Settings/Database/Migrations/2027_01_25_100000_give_seven_days_to_send_wrong_goods_back.php');
        $move->up();
        $this->assertNull(Setting::query()->find(ShopRules::KEY));

        foreach ([3 => 7, 5 => 5, 0 => 0, 7 => 7] as $was => $is) {
            ShopRules::save(['wrong_days' => $was, 'release_days' => 4, 'charges' => ['district' => 65]]);
            $move->up();
            ShopRules::fake(null);
            $this->assertSame([$is, 4, 65], [ShopRules::get('wrong_days'), ShopRules::get('release_days'), ShopRules::charge('district')]);
        }
    }

    public function test_bad_values_are_refused(): void
    {
        $this->put(route('admin.settings.shop.update'), $this->form([
            'charge_country' => 'abc', 'basis' => 'weekly', 'vehicle_days' => '0',
            'vehicle_fee_enabled' => '1', 'vehicle_fee' => '0',
            'scope' => ['vegetables' => 'world'],
        ]))->assertSessionHasErrors(['charge_country', 'basis', 'vehicle_days', 'scope.vegetables']);
    }

    public function test_vehicles_stay_pickup_and_reset_gives_starting_values(): void
    {
        $this->put(route('admin.settings.shop.update'), $this->form(['scope' => ['vehicles' => 'country'] + $this->form()['scope']]));
        ShopRules::fake(null);
        $this->assertSame('pickup', ShopRules::categoryScope('vehicles'));

        $this->delete(route('admin.settings.shop.reset'))->assertRedirect(route('admin.settings.shop'));
        ShopRules::fake(null);
        $this->assertSame(ShopRules::defaults(), ShopRules::all());
    }

    /** M17.02, M17.04, M17.07 Added by hand (batch 13). */
    public function test_the_time_limits_of_orders_are_saved_and_must_make_sense(): void
    {
        $this->get(route('admin.settings.shop'))->assertOk()->assertSee('name="cancel_hours"', false)->assertSee('name="guest_orders"', false);
        $this->put(route('admin.settings.shop.update'), $this->form(['answer_hours' => '২৪', 'cancel_hours' => '১২']))->assertSessionHasErrors('cancel_hours');
        $this->put(route('admin.settings.shop.update'), $this->form(['near_days' => '৯', 'far_days' => '৩']))->assertSessionHasErrors('far_days');

        $this->put(route('admin.settings.shop.update'), $this->form(['answer_hours' => '১২', 'cancel_hours' => '০', 'near_days' => '৩', 'max_open_orders' => '২', 'guest_orders' => '1']))->assertSessionHasNoErrors();
        ShopRules::fake(null);
        $this->assertSame([12, 0, 3, 10, 2, true, false], array_map(ShopRules::get(...), ['answer_hours', 'cancel_hours', 'near_days', 'far_days', 'max_open_orders', 'guest_orders', 'cancel_unsent']));
    }
}
