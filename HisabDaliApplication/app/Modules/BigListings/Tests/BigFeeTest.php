<?php

namespace App\Modules\BigListings\Tests;

use App\Modules\BigListings\Models\BigListingFee;
use App\Modules\BigListings\Support\BigListings;
use App\Modules\BigListings\Support\BigSettings;
use App\Modules\BigListings\Support\BigTerms;
use App\Modules\Listings\Models\OnlineListing;
use App\Modules\Listings\Support\ListingRefresh;
use App\Modules\Settings\ShopRules;
use App\Modules\SmsPurchases\Support\SmsOrders;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** M15.14 The listing fee and the days in the shop. Added by hand (batch 17). */
class BigFeeTest extends TestCase
{
    use BigTestSetup;
    use RefreshDatabase;

    private const PAID = ['method' => 'bkash', 'sender_account' => '০১৮১১২২৩৩৪৪', 'txn_id' => 'bk7a2c9x1q', 'paid_on' => '2026-12-22'];

    public function test_without_a_fee_it_stays_without_end_or_for_the_free_days(): void
    {
        $listing = $this->inShop();
        $this->assertNull($this->big($listing)->shown_until);
        $this->travelDays(400);
        $this->assertTrue($listing->refresh()->isOnSale());

        BigSettings::fake(['free_days' => 60]);
        $short = $this->inShop(['name' => 'ট্রাক্টর']);
        $this->assertSame(60, (int) round(now()->diffInDays($this->big($short)->shown_until)));
        // Told three days before, and once after.
        $this->travelDays(58);
        $this->assertSame(1, BigTerms::run());
        $this->assertSame(0, BigTerms::run());
        $this->travelDays(3);
        $this->assertSame(1, BigTerms::run());
        $this->assertSame(0, BigTerms::run());
        $this->assertSame('ended', $short->refresh()->hold_reason);
        $this->assertSame(2, $this->heard((string) $this->owner['user']->id, 'big_listing.days'));
        $this->visitor();
        $this->get(route('shop.show', $short->slug))->assertNotFound();

        $this->backAs($this->owner);
        $this->reads(route('panel.big_listings.show', $short))->assertSee(__('big_listings.actions.renew'));
        $this->post(route('panel.big_listings.mark', $short), ['what' => 'renew'])->assertSessionHas('success');
        $this->assertTrue($short->refresh()->isOnSale());
        $this->post(route('panel.big_listings.mark', $short), ['what' => 'renew'])->assertSessionHas('error');
        $this->assertNull($listing->refresh()->hold_reason);
    }

    public function test_with_a_fee_it_goes_up_only_when_the_money_was_checked(): void
    {
        ShopRules::fake(['review_first' => 0, 'vehicle_fee_enabled' => true, 'vehicle_fee' => 500, 'vehicle_days' => 30]);
        $listing = $this->draft();
        $this->post(route('panel.big_listings.state', $listing), ['action' => 'submit'])->assertSessionHas('success', __('big_listings.msg.pay_first'));
        $this->assertSame(['live', 'fee'], [$listing->refresh()->status, $listing->hold_reason]);
        $this->visitor();
        $this->get(route('shop.show', $listing->slug))->assertNotFound();

        $this->backAs($this->owner);
        $this->reads(route('panel.big_listings.show', $listing))->assertSee('৳৫০০.০০');
        $pay = route('panel.big_listings.pay', $listing);
        $this->post($pay, ['sender_account' => '123', 'txn_id' => 'x', 'paid_on' => '2027-01-01'] + self::PAID)->assertSessionHasErrors(['sender_account', 'txn_id', 'paid_on']);
        $this->post($pay, self::PAID)->assertSessionHasNoErrors()->assertSessionHas('success');
        $fee = BigListingFee::query()->sole();
        $this->assertSame(['pending', 'BK7A2C9X1Q', 50000, 30, '3344'], [$fee->state, $fee->txn_id, $fee->fee_paisa, $fee->days, $fee->sender_last4]);
        $this->assertStringNotContainsString('1811223344', (string) DB::table('big_listing_fees')->value('sender_account'));
        // One waits at a time, and the ID counts once everywhere.
        $this->post($pay, ['txn_id' => 'BK7A2C9X2Q'] + self::PAID)->assertSessionHasErrors('txn_id');
        $this->assertTrue(SmsOrders::txnUsed('bkash', 'BK7A2C9X1Q'));
        $this->assertSame('fee', $listing->refresh()->hold_reason);
        // It cannot be deleted any more.
        $this->delete(route('panel.big_listings.destroy', $listing))->assertSessionHas('error');

        $this->asAdmin();
        $this->reads(route('admin.big_listing_fees.index'))->assertSee('BK7A2C9X1Q');
        $this->reads(route('admin.big_listing_fees.show', $fee));
        $this->assertGreaterThan(0, $this->heard((string) $this->admin->id, 'payment.for_finance'));
        $approve = route('admin.big_listing_fees.approve', $fee);
        $this->patch($approve, ['amount_received' => '৪৯০'])->assertSessionHasErrors('note');
        $this->patch($approve, ['amount_received' => '৪৯০', 'note' => 'চার্জ কেটেছে'])->assertSessionHasNoErrors();
        $this->assertSame(['approved', 49000], [$fee->refresh()->state, $fee->received_paisa]);
        $this->patch($approve, ['amount_received' => '500'])->assertSessionHasErrors('state');
        $big = $this->big($listing->refresh());
        $this->assertTrue($listing->isOnSale());
        $this->assertSame([0, '2027-01-21'], [$big->paid_days, $big->shown_until->toDateString()]);
        $this->assertSame(1, $this->heard((string) $this->owner['user']->id, 'big_listing.days'));

        // Not twice for the same days; near the end for the next ones, which come on top.
        $this->backAs($this->owner);
        $this->post($pay, ['txn_id' => 'BK7A2C9X3Q'] + self::PAID)->assertSessionHasErrors('txn_id');
        $this->travelDays(25);
        $this->backAs($this->owner);
        $this->post($pay, ['txn_id' => 'BK7A2C9X3Q'] + self::PAID)->assertSessionHasNoErrors();
        $this->asAdmin();
        $this->patch(route('admin.big_listing_fees.approve', BigListingFee::query()->where('state', 'pending')->sole()), ['amount_received' => '500'])->assertSessionHasNoErrors();
        $this->assertSame('2027-02-20', $big->refresh()->shown_until->toDateString());
        $this->travelDays(36);
        BigTerms::run();
        $this->assertSame('ended', $listing->refresh()->hold_reason);
        $this->backAs($this->owner);
        $this->post(route('panel.big_listings.mark', $listing), ['what' => 'renew'])->assertSessionHas('error');
    }

    public function test_a_refused_payment_and_one_paid_before_the_admins_look(): void
    {
        ShopRules::fake(['review_first' => 5, 'vehicle_fee_enabled' => true]);
        $listing = $this->draft();
        $this->post(route('panel.big_listings.pay', $listing), self::PAID)->assertSessionHasNoErrors();
        $fee = BigListingFee::query()->sole();
        $this->asAdmin();
        $this->patch(route('admin.big_listing_fees.reject', $fee), [])->assertSessionHasErrors('reject_reason');
        $this->patch(route('admin.big_listing_fees.reject', $fee), ['reject_reason' => 'এই টাকা আসেনি'])->assertSessionHasNoErrors();
        $this->backAs($this->owner);
        $this->get(route('panel.big_listings.show', $listing))->assertSee('এই টাকা আসেনি');
        // The refused ID is used up.
        $this->post(route('panel.big_listings.pay', $listing), self::PAID)->assertSessionHasErrors('txn_id');
        $this->post(route('panel.big_listings.pay', $listing), ['txn_id' => 'BK7A2C9X2Q'] + self::PAID)->assertSessionHasNoErrors();
        $this->asAdmin();
        $this->patch(route('admin.big_listing_fees.approve', BigListingFee::query()->where('state', 'pending')->sole()), ['amount_received' => '500'])->assertSessionHasNoErrors();
        // The days wait until it is in the shop.
        $this->assertSame([30, null], [$this->big($listing)->paid_days, $this->big($listing)->on_since]);
        $this->backAs($this->owner);
        $this->post(route('panel.big_listings.state', $listing), ['action' => 'submit']);
        $this->assertSame('in_review', $listing->refresh()->status);
        $this->travelDays(10);
        $this->asAdmin();
        $this->patch(route('admin.listing_review.decide', $listing->id), ['decision' => 'approve', 'reason' => 'ঠিক আছে'])->assertSessionHasNoErrors();
        $this->assertSame([0, '2027-01-31', true], [$this->big($listing)->paid_days, $this->big($listing)->shown_until->toDateString(), $listing->refresh()->isOnSale()]);
    }

    public function test_what_was_in_the_shop_before_the_fee_stays_and_nobody_checks_their_own(): void
    {
        $listing = $this->inShop();
        ShopRules::fake(['review_first' => 0, 'vehicle_fee_enabled' => true]);
        ListingRefresh::run();
        $this->assertTrue($listing->refresh()->isOnSale());
        $this->assertFalse(BigTerms::mayPay($this->big($listing)));

        $new = $this->draft(['name' => 'নতুন ট্রাক']);
        $this->post(route('panel.big_listings.pay', $new), self::PAID)->assertSessionHasNoErrors();
        $fee = BigListingFee::query()->sole();
        // The seller is an admin too.
        $this->business->forceFill(['owner_id' => $this->asAdmin()->id])->save();
        $this->patch(route('admin.big_listing_fees.approve', $fee), ['amount_received' => '500'])->assertSessionHasErrors('state');
        $this->assertSame('pending', $fee->refresh()->state);

        // Admins who only look, and sellers of another business.
        $this->asAdmin(['content']);
        $this->get(route('admin.big_listing_fees.show', $fee))->assertOk()->assertDontSee(__('sms_payments.approve_button'));
        $this->patch(route('admin.big_listing_fees.approve', $fee), ['amount_received' => '500'])->assertForbidden();
        $other = $this->newSeller('bogura', 'যমুনা মোটরস', 'jamuna');
        $this->backAs($other);
        $this->post(route('panel.big_listings.pay', $new), ['txn_id' => 'BK7A2C9X9Q'] + self::PAID)->assertNotFound();
        $this->assertSame(1, OnlineListing::query()->withoutGlobalScope('business')->where('hold_reason', null)->where('status', 'live')->count());
        $this->assertNotNull(BigListings::of($new));
    }

    private function travelDays(int $days): void
    {
        Carbon::setTestNow(now()->addDays($days));
        ListingRefresh::run();
    }
}
