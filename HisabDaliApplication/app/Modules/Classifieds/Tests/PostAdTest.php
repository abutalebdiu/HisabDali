<?php

namespace App\Modules\Classifieds\Tests;

use App\Models\User;
use App\Modules\AccountSecurity\Support\Otp;
use App\Modules\Addresses\Support\Addresses;
use App\Modules\Classifieds\Models\Ad;
use App\Modules\Classifieds\Models\AdCategory;
use App\Modules\Classifieds\Support\Ads;
use App\Modules\Classifieds\Support\AdSettings;
use App\Support\Business\BusinessSetup;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** M80.02 Posting an ad: the first words, the draft, what is refused, the contact number, the look, sending and the free places. Added by hand (batch 19). */
class PostAdTest extends TestCase
{
    use AdTestSetup;

    public function test_a_person_without_a_business_posts_an_ad_from_the_first_words_to_the_review(): void
    {
        $this->get(route('ads.create'))->assertOk()->assertSee(__('classifieds.post.begin'))->assertDontSee(__('market.sample_note.ads'));
        $ad = $this->begin();
        $this->assertNull($ad->number);
        $this->assertSame(['dhaka', 'সাভার', '+8801712345678'], [$ad->district, $ad->upazila, $ad->contact_mobile]);
        $this->get(route('ads.edit', $ad))->assertOk()->assertSee($this->kind('fridges')->name_bn)->assertSee(__('classifieds.post.suggested'));

        $this->write($ad, ['photos' => [$this->picture()], 'do' => 'look'])->assertSessionHasNoErrors()->assertRedirect(route('ads.look', $ad));
        $ad->refresh();
        $this->assertSame([1800000, 'total', 'good', true], [$ad->price_paisa, $ad->price_type, $ad->condition, $ad->negotiable]);
        $this->assertEquals(['litres' => '252', 'warranty' => 'none', 'used_for' => '২ বছর'], $ad->details);

        $this->get(route('ads.look', $ad))->assertOk()->assertSee('৳১৮,০০০')->assertSee('২৫২ লিটার')->assertSee(__('classifieds.look.review_time', ['hours' => '২']))->assertSee(__('classifieds.rules.start')[0]);
        $this->sendIt($ad)->assertSessionHasNoErrors()->assertRedirect(route('account.ads'));
        $ad->refresh();
        $this->assertSame([Ad::REVIEW, 'other', 1], [$ad->state, $ad->counted_group, $ad->rules_version]);
        $this->assertMatchesRegularExpression('/^AD-\d{2}-000001$/', $ad->number);
        $this->assertSame(1, DB::table('audit_logs')->where('event', 'market.ad.sent')->count());

        $this->get(route('account.ads'))->assertOk()->assertSee($ad->title)->assertSee(__('classifieds.mine.state_note.review'));
        $this->get(route('account.ads.show', $ad))->assertOk()->assertSee($ad->number);
        // Sent twice by a double press: still one, and no error.
        $this->sendIt($ad)->assertSessionHasNoErrors()->assertRedirect(route('account.ads'));
        // Nobody finds it on the public pages.
        $this->get(route('ads.index'))->assertOk()->assertDontSee($ad->title);
        $this->get(route('search', ['q' => 'Walton', 'tab' => 'ads']))->assertOk()->assertDontSee($ad->title);
    }

    public function test_a_visitor_logs_in_first_and_an_unproved_mobile_is_proved_first(): void
    {
        $this->signedOut();
        $this->get(route('ads.create', ['category' => 'vehicles']))->assertRedirect(route('login'))->assertSessionHas('url.intended', route('ads.create', ['category' => 'vehicles']));
        $this->post(route('ads.store'), ['title' => 'Honda Livo ২০২৩'])->assertRedirect(route('login'));

        $this->actingAs(User::factory()->unverified()->create(), 'web');
        $this->get(route('ads.create'))->assertRedirect(route('mobile.prove'));
        $this->post(route('ads.store'), ['title' => 'Honda Livo ২০২৩ মডেল'])->assertRedirect(route('mobile.prove'));
        $this->assertSame(0, Ad::query()->count());
    }

    public function test_somebody_under_18_cannot_post_and_the_admin_can_close_posting(): void
    {
        $this->person->forceFill(['is_minor' => true])->save();
        $this->get(route('ads.create'))->assertOk()->assertSee(__('classifieds.errors.minor'))->assertDontSee(__('classifieds.post.begin'));
        $this->post(route('ads.store'), ['title' => 'Honda Livo ২০২৩ মডেল'])->assertSessionHasErrors('title');

        $this->person->forceFill(['is_minor' => false])->save();
        $ad = $this->finished();
        AdSettings::fake(['open' => 0]);
        $this->get(route('ads.create'))->assertOk()->assertSee(__('classifieds.errors.closed'));
        $this->sendIt($ad)->assertSessionHasErrors('ad');
        $this->assertSame(Ad::DRAFT, $ad->refresh()->state);
    }

    public function test_nobody_opens_changes_sends_or_deletes_the_draft_of_another(): void
    {
        $ad = $this->finished();
        $photo = $ad->photos()->sole();
        $this->get(route('ads.photo', [$photo, 'big']))->assertOk()->assertHeader('Content-Type', 'image/jpeg');
        $this->actingAs($this->newPerson(), 'web');

        $this->get(route('ads.edit', $ad))->assertNotFound();
        $this->get(route('ads.look', $ad))->assertNotFound();
        $this->write($ad, ['title' => 'অন্যের লেখা শিরোনাম', 'photos' => [$this->picture(2)]])->assertNotFound();
        $this->write($ad, ['do' => 'photo_remove:'.$photo->getKey()])->assertNotFound();
        $this->sendIt($ad)->assertNotFound();
        $this->get(route('account.ads.show', $ad))->assertNotFound();
        $this->post(route('account.ads.close', $ad))->assertNotFound();
        $this->post(route('account.ads.change', $ad))->assertNotFound();
        $this->delete(route('account.ads.destroy', $ad))->assertNotFound();
        $this->get(route('ads.photo', [$photo, 'big']))->assertNotFound();
        $this->get(route('ads.photo', [$photo, 'small']))->assertNotFound();
        $this->get(route('account.ads'))->assertOk()->assertDontSee($ad->title);

        $this->signedOut();
        $this->get(route('ads.photo', [$photo, 'big']))->assertNotFound();
        $this->get(route('ads.edit', $ad))->assertRedirect(route('login'));
        $this->assertSame([1, Ad::DRAFT, 2], [$ad->photos()->count(), $ad->refresh()->state, $this->files()]);
    }

    public function test_the_title_and_the_words_take_no_number_and_no_link(): void
    {
        foreach (['ফ্রিজ বিক্রি ০১৭১২৩৪৫৬৭৮', 'ফ্রিজ বিক্রি 01712-345678', 'ফ্রিজ বিক্রি কোড 123456', 'ফ্রিজ দেখুন www.amar-dokan.com', 'ফ্রিজ দেখুন amardokan.xyz এ'] as $title) {
            $this->post(route('ads.store'), ['title' => $title])->assertSessionHasErrors('title');
        }
        $this->post(route('ads.store'), ['title' => 'Samsung A54 128GB ২০২৩'])->assertSessionHasNoErrors();

        $ad = $this->finished();
        foreach (['ফোন করুন ০১৭১২ ৩৪৫ ৬৭৮ নম্বরে, দাম কম হবে', 'মেইল করুন rahim@example.com ঠিকানায়, দাম কম', 'আরও ছবি https://t.co/abc এখানে আছে দেখুন'] as $words) {
            $this->write($ad, ['description' => $words, 'do' => 'look'])->assertRedirect();
            $this->get(route('ads.look', $ad))->assertRedirect(route('ads.edit', $ad))->assertSessionHasErrors(['description' => __('classifieds.need.description_contact')]);
            $this->sendIt($ad)->assertSessionHasErrors('ad');
        }
        // A price in the words is no phone number.
        $this->write($ad, ['description' => 'কিনেছিলাম ৪৫০০০০০ টাকায় ২০২১ সালে, এখন কমে দিচ্ছি', 'do' => 'look']);
        $this->get(route('ads.look', $ad))->assertOk();
        // Nor in the small fields.
        $this->write($ad, ['area' => 'কল 01812345678']);
        $this->get(route('ads.look', $ad))->assertSessionHasErrors('area');
        $this->write($ad, ['details' => ['litres' => '252', 'used_for' => 'কল 01812345678']]);
        $this->get(route('ads.look', $ad))->assertSessionHasErrors('details.used_for');
    }

    public function test_banned_words_stop_it_and_words_to_check_are_kept_for_the_admin(): void
    {
        $this->seed(\App\Modules\Sellers\Database\Seeders\ModerationRuleSeeder::class);
        $ad = $this->finished();
        $this->write($ad, ['description' => 'ঘরে রাখা পুরনো তলোয়ার, দাদার আমলের জিনিস']);
        $this->get(route('ads.look', $ad))->assertSessionHasErrors('description');
        $this->write($ad, ['description' => 'ফ্রিজের সাথে একটা পিস্তলও দেব, দাম আলাদা']);
        $this->get(route('ads.look', $ad))->assertSessionHasErrors('description');
        $this->assertSame(Ad::DRAFT, $ad->refresh()->state);

        $this->write($ad, ['description' => 'এটা master copy, তবে ভালো চলে। দেখে নেবেন।']);
        $this->sendIt($ad)->assertSessionHasNoErrors();
        $this->assertSame('master copy', $ad->refresh()->check_word);
    }

    public function test_a_half_done_draft_is_kept_and_the_look_says_what_is_missing(): void
    {
        $ad = $this->begin();
        $this->write($ad, ['category' => '', 'price' => '', 'condition' => '', 'description' => '', 'area' => '', 'brand' => '', 'details' => []])->assertSessionHasNoErrors();
        $this->get(route('ads.look', $ad))->assertRedirect(route('ads.edit', $ad))->assertSessionHasErrors(['category', 'description', 'area']);
        $this->write($ad, ['price' => '', 'condition' => '', 'brand' => '', 'details' => []]);
        $this->get(route('ads.look', $ad))->assertSessionHasErrors(['price', 'condition', 'brand', 'photos']);
        $this->followingRedirects()->get(route('ads.look', $ad))->assertOk()->assertSee(__('classifieds.post.fix_errors'))->assertSee('ব্র্যান্ড বাছুন, তালিকায় না থাকলে লিখুন।');
        $this->followRedirects = false;

        // Later, from the first page.
        $this->get(route('ads.create'))->assertOk()->assertSee(route('ads.edit', $ad))->assertSee($ad->title);
    }

    public function test_prices_are_whole_taka_in_bangla_or_english_digits_and_fit_the_category(): void
    {
        $ad = $this->finished();
        foreach (['২৫০০০', '25000', '২৫,০০০', '25,000'] as $price) {
            $this->write($ad, ['price' => $price])->assertSessionHasNoErrors();
            $this->assertSame(2500000, $ad->refresh()->price_paisa);
        }
        foreach (['0', '-500', '২৫০০০.৫০', 'বিশ হাজার', '1000000000'] as $price) {
            $this->write($ad, ['price' => $price])->assertSessionHasErrors('price');
        }
        $this->assertSame(2500000, $ad->refresh()->price_paisa);

        $this->write($ad, ['price_type' => 'per_month'])->assertSessionHasErrors('price_type');
        $home = $this->kind('rent_homes');
        // A category with one kind of price takes that one by itself.
        $this->write($ad, ['category' => $home->getKey(), 'do' => 'category'])->assertSessionHasNoErrors();
        $this->assertSame(['per_month', null, null, []], [$ad->refresh()->price_type, $ad->condition, $ad->ad_brand_id, $ad->details]);
        $this->assertStringContainsString('/মাস', $ad->priceLabel());
        $this->get(route('ads.edit', $ad))->assertOk()->assertSee('শোবার ঘর')->assertSee('কার জন্য');
    }

    public function test_the_fields_of_the_category_are_asked_and_checked(): void
    {
        $ad = $this->begin('Honda Livo ২০২৩, এক হাতে চালানো', 'motorcycles');
        $bike = ['category' => $this->kind('motorcycles')->getKey(), 'condition' => 'used_here', 'brand' => $this->brandOf('motorcycles', 'Honda')->getKey(), 'photos' => [$this->picture(1), $this->picture(2)]];
        $this->write($ad, $bike + ['details' => ['made_year' => '১৮২০', 'km' => 'অনেক']])->assertSessionHasErrors(['details.made_year', 'details.km']);
        // The pictures were kept all the same.
        $this->assertSame(2, $ad->photos()->count());

        unset($bike['photos']);
        $this->write($ad, $bike + ['details' => ['km' => '১২,৪০০']])->assertSessionHasNoErrors();
        $this->get(route('ads.look', $ad))->assertSessionHasErrors(['details.made_year', 'details.registration', 'photos']);
        $this->write($ad, $bike + ['details' => ['made_year' => '২০২৩', 'km' => '১২,৪০০', 'registration' => 'yes', 'not_a_field' => 'x'], 'photos' => [$this->picture(3)], 'do' => 'look']);
        $this->assertEquals(['made_year' => '2023', 'km' => '12400', 'registration' => 'yes'], $ad->refresh()->details);
        $this->get(route('ads.look', $ad))->assertOk()->assertSee('১২,৪০০ কিমি')->assertSee('২০২৩');
    }

    public function test_picking_a_model_fills_in_what_is_known_and_keeps_what_was_typed(): void
    {
        $ad = $this->begin('Yamaha R15, নতুনের মতো আছে', 'motorcycles');
        $bike = fn (string $brand, string $model, array $details) => $this->write($ad, ['category' => $this->kind('motorcycles')->getKey(), 'condition' => 'used_here', 'brand' => '', 'model' => $this->modelOf('motorcycles', $brand, $model)->getKey(), 'details' => $details])->assertSessionHasNoErrors();
        $bike('Yamaha', 'R15', ['cc' => '']);
        $this->assertSame(['155', $this->brandOf('motorcycles', 'Yamaha')->getKey()], [$ad->refresh()->details['cc'], $ad->ad_brand_id]);
        // Another model takes the place of what the first one had filled in …
        $bike('Honda', 'Livo', ['cc' => '155']);
        $this->assertSame('110', $ad->refresh()->details['cc']);
        // … but never of what the person wrote.
        $bike('Honda', 'Shine', ['cc' => '124']);
        $this->assertSame('124', $ad->refresh()->details['cc']);

        // A brand that is not in the list is written; one of another category is refused.
        $this->write($ad, ['category' => $this->kind('motorcycles')->getKey(), 'condition' => 'used_here', 'brand' => '', 'brand_name' => 'Zongshen', 'details' => []])->assertSessionHasNoErrors();
        $this->assertSame('Zongshen', $ad->refresh()->brandLabel());
        $this->write($ad, ['category' => $this->kind('motorcycles')->getKey(), 'condition' => 'used_here', 'brand' => $this->brandOf('fridges', 'Walton')->getKey(), 'details' => []])->assertSessionHasErrors('brand');
    }

    public function test_another_contact_number_needs_its_own_code(): void
    {
        $ad = $this->finished(1, ['mobile' => '০১৮১১-২২৩৩৪৪']);
        $this->assertSame('+8801811223344', $ad->contact_mobile);
        $this->get(route('ads.look', $ad))->assertSessionHasErrors('mobile');
        $this->get(route('ads.edit', $ad))->assertOk()->assertSee(__('classifieds.post.send_code'));

        Otp::$sent = [];
        $this->write($ad, ['mobile' => '01811223344', 'do' => 'code'])->assertSessionHasNoErrors();
        $this->assertSame(['ad_contact', '+8801811223344'], [Otp::$sent[0]['purpose'], Otp::$sent[0]['mobile']]);
        $this->write($ad, ['mobile' => '01811223344', 'do' => 'code_check', 'code' => Otp::$sent[0]['code'] === '111111' ? '222222' : '111111'])->assertSessionHasErrors('code');
        $this->get(route('ads.look', $ad))->assertSessionHasErrors('mobile');
        $bangla = strtr(Otp::$sent[0]['code'], array_combine(range(0, 9), ['০', '১', '২', '৩', '৪', '৫', '৬', '৭', '৮', '৯']));
        $this->write($ad, ['mobile' => '01811223344', 'do' => 'code_check', 'code' => $bangla])->assertSessionHasNoErrors();
        $this->get(route('ads.look', $ad))->assertOk()->assertSee('০১৮১১২২৩৩৪৪');

        // A third number is not proved by the code of the second.
        $this->write($ad, ['mobile' => '01911223344']);
        $this->get(route('ads.look', $ad))->assertSessionHasErrors('mobile');
        // Chat only: no number is kept at all.
        $this->write($ad, ['mobile' => '01911223344', 'contact' => 'chat', 'whatsapp' => '1']);
        $this->assertSame([null, null, false], [$ad->refresh()->contact_mobile, $ad->proved_mobile, $ad->whatsapp]);
        $this->sendIt($ad)->assertSessionHasNoErrors();
    }

    public function test_the_place_is_asked_once(): void
    {
        $this->person->forceFill(['district' => null, 'upazila' => null])->save();
        $this->assertNull($this->begin()->district);
        Addresses::create($this->person, ['label' => 'বাসা', 'district' => 'gazipur', 'upazila' => 'শ্রীপুর', 'address_line' => 'মাওনা চৌরাস্তা, ১২ নম্বর']);
        $ad = $this->begin();
        $this->assertSame(['gazipur', 'শ্রীপুর', null], [$ad->district, $ad->upazila, $ad->area]);
        $this->write($ad);
        $next = $this->begin();
        $this->assertSame(['dhaka', 'সাভার', 'ব্যাংক কলোনি'], [$next->district, $next->upazila, $next->area]);
        // Another district picked, but not its upazila again.
        $this->write($next, ['district' => 'gazipur', 'upazila' => 'সাভার'])->assertSessionHasNoErrors();
        $this->get(route('ads.look', $next))->assertSessionHasErrors('upazila');
    }

    public function test_an_ad_for_ones_own_business_and_never_for_another(): void
    {
        $data = ['name' => 'রহিম ট্রেডার্স', 'type' => 'retail', 'district' => 'dhaka', 'upazila' => 'সাভার'];
        $mine = BusinessSetup::create($this->person, $data);
        $other = BusinessSetup::create($this->newPerson(), ['name' => 'অন্যের দোকান'] + $data);
        $this->freshAccess();
        $ad = $this->finished();
        $this->write($ad, ['business' => $other->getKey()])->assertSessionHasErrors('business');
        $this->write($ad, ['business' => $mine->getKey()])->assertSessionHasNoErrors();
        $this->get(route('ads.look', $ad))->assertOk()->assertSee('রহিম ট্রেডার্স')->assertSee(__('market.ads.kind_business'));
        $mine->forceFill(['status' => 'closed'])->save();
        $this->get(route('ads.look', $ad))->assertSessionHasErrors('business');
    }

    public function test_over_the_free_number_it_stays_a_draft_until_an_earlier_one_is_closed(): void
    {
        AdSettings::fake(['free_other' => 2]);
        $first = $this->sentAd(1);
        $this->sentAd(2);
        $third = $this->finished(3);
        $this->get(route('ads.look', $third))->assertOk()->assertSee('ফ্রি বিজ্ঞাপন শেষ');
        $this->sendIt($third)->assertRedirect(route('ads.look', $third))->assertSessionHasErrors('ad');
        $this->assertSame(Ad::DRAFT, $third->refresh()->state);

        // Another group has its own places.
        $this->assertSame(1, Ads::left($this->person, 'vehicles'));
        // Changing one that was sent takes no second place.
        $this->post(route('account.ads.change', $first))->assertRedirect(route('ads.edit', $first));
        $this->sendIt($third)->assertSessionHasErrors('ad');
        $this->sendIt($first)->assertSessionHasNoErrors();

        $this->post(route('account.ads.close', $first))->assertSessionHasNoErrors();
        $this->sendIt($third)->assertSessionHasNoErrors();
        // The closed one asks for a place like a new one.
        $this->post(route('account.ads.change', $first));
        $this->sendIt($first)->assertSessionHasErrors('ad');
        $this->travel(31)->days();
        $this->sendIt($first)->assertSessionHasNoErrors();
        AdSettings::fake(['free_other' => 0, 'limits_on' => 0]);
        $this->sendIt($this->finished(4))->assertSessionHasNoErrors();
    }

    public function test_a_sent_ad_is_changed_only_as_a_draft_and_checked_again(): void
    {
        $ad = $this->sentAd();
        $number = $ad->number;
        $this->write($ad, ['price' => '1'])->assertStatus(409);
        $this->get(route('ads.edit', $ad))->assertRedirect(route('account.ads'));
        $ad->forceFill(['listed_at' => now(), 'state' => Ad::LIVE, 'live_at' => now(), 'expires_at' => now()->addDays(60)])->save();
        $this->post(route('account.ads.change', $ad))->assertRedirect(route('ads.edit', $ad));
        // Since batch 20 it keeps its last day: changing one is no way to new days.
        $this->assertSame([Ad::DRAFT, null, 60], [$ad->refresh()->state, $ad->live_at, (int) round(now()->diffInDays($ad->expires_at))]);
        $this->write($ad, ['price' => '১৭৫০০'])->assertSessionHasNoErrors();
        $this->sendIt($ad)->assertSessionHasNoErrors();
        $this->assertSame([Ad::REVIEW, $number, 1750000], [$ad->refresh()->state, $ad->number, $ad->price_paisa]);
    }

    public function test_the_rules_must_be_agreed_to_and_drafts_are_limited_and_deleted(): void
    {
        $ad = $this->finished();
        $this->post(route('ads.send', $ad), [])->assertSessionHasErrors('rules');
        $this->assertSame(Ad::DRAFT, $ad->refresh()->state);
        $this->assertSame(2, $this->files());
        $this->delete(route('account.ads.destroy', $ad))->assertRedirect(route('account.ads'));
        $this->assertSame([0, 0], [Ad::query()->count(), $this->files()]);
        // One that was sent is closed, not deleted.
        $sent = $this->sentAd();
        $this->delete(route('account.ads.destroy', $sent))->assertSessionHasErrors('ad');

        AdSettings::fake(['max_drafts' => 1]);
        $this->begin();
        $this->post(route('ads.store'), ['title' => 'আরেকটা ফ্রিজ বিক্রি হবে'])->assertSessionHasErrors('title');
    }

    public function test_drafts_nobody_touched_go_with_their_pictures_and_sent_ones_stay(): void
    {
        $sent = $this->sentAd(1);
        $old = $this->finished(2);
        $this->travel(40)->days();
        $young = $this->finished(3);
        $this->travel(21)->days();
        $this->assertSame(1, Ads::run());
        $this->assertNull(Ad::query()->find($old->getKey()));
        $this->assertNotNull(Ad::query()->find($sent->getKey()));
        $this->assertNotNull(Ad::query()->find($young->getKey()));
        $this->assertSame(4, $this->files());
    }

    public function test_the_category_is_suggested_from_the_title(): void
    {
        $first = fn (string $title) => \App\Modules\Classifieds\Support\AdTree::suggest($title)[0]->key ?? null;
        $this->assertSame(['fridges', 'motorcycles', 'mobile_phones', 'rent_homes', 'sale_land', 'cows', 'tuition', 'repair'], array_map($first, [
            'Walton ফ্রিজ ২৫২ লিটার', 'Honda Livo ২০২৩', 'Samsung Galaxy A54 ৮/২৫৬', 'মিরপুরে ফ্ল্যাট ভাড়া হবে', 'সাভারে ৫ কাঠা জমি বিক্রি', 'শাহিওয়াল গাভী, দুধ দেয়', 'এসএসসি গণিত টিউশন', 'এসি সার্ভিস ও মেরামত',
        ]));
        $this->assertNull($first('কিছু একটা দেব'));
    }

    public function test_a_category_switched_off_here_or_in_the_shop_takes_no_new_ads(): void
    {
        $ad = $this->finished();
        \App\Models\ProductCategory::query()->where('key', 'household')->update(['sections' => json_encode(['shop'])]);
        $this->get(route('ads.create'))->assertOk()->assertDontSee('ওয়াশিং মেশিন');
        $this->get(route('ads.edit', $ad))->assertOk();
        $this->get(route('ads.look', $ad))->assertSessionHasErrors('category');
        \App\Models\ProductCategory::query()->where('key', 'household')->update(['sections' => json_encode(['shop', 'ads'])]);
        $this->get(route('ads.look', $ad))->assertOk();
        AdCategory::query()->where('key', 'fridges')->update(['is_active' => false]);
        $this->sendIt($ad)->assertSessionHasErrors('ad');
        $this->post(route('ads.store'), ['title' => 'ভালো একটা ফ্রিজ', 'category' => $ad->ad_category_id])->assertSessionHasErrors('category');
    }

    public function test_every_page_in_english_has_its_words(): void
    {
        $ad = $this->finished();
        $sent = $this->sentAd(2);
        $this->withSession(['locale' => 'en']);

        foreach ([route('ads.create'), route('ads.edit', $ad), route('ads.look', $ad), route('ads.rules'), route('account.ads'), route('account.ads.show', $sent), route('ads.index')] as $url) {
            $page = $this->get($url)->assertOk();
            $this->assertDoesNotMatchRegularExpression('/\b(classifieds|ad_categories|market|ui)\.[a-z_]+(\.[a-z_]+)*\b(?!\.(com|php))/', strip_tags((string) preg_replace('/<script.*?<\/script>/s', '', $page->getContent())), $url);
        }
        $this->get(route('ads.look', $ad))->assertSee('252 litres')->assertSee('Used: good');
    }

    public function test_no_invented_ad_stands_on_a_live_site(): void
    {
        config(['hisabdali.storefront.sample_products' => false]);
        $this->get(route('ads.index'))->assertOk()->assertSee(__('classifieds.nothing_yet.title'))->assertDontSee('Samsung Galaxy A54')->assertDontSee(__('market.sample_note.ads'));
        $this->get(route('ads.show', 'samsung-a54-used'))->assertNotFound();
        $this->get(route('ads.category', 'vehicles'))->assertOk()->assertDontSee('Honda Livo');
    }

    /** M26.04 (batch 49). */
    public function test_somebody_whose_age_nobody_asked_is_asked_first_and_comes_back(): void
    {
        $this->person->forceFill(['age_asked_at' => null])->save();
        $this->get(route('ads.create'))->assertRedirect(route('account.ask.show'));
        $this->post(route('ads.store'), ['title' => 'Honda Livo ২০২৩ মডেল'])->assertSessionHasErrors(['title' => __('classifieds.errors.age')]);
        $this->assertSame(0, Ad::query()->count());
        $this->post(route('account.ask.store'), ['is_minor' => '0'])->assertSessionHasNoErrors()->assertRedirect(route('ads.create'));
        $this->get(route('ads.create'))->assertOk()->assertSee(__('classifieds.post.begin'));
    }
}
