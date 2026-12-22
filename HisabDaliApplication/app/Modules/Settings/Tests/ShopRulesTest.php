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

    public function test_a_wider_area_cannot_cost_less(): void
    {
        $this->put(route('admin.settings.shop.update'), $this->form(['charge_division' => '40']))
            ->assertSessionHasErrors('charge_division');

        $this->put(route('admin.settings.shop.update'), $this->form(['upazila_enabled' => '1', 'charge_upazila' => '60']))
            ->assertSessionHasErrors('charge_district');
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
}
