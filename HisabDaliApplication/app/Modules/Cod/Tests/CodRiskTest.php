<?php

namespace App\Modules\Cod\Tests;

use App\Models\User;
use App\Modules\Cod\Models\CodBlock;
use App\Modules\Cod\Support\CodRisk;
use App\Modules\SellerOrders\Models\SellerOrder;
use App\Modules\Settings\ShopRules;
use App\Modules\ShopOrders\Models\ShopOrder;
use App\Modules\ShopOrders\Tests\ShopOrderTestSetup;
use App\Support\Business\BusinessSetup;
use App\Support\Site\ShopCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M18.10 Limits for goods paid at the door and numbers that do not take their parcels. Added by hand (batch 14). */
class CodRiskTest extends TestCase
{
    use RefreshDatabase;
    use ShopOrderTestSetup;

    private const MOBILE = '+8801712345678';

    /** Copies of one finished order with another end, spread over sellers and days. */
    private function past(string $state, ?string $kind, int $times, ?string $businessId = null, int $daysAgo = 5): void
    {
        $row = (array) DB::table('seller_orders')->orderBy('created_at')->first();

        for ($i = 0; $i < $times; $i++) {
            DB::table('seller_orders')->insert(array_replace($row, [
                'id' => (string) Str::uuid(), 'number' => 'T-'.Str::random(12), 'hold_key' => (string) Str::uuid(), 'client_key' => (string) Str::uuid(), 'state' => $state,
                'came_back_kind' => $kind, 'closed_at' => now()->subDays($daysAgo), 'business_id' => $businessId ?? $row['business_id'], 'shop_order_id' => null,
            ]));
        }
    }

    private function first(): void
    {
        $this->visitor();
        $this->add('5');
        $this->place(600);
        DB::table('seller_orders')->update(['state' => 'cancelled', 'closed_at' => now()->subDays(300)]);
    }

    private function refused(int $totalTaka, string $field, array $over = []): void
    {
        $n = ShopOrder::query()->count();
        $this->post(route('shop.checkout.store'), $this->form($totalTaka, $over))->assertSessionHasErrors();
        $this->assertSame($n, ShopOrder::query()->count(), $field);
    }

    public function test_the_two_limits_for_one_order(): void
    {
        ShopRules::fake(['door_code' => false, 'cod_max' => 1000, 'cod_guest_max' => 500]);
        $this->visitor();
        $this->add('5');
        $this->refused(600, 'guest');
        $this->get(route('shop.checkout'))->assertOk();

        // Fetched at the shop there is no such limit.
        $this->place(550, ['method' => [(string) ShopCatalog::product($this->listing)['seller_key'] => 'pickup']]);

        $this->asBuyer();
        $this->add('5');
        $this->place(600);
        $this->add('10');
        $this->refused(1150, 'max');
        ShopRules::fake(['door_code' => false, 'cod_max' => 0, 'cod_guest_max' => 0]);
        $this->place(1150);
    }

    public function test_parcels_not_taken_at_two_sellers_stop_a_number_until_it_takes_more(): void
    {
        $this->first();
        $other = (string) $this->otherBusiness();
        $this->past('came_back', 'buyer', 2);
        $this->past('came_back', 'seller', 5, $other);
        $this->past('came_back', 'away', 3, daysAgo: 200);
        $this->assertFalse(CodRisk::isStopped(self::MOBILE));

        // A third time, but still only one seller says so.
        $this->past('came_back', 'away', 1);
        $this->assertFalse(CodRisk::isStopped(self::MOBILE));
        $this->past('came_back', 'buyer', 1, $other);
        $this->assertTrue(CodRisk::isStopped(self::MOBILE));
        $this->assertSame(['taken' => 0, 'refused' => 3, 'away' => 1, 'stopped' => true, 'days' => 180], CodRisk::history(self::MOBILE));
        $this->assertSame([self::MOBILE], CodRisk::stopped()->pluck('buyer_mobile')->all());

        $this->add('5');
        $this->refused(600, 'stopped');
        $this->place(550, ['method' => [(string) ShopCatalog::product($this->listing)['seller_key'] => 'pickup']]);
        $this->assertFalse(CodRisk::isStopped('+8801999999999'));
        $this->assertNull(CodRisk::history('+8801999999999'));

        // Signing in with the stopped number and typing another one does not help.
        $this->asBuyer(User::factory()->create(['mobile' => self::MOBILE]));
        $this->add('5');
        $this->refused(600, 'account', ['mobile' => '01999999999']);

        $this->past('delivered', null, 5);
        $this->assertFalse(CodRisk::isStopped(self::MOBILE));
        ShopRules::fake(['door_code' => false, 'cod_refused' => 0]);
        $this->past('came_back', 'buyer', 9, $other);
        $this->assertFalse(CodRisk::isStopped(self::MOBILE));
    }

    public function test_the_admins_word_wins_while_it_runs(): void
    {
        $this->first();
        CodBlock::create(['mobile' => self::MOBILE, 'kind' => 'block', 'reason' => 'ভুয়া অর্ডার', 'until' => now()->addDays(3)->toDateString()]);
        $this->add('5');
        $this->refused(600, 'blocked');
        $this->travel(5)->days();
        $this->place(600);

        $other = (string) $this->otherBusiness();
        $this->past('came_back', 'buyer', 2);
        $this->past('came_back', 'buyer', 2, $other);
        $this->assertTrue(CodRisk::isStopped(self::MOBILE));
        $this->signInFor('admin');
        $this->get(route('admin.cod_blocks.index'))->assertOk()->assertSee('০১৭১২৩৪৫৬৭৮')->assertSee(__('cod_blocks.counted.title'));
        $block = CodBlock::query()->sole();
        $this->put(route('admin.cod_blocks.update', $block), ['kind' => 'allow', 'reason' => 'কুরিয়ারের ভুল ছিল', 'until' => ''])->assertSessionHasNoErrors();
        $this->assertFalse(CodRisk::isStopped(self::MOBILE));
        $this->assertDatabaseHas('audit_logs', ['event' => 'platform.cod_block.saved']);
        $this->get(route('admin.cod_blocks.show', $block))->assertOk();
    }

    public function test_the_seller_sees_what_the_number_did_but_not_where(): void
    {
        $this->visitor();
        $this->add('5');
        $part = $this->place(600)->parts()->sole();
        $this->past('came_back', 'away', 1, (string) $this->otherBusiness());
        $this->asSeller();
        $this->get(route('panel.seller_orders.show', $part))->assertOk()->assertSee(__('cod.history.mixed', ['days' => '১৮০', 'taken' => '০', 'refused' => '০', 'away' => '১']));
    }

    private function otherBusiness(): string
    {
        return (string) BusinessSetup::create(User::factory()->create(), ['name' => 'আরেক দোকান', 'type' => 'retail', 'district' => 'dhaka', 'upazila' => 'সাভার'])->getKey();
    }
}
