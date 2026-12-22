<?php

namespace App\Modules\Commission\Tests;

use App\Modules\Commission\Support\CommissionSettings;
use App\Modules\Commission\Support\SellerLedger;
use App\Modules\Commission\Support\SellerStanding;
use App\Modules\Listings\Support\PublicListings;
use App\Modules\SellerOrders\Support\SellerOrders;
use App\Modules\Sellers\Support\Sellers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/** M18.09 Near and over the limit: warned, out of the shop, and back again. Added by hand (batch 14). */
class SellerStandingTest extends TestCase
{
    use CommissionTestSetup;
    use RefreshDatabase;

    private function inShop(): bool
    {
        PublicListings::forget();

        return PublicListings::find($this->listing->slug) !== null;
    }

    public function test_warned_then_out_of_the_shop_after_the_days_and_back_after_paying(): void
    {
        $this->owe(1599);
        $this->assertNull($this->account()->warned_at);
        $this->owe(1);
        $this->assertNotNull($this->account()->warned_at);
        $this->get(route('panel.seller_dues.index'))->assertOk()->assertSee(__('seller_dues.panel.near'));

        $this->owe(401);
        $this->assertSame([true, false, null], [$this->account()->over_since !== null, $this->account()->isStopped(), Sellers::whyNotPublish($this->business)]);
        SellerStanding::run();
        $this->assertTrue($this->inShop());

        // An order placed before goes on, whatever happens to the shop.
        $this->visitor();
        $order = $this->sent();
        Carbon::setTestNow(now()->addDays(4));
        SellerStanding::run();
        $this->assertSame(['limit', 'dues', false], [$this->account()->stop_reason, Sellers::whyNotPublish($this->business->fresh()), $this->inShop()]);
        SellerOrders::delivered($this->business, $order, $this->cash, $this->ownerId);
        $this->asSeller();
        $this->get(route('panel.seller_dues.index'))->assertOk()->assertSee(__('seller_dues.panel.stopped_title'));
        $this->get(route('panel.online_listings.index'))->assertOk()->assertSee(__('sellers.not_publish.dues'));

        SellerLedger::adjust($this->business, -20000, 'টাকা পেয়েছি', null);
        $this->assertSame([null, null, true], [$this->account()->stop_reason, Sellers::whyNotPublish($this->business->fresh()), $this->inShop()]);
    }

    public function test_the_admin_gives_one_seller_more_time_or_another_limit(): void
    {
        CommissionSettings::fake(['enabled' => true, 'limit_days' => 0]);
        $this->owe(2500);
        Carbon::setTestNow(now()->addMinute());
        SellerStanding::run();
        $this->assertTrue($this->account()->isStopped());

        $this->asAdmin();
        $to = route('admin.seller_dues.limit', $this->business);
        $day = fn (int $n) => now('Asia/Dhaka')->addDays($n)->toDateString();
        $this->get(route('admin.seller_dues.index', ['show' => 'stopped']))->assertOk()->assertSee($this->number());
        $this->put($to, ['due_limit' => '৩০০০'])->assertSessionHasErrors('limit_note');
        $this->put($to, ['extra_until' => $day(91), 'limit_note' => 'সময় চেয়েছে'])->assertSessionHasErrors('extra_until');
        $this->put($to, ['extra_until' => $day(5), 'limit_note' => 'সময় চেয়েছে'])->assertSessionHasNoErrors();
        $this->assertFalse($this->account()->isStopped());
        $this->get(route('admin.seller_dues.show', $this->business))->assertOk()->assertSee('সময় চেয়েছে');

        // The time is over.
        Carbon::setTestNow(now()->addDays(6));
        SellerStanding::run();
        $this->assertTrue($this->account()->isStopped());
        $this->asAdmin();
        $this->put($to, ['due_limit' => '৩০০০', 'limit_note' => 'ভালো বিক্রেতা'])->assertSessionHasNoErrors();
        $this->assertSame([false, 300000], [$this->account()->isStopped(), $this->account()->limit()]);
        // 0 = no limit at all; empty = everybody's again.
        $this->put($to, ['due_limit' => '০', 'limit_note' => 'ভালো বিক্রেতা'])->assertSessionHasNoErrors();
        $this->owe(90000);
        $this->assertSame([false, null], [$this->account()->isStopped(), $this->account()->warned_at]);
        $this->put($to, ['due_limit' => '', 'limit_note' => 'আগের মতো'])->assertSessionHasNoErrors();
        $this->assertSame([null, 200000], [$this->account()->due_limit_paisa, $this->account()->limit()]);
        $this->assertNotNull($this->account()->over_since);
    }

    public function test_another_general_limit_counts_at_once(): void
    {
        CommissionSettings::fake(['enabled' => true, 'limit_days' => 0]);
        $this->owe(2500);
        Carbon::setTestNow(now()->addMinute());
        CommissionSettings::save(['warn_percent' => 90], 'পরীক্ষা');
        $this->assertTrue($this->account()->isStopped());
        CommissionSettings::save(['due_limit' => 5000], 'পরীক্ষা');
        $this->assertFalse($this->account()->isStopped());
    }
}
