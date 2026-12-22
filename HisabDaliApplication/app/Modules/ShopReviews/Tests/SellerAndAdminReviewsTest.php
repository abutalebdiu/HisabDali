<?php

namespace App\Modules\ShopReviews\Tests;

use App\Models\AuditLog;
use App\Models\Membership;
use App\Models\Role;
use App\Models\User;
use App\Modules\AccountSecurity\Support\AccountDeletion;
use App\Modules\DataExports\Support\ExportSets;
use App\Modules\ShopReviews\Models\ShopReview;
use App\Modules\ShopReviews\Models\ShopReviewPhoto;
use App\Modules\ShopReviews\Support\RatingSums;
use App\Modules\ShopReviews\Support\Reviews;
use App\Modules\ShopReviews\Support\ReviewSettings;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** M20.03 The seller answers once and asks HisabDali to look; an admin keeps, hides with a reason and shows again; who may what; the data of a person who leaves. Added by hand (batch 17). */
class SellerAndAdminReviewsTest extends TestCase
{
    use RefreshDatabase, ReviewTestSetup;

    public function test_the_seller_answers_once_and_sees_the_stars_on_the_dashboard(): void
    {
        $review = $this->reviewed();
        $this->asSeller();
        $this->get(route('panel.reviews.index'))->assertOk()->assertSee('ডালটা পরিষ্কার')->assertSee('মসুর ডাল')->assertDontSee('কলেজ রোড')->assertDontSee('01712345678');
        $this->get(route('panel.reviews.index', ['q' => 'নেই এমন']))->assertOk()->assertSee('খোঁজার সাথে কিছু মেলেনি।');
        $this->get(route('panel.seller_dashboard.index'))->assertOk()->assertSee('১ টি রিভিউয়ের উত্তর দেননি');

        $this->post(route('panel.reviews.answer', $review->id), ['answer' => ''])->assertSessionHasErrors('answer');
        $this->post(route('panel.reviews.answer', $review->id), ['answer' => 'ধন্যবাদ, আবার আসবেন'])->assertSessionHasNoErrors()->assertSessionHas('success');
        $this->post(route('panel.reviews.answer', $review->id), ['answer' => 'আরেকটা উত্তর'])->assertSessionHas('error', 'এই রিভিউয়ের উত্তর আগেই দেওয়া হয়েছে।');
        $this->assertSame('ধন্যবাদ, আবার আসবেন', $review->refresh()->answer);
        $this->assertSame(1, $this->heard((string) $this->buyer->id, 'review.for_buyer'));
        $this->visitor();
        $this->get(route('shop.show', $this->listing->slug))->assertOk()->assertSee('ধন্যবাদ, আবার আসবেন')->assertSee('বিক্রেতার উত্তর');
    }

    public function test_the_seller_asks_once_for_one_of_three_reasons_and_few_stars_is_none(): void
    {
        $review = $this->reviewed(['stars' => 1]);
        $admin = $this->signInAdmin(['support']);
        $this->asSeller();
        $this->post(route('panel.reviews.report', $review->id), ['reason' => 'low_stars', 'note' => 'এক তারা দিয়েছে'])->assertSessionHasErrors('reason');
        $this->post(route('panel.reviews.report', $review->id), ['reason' => 'abuse'])->assertSessionHasErrors('note');
        $this->post(route('panel.reviews.report', $review->id), ['reason' => 'abuse', 'note' => 'আমাকে অপমান করেছে'])->assertSessionHasNoErrors()->assertSessionHas('success');
        $this->post(route('panel.reviews.report', $review->id), ['reason' => 'private', 'note' => 'আবার বলছি'])->assertSessionHas('error');
        $this->assertSame([ShopReview::ASKED, 'abuse', false], [$review->refresh()->report_state, $review->report_reason, $review->isHidden()]);
        $this->assertSame(1, $this->heard((string) $admin->id, 'review.for_support'));

        // It stays: the admin says why.
        $this->signInAdmin(['support']);
        $this->get(route('admin.reviews.index'))->assertOk()->assertSee('মসুর ডাল')->assertSee('গালি বা অপমান');
        $this->get(route('admin.reviews.show', $review->id))->assertOk()->assertSee('আমাকে অপমান করেছে')->assertSee('রিভিউ থাকবে');
        $this->post(route('admin.reviews.keep', $review->id), ['note' => 'এতে গালি নেই, শুধু মত'])->assertSessionHas('success');
        $this->post(route('admin.reviews.keep', $review->id), ['note' => 'আবার রাখছি'])->assertSessionHas('error');
        $this->assertSame([ShopReview::KEPT, false], [$review->refresh()->report_state, $review->isHidden()]);
        $this->asSeller();
        $this->get(route('panel.reviews.index', ['status' => 'reported']))->assertOk()->assertSee('এতে গালি নেই, শুধু মত');
    }

    public function test_a_hidden_review_says_why_in_its_place_is_counted_and_can_come_back(): void
    {
        $review = $this->reviewed(['stars' => 1, 'body' => 'বিক্রেতার বাসা ১২ নম্বর রোডে', 'photos' => [$this->picture()]]);
        $this->another(5);
        $this->another(5);
        $photo = (string) ShopReviewPhoto::query()->value('id');
        $this->assertSame([3, 11, 0], array_values(RatingSums::ofListing($this->listing)->only(['reviews', 'stars', 'hidden'])));

        $this->signInAdmin(['operations']);
        $this->post(route('admin.reviews.hide', $review->id), ['reason' => 'private'])->assertSessionHasErrors('note');
        $this->post(route('admin.reviews.hide', $review->id), ['reason' => 'few_stars', 'note' => 'এক তারা'])->assertSessionHasErrors('reason');
        $this->post(route('admin.reviews.hide', $review->id), ['reason' => 'private', 'note' => 'কারো ঠিকানা লেখা ছিল'])->assertSessionHas('success');
        // The stars stay in the average: hiding is no way to a better one.
        $this->assertSame([3, 11, 1], array_values(RatingSums::ofListing($this->listing)->only(['reviews', 'stars', 'hidden'])));
        $this->get(route('admin.reviews.show', $review->id))->assertOk()->assertSee('বিক্রেতার বাসা ১২ নম্বর রোডে');
        $this->get(route('admin.reviews.photo', [$review->id, $photo, 'large']))->assertOk();
        $this->assertSame(1, AuditLog::query()->withoutGlobalScopes()->where('event', 'commerce.shop_review.hidden')->count());

        $this->visitor();
        auth('admin')->logout();
        $page = $this->get(route('shop.show', $this->listing->slug))->assertOk()->assertDontSee('বিক্রেতার বাসা')->assertDontSee($photo);
        $page->assertSee('HisabDali এই রিভিউ লুকিয়েছে। কারণ: কারো ব্যক্তিগত তথ্য')->assertSee('কারো ঠিকানা লেখা ছিল')->assertSee('HisabDali লুকিয়েছে ১ টি');
        $this->get(route('shop.reviews.photo', [$review->id, $photo, 'large']))->assertNotFound();
        $this->get(route('shop.reviews.rules'))->assertOk()->assertSee('লুকানো, কারণ: কারো ব্যক্তিগত তথ্য');
        $this->get(route('shop.product_reviews', [$this->listing->slug, 'stars' => 1]))->assertOk()->assertDontSee('বিক্রেতার বাসা')->assertDontSee('কারো ঠিকানা লেখা ছিল');

        // Its buyer hears it and cannot change it any more; the seller cannot answer it.
        $this->assertSame(1, $this->heard((string) $this->buyer->id, 'review.for_buyer'));
        $this->asBuyer($this->buyer);
        $this->review($review->order, ['stars' => 5])->assertSessionHasErrors('review');
        $this->asSeller();
        $this->post(route('panel.reviews.answer', $review->id), ['answer' => 'উত্তর দিলাম'])->assertSessionHas('error');
        $this->get(route('panel.reviews.index', ['status' => 'hidden']))->assertOk()->assertDontSee('বিক্রেতার বাসা')->assertSee('কারো ঠিকানা লেখা ছিল');

        $this->signInAdmin();
        $this->post(route('admin.reviews.show_again', $review->id), ['note' => 'ভুল করে লুকানো হয়েছিল'])->assertSessionHas('success');
        $this->assertSame([3, 11, 0], array_values(RatingSums::ofListing($this->listing)->only(['reviews', 'stars', 'hidden'])));

        // About another product: then the stars do not count.
        $this->post(route('admin.reviews.hide', $review->id), ['reason' => 'wrong_product', 'note' => 'এটা চালের কথা'])->assertSessionHas('success');
        $this->assertSame([2, 10, 1], array_values(RatingSums::ofListing($this->listing)->only(['reviews', 'stars', 'hidden'])));
        $this->assertSame([2, 10, 1], array_values(RatingSums::ofShop($this->business)->only(['reviews', 'stars', 'hidden'])));
    }

    public function test_the_database_too_refuses_to_hide_without_a_reason(): void
    {
        $review = $this->reviewed();
        $this->expectException(QueryException::class);
        DB::table('shop_reviews')->where('id', $review->id)->update(['hidden_at' => now()]);
    }

    public function test_who_may_do_what(): void
    {
        $review = $this->reviewed(['photos' => [$this->picture()]]);
        $photo = (string) ShopReviewPhoto::query()->value('id');
        $this->signInAdmin(['content']);
        $this->get(route('admin.reviews.index'))->assertForbidden();
        $this->post(route('admin.reviews.hide', $review->id), ['reason' => 'abuse', 'note' => 'লুকাচ্ছি'])->assertForbidden();
        $this->signInAdmin(['support']);
        $this->get(route('admin.reviews.settings'))->assertOk();
        $this->put(route('admin.reviews.settings.save'), [])->assertForbidden();

        // An admin who works in the shop leaves it to another one.
        $admin = $this->signInAdmin(['support']);
        $member = new Membership;
        $member->forceFill(['business_id' => $this->business->id, 'user_id' => $admin->id, 'name' => $admin->name, 'mobile' => $admin->mobile, 'status' => Membership::ACTIVE, 'role_id' => Role::query()->withoutGlobalScope('business')->value('id')])->save();
        $this->post(route('admin.reviews.hide', $review->id), ['reason' => 'abuse', 'note' => 'নিজের দোকানের'])->assertSessionHas('error');
        $this->assertFalse($review->refresh()->isHidden());

        auth('admin')->logout();
        $this->seller();
        $this->get(route('panel.reviews.index', ['status' => 'all']))->assertOk()->assertDontSee('ডালটা পরিষ্কার');
        $this->post(route('panel.reviews.answer', $review->id), ['answer' => 'অন্য দোকান'])->assertNotFound();
        $this->post(route('panel.reviews.report', $review->id), ['reason' => 'abuse', 'note' => 'অন্য দোকান'])->assertNotFound();
        $this->visitor();
        $this->signInStaff($this->business, 'viewer');
        $this->get(route('panel.reviews.index', ['status' => 'all']))->assertOk()->assertSee('ডালটা পরিষ্কার')->assertDontSee('HisabDali-কে দেখতে বলুন');
        $this->post(route('panel.reviews.answer', $review->id), ['answer' => 'শুধু দেখি'])->assertForbidden();
        $this->visitor();
        $this->get(route('admin.reviews.photo', [$review->id, $photo, 'large']))->assertRedirect();
        $this->get(route('panel.reviews.index'))->assertRedirect();
        $this->get(route('account.reviews'))->assertRedirect(route('login'));
    }

    public function test_the_limits_take_bangla_digits(): void
    {
        $this->signInAdmin();
        $this->put(route('admin.reviews.settings.save'), ['write_days' => '০', 'edit_days' => '৫', 'shown_from' => '২', 'remind_days' => '৪'])->assertSessionHasErrors('write_days');
        $this->put(route('admin.reviews.settings.save'), ['write_days' => '৩০', 'edit_days' => '৫', 'shown_from' => '২', 'remind_days' => '০'])->assertSessionHasNoErrors();
        ReviewSettings::fake(null);
        $this->assertSame(['write_days' => 30, 'edit_days' => 5, 'shown_from' => 2, 'remind_days' => 0], array_map(intval(...), ReviewSettings::all()));
        $this->get(route('admin.reviews.settings'))->assertOk()->assertSee('৩০');
    }

    public function test_the_admin_and_seller_pages_in_english(): void
    {
        $part = $this->got($this->buyer);
        $review = $this->reviewed([], $part);
        $this->reviewed(['stars' => 2, 'body' => 'পাথর আছে'], $part);
        Reviews::report($review, 'abuse', 'Insults me', $this->ownerId);
        $this->withSession(['locale' => 'en']);
        app()->setLocale('en');

        $admin = $this->signInAdmin();
        $admin->forceFill(['locale' => 'en'])->save();
        foreach ([route('admin.reviews.index'), route('admin.reviews.show', $review->id), route('admin.reviews.settings')] as $url) {
            $html = $this->withSession(['locale' => 'en'])->get($url)->assertOk()->getContent();
            $this->assertDoesNotMatchRegularExpression('/(shop_review|admin\.menu)\.[a-z_]+/', strip_tags($html), $url);
        }
        $this->get(route('admin.reviews.show', $review->id))->assertSee('What it said before')->assertSee('ডালটা পরিষ্কার');

        $this->asSeller();
        $this->owner['user']->forceFill(['locale' => 'en'])->save();
        foreach (['all', 'reported'] as $tab) {
            $html = $this->withSession(['locale' => 'en'])->get(route('panel.reviews.index', ['status' => $tab]))->assertOk()->assertSee('HisabDali is looking at it')->getContent();
            $this->assertDoesNotMatchRegularExpression('/shop_review\.[a-z_]+/', strip_tags($html));
        }
    }

    public function test_a_person_who_leaves_takes_their_name_and_photos_and_the_exports_hold_the_right_things(): void
    {
        $review = $this->reviewed(['photos' => [$this->picture()]]);
        $sets = collect(ExportSets::personal($this->buyer))->keyBy('key');
        $this->assertSame('ডালটা পরিষ্কার, ওজনও ঠিক ছিল', $sets['shop_reviews']['query']->first()->body);
        $this->asSeller();
        $shop = collect(ExportSets::business($this->business)['sets'])->keyBy('key');
        $this->assertSame('ডালটা পরিষ্কার, ওজনও ঠিক ছিল', $shop['shop_reviews']['query']->first()->words);
        $this->assertNotContains('user_id', $shop['shop_reviews']['columns']);
        Reviews::hide($review, 'private', 'কারো ঠিকানা ছিল', (string) User::factory()->create()->id);
        $this->assertNull($shop['shop_reviews']['query']->first()->words);

        $request = AccountDeletion::request($this->buyer, 'web', null);
        $this->travel(60)->days();
        $this->assertTrue(AccountDeletion::complete((string) $request->id));
        $this->assertSame(['', null, 4, 0], [$review->refresh()->shown_name, $review->district, $review->stars, $review->photos()->count()]);
        $this->assertSame('একজন ক্রেতা', $review->personLabel());
        $this->assertSame(1, RatingSums::ofListing($this->listing)->reviews);
    }
}
