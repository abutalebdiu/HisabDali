<?php

namespace Tests\Feature;

use App\Models\Business;
use App\Models\Membership;
use App\Models\ProductCategory;
use App\Models\Role;
use App\Models\Unit;
use App\Models\User;
use App\Modules\AccountSecurity\Support\Otp;
use App\Modules\EduStudents\Tests\PageWalk;
use App\Modules\Items\Models\Item;
use App\Modules\Listings\Models\OnlineListing;
use App\Modules\Policies\Models\PolicyDocument;
use App\Modules\SellerOrders\Models\SellerOrder;
use App\Modules\Sellers\Models\SellerProfile;
use App\Modules\Settings\ShopRules;
use App\Modules\ShopOrders\Models\ShopOrder;
use App\Modules\Stock\Support\OpeningStock;
use App\Modules\Stock\Support\Stores;
use App\Support\Access\CurrentBusiness;
use App\Support\Display;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Whole ways through the site as a person goes them, only by pages and forms,
 * on a database as a new server has it: a shopkeeper from sign-up to the
 * first order from the website, a staff member who was invited by number, and
 * somebody of 16 with a guardian. Added by hand (batch 49).
 */
class JourneysTest extends TestCase
{
    use PageWalk;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Http::preventStrayRequests();
        Storage::fake('local');
        Storage::fake('public');
        Otp::$sent = [];
        $this->seed();
    }

    protected function tearDown(): void
    {
        ShopRules::fake(null);
        parent::tearDown();
    }

    private function code(string $purpose = 'sign_up'): string
    {
        return Display::digits((string) collect(Otp::$sent)->where('purpose', $purpose)->last()['code']);
    }

    /** Pages of the person that this batch made or changed, and every link on them; the abbreviations are used in Bangla too. @param list<string> $starts @return list<string> */
    private function walk(array $starts, string $locale): array
    {
        return $this->walkPages($starts, '#^/(panel/modules|panel/seller$|account$|account/(before|consents|notices))#', $locale, ['তানভীর হাসান', 'রহিম উদ্দিন', 'রহিম স্টোর', 'মোঃ হাসান আলী', 'মসুর ডাল', 'করিম মিয়া', 'সাভার', 'ঢাকা', 'NID', 'গ্রাম কাশিমপুর', 'কাগজ ঠিক আছে', 'POS', 'Seller Center', ...($locale === 'en' ? ['ত', 'র'] : [])], 80)['faults'];
    }

    /** @param array<string, mixed> $more */
    private function signUp(string $name, string $mobile, array $more = []): User
    {
        $this->get(route('register'))->assertOk();
        $form = $more + ['name' => $name, 'mobile' => $mobile, 'district' => 'dhaka', 'upazila' => 'সাভার', 'password' => 'dhan2026bd', 'password_confirmation' => 'dhan2026bd', 'consent' => '1', 'is_minor' => '0'];
        $this->post(route('register.code'), $form)->assertSessionHasNoErrors();
        $this->post(route('register.store'), $form + ['otp' => $this->code()])->assertSessionHasNoErrors()->assertRedirect(route('register.setup'));

        return User::query()->where('name', $name)->sole();
    }

    private function openShop(User $user, string $type = 'retail'): Business
    {
        $this->get(route('register.setup'))->assertOk();
        $this->post(route('register.setup.store'), ['choice' => 'business', 'type' => $type, 'business_name' => 'রহিম স্টোর', 'business_district' => 'dhaka', 'business_upazila' => 'সাভার'])
            ->assertSessionHasNoErrors()->assertRedirect(route('panel.home'));
        $this->freshAccess();
        $this->get(route('panel.home'))->assertOk();

        return Business::query()->where('owner_id', $user->id)->sole();
    }

    private function nobody(): void
    {
        auth()->shouldUse('web'); // signInAdmin made the other guard the first one
        auth('web')->logout();
        $this->flushSession();
        $this->freshAccess();
    }

    /** Signed in again with the password, by the form. */
    private function signIn(string $mobile, string $password = 'dhan2026bd'): void
    {
        $this->nobody();
        $this->post(route('login.store'), ['mobile' => $mobile, 'password' => $password])->assertSessionHasNoErrors()->assertRedirect();
        $this->freshAccess();
    }

    public function test_a_shopkeeper_from_sign_up_to_the_first_order_from_the_website(): void
    {
        ShopRules::fake(['review_first' => 0]);
        $rahim = $this->signUp('রহিম উদ্দিন', '০১৭১১০০০০২১');
        $shop = $this->openShop($rahim);

        // Online sale is found, looked at and switched on.
        $this->get(route('panel.seller.show'))->assertRedirect(route('panel.home'));
        $this->get(route('panel.modules.index'))->assertOk()->assertSee(route('panel.modules.ask', 'M15'));
        $this->get(route('panel.modules.ask', 'M15'))->assertOk();
        $this->put(route('panel.modules.update', 'M15'), ['on' => '1', 'version' => Display::digits((string) $shop->refresh()->config_version), 'confirm_dependencies' => '1', 'rights' => '1'])
            ->assertSessionHasNoErrors()->assertRedirect(route('panel.modules.index'))->assertSessionHas('success');
        $this->freshAccess();
        $this->get(route('panel.modules.index'))->assertOk()->assertSee(route('panel.seller.show'));

        // The application.
        $this->get(route('panel.seller.show'))->assertOk();
        $this->get(route('panel.seller.edit'))->assertOk();
        $pdf = fn (string $name) => UploadedFile::fake()->createWithContent($name.'.pdf', '%PDF-1.4 '.$name);
        $this->put(route('panel.seller.update'), ['seller_kind' => 'farmer', 'full_name' => 'রহিম উদ্দিন', 'nid' => '১২৩৪৫৬৭৮৯০', 'mobile' => '০১৭১১০০০০২১', 'address' => 'গ্রাম কাশিমপুর, সাভার, ঢাকা',
            'papers' => ['photo' => UploadedFile::fake()->image('me.jpg', 300, 300), 'nid_front' => $pdf('front'), 'nid_back' => $pdf('back')]])->assertSessionHasNoErrors();
        $this->post(route('panel.seller.submit'), ['consent' => '1'])->assertSessionHasNoErrors();
        $profile = SellerProfile::query()->withoutGlobalScopes()->sole();

        // The admin approves.
        $this->signInAdmin();
        $this->get(route('admin.sellers.index'))->assertOk()->assertSee('রহিম স্টোর');
        $this->get(route('admin.sellers.show', $profile))->assertOk();
        $this->patch(route('admin.sellers.decide', $profile), ['decision' => 'approve', 'reason' => 'কাগজ ঠিক আছে'])->assertSessionHasNoErrors();
        auth('admin')->logout();

        // A product with stock, listed with a picture.
        $this->signIn('০১৭১১০০০০২১');
        $this->get(route('panel.items.create'))->assertOk();
        $this->openBusinessAs($rahim, $shop);
        $kg = (string) Unit::query()->where('key', 'kg')->value('id');
        $category = (string) ProductCategory::query()->where('key', 'other')->value('id');
        $item = new Item;
        $item->forceFill(['business_id' => $shop->id, 'item_type' => 'goods', 'name' => 'মসুর ডাল', 'category_id' => $category, 'base_unit_id' => $kg, 'buy_price' => 80, 'sell_price' => 110, 'track_stock' => true, 'status' => Item::ACTIVE])->save();
        $store = Stores::ensureDefault($shop);
        OpeningStock::create($shop, [['item_id' => $item->id, 'store_id' => $store->id, 'qty' => '100', 'unit_id' => $kg, 'rate' => '80']], now('Asia/Dhaka')->toDateString(), userId: (string) $rahim->id);
        $this->get(route('panel.online_listings.create'))->assertOk();
        $this->post(route('panel.online_listings.store'), ['name' => 'মসুর ডাল', 'category_id' => $category, 'stock_location_id' => (string) $store->id, 'description' => 'দেশি ডাল, পাথর বাছা, ভালো করে শুকানো।', 'return_rule' => 'on_delivery', 'sale_scope' => 'country',
            'variants' => [['item_id' => (string) $item->id, 'unit_id' => $kg, 'price' => '১১০', 'mode' => 'shared']]])->assertSessionHasNoErrors();
        $listing = OnlineListing::query()->withoutGlobalScopes()->sole();
        $this->post(route('panel.online_listings.photos.store', $listing), ['photos' => [UploadedFile::fake()->image('p.jpg', 600, 400)]])->assertSessionHasNoErrors();
        $this->post(route('panel.online_listings.state', $listing), ['to' => 'live', 'action' => 'submit'])->assertSessionHasNoErrors();
        $this->assertSame(OnlineListing::LIVE, $listing->refresh()->status, json_encode(session()->all(), JSON_UNESCAPED_UNICODE));

        // A buyer without an account orders five kilos.
        $this->nobody();
        $this->get(route('shop.show', $listing->slug))->assertOk()->assertSee('মসুর ডাল');
        $this->post(route('shop.cart.add'), ['slug' => $listing->slug, 'qty' => '৫'])->assertSessionHasNoErrors();
        $this->get(route('shop.cart'))->assertOk()->assertSee('৳৫৫০');
        $page = (string) $this->get(route('shop.checkout'))->assertOk()->getContent();
        preg_match_all('/<input[^>]+type="hidden"[^>]+name="([a-z_]+)"[^>]+value="([^"]*)"/', $page, $m);
        $hidden = array_combine($m[1], $m[2]);
        $this->post(route('shop.checkout.quote'), ['district' => 'dhaka', 'thana' => 'ধামরাই'])->assertOk();
        $this->post(route('shop.checkout.store'), ['name' => 'করিম মিয়া', 'mobile' => '০১৭১২৩৪৫৬৭৮', 'district' => 'dhaka', 'thana' => 'ধামরাই', 'address' => 'বাসা ৫, কলেজ রোড', 'total' => '60000', 'payment' => 'cod', 'terms' => '1', 'accept' => '1'] + $hidden)->assertSessionHasNoErrors();
        $order = ShopOrder::query()->sole();
        $part = $order->parts()->withoutGlobalScopes()->sole();
        $this->get(route('shop.order', $order->number))->assertOk();

        // The owner sees the order and takes it.
        $this->signIn('০১৭১১০০০০২১');
        $this->get(route('panel.home'))->assertOk();
        $this->get(route('panel.seller_orders.index'))->assertOk()->assertSee($part->number);
        $this->post(route('panel.seller_orders.accept', $part))->assertSessionHas('success');
        $this->assertNotSame(SellerOrder::DELIVERED, $part->refresh()->state);

        // And nothing on his way was broken, in both languages.
        foreach (['bn', 'en'] as $locale) {
            $this->assertSame([], $this->walk([route('panel.modules.index'), route('panel.seller.show'), route('account.home'), route('account.consents.index')], $locale), $locale);
        }
    }

    public function test_a_staff_member_invited_by_number_signs_up_and_works(): void
    {
        $rahim = $this->signUp('রহিম উদ্দিন', '০১৭১১০০০০২১');
        $shop = $this->openShop($rahim);
        $role = Role::withoutGlobalScope('business')->where('business_id', $shop->id)->where('key', 'data_entry')->sole();
        $this->get(route('panel.staff.create', ['mobile' => '০১৭১১০০০০২২']))->assertOk();
        $this->post(route('panel.staff.store'), ['name' => 'সুমন আলী', 'mobile' => '০১৭১১০০০০২২', 'role_id' => $role->id, 'access' => 'invite', 'send_sms' => '1'])->assertSessionHasNoErrors()->assertSessionHas('success');
        $membership = Membership::withoutGlobalScope('business')->where('mobile', '+8801711000022')->sole();
        $this->get(route('panel.staff.show', $membership))->assertOk();

        $this->nobody();
        $sumon = $this->signUp('সুমন আলী', '01711000022');
        $this->assertSame([Membership::ACTIVE, (string) $sumon->id], [$membership->refresh()->status, (string) $membership->user_id]);
        $this->get(route('account.home'))->assertOk()->assertSee('রহিম স্টোর');
        $this->withSession([CurrentBusiness::SESSION_KEY => $shop->id]);
        $this->freshAccess();
        $this->get(route('panel.home'))->assertOk();
        $this->get(route('panel.sales.create'))->assertOk();
        $this->get(route('panel.modules.index'))->assertForbidden();
    }

    public function test_somebody_of_sixteen_with_a_guardian(): void
    {
        $father = ['is_minor' => '1', 'guardian_name' => 'মোঃ হাসান আলী', 'guardian_mobile' => '০১৭১১০০০০০৯', 'guardian_relation' => 'father'];
        $form = $father + ['name' => 'তানভীর হাসান', 'mobile' => '০১৭১১০০০০১১', 'district' => 'dhaka', 'upazila' => 'সাভার', 'password' => 'dhan2026bd', 'password_confirmation' => 'dhan2026bd', 'consent' => '1'];
        $this->post(route('register.guardian_code'), $form)->assertSessionHasNoErrors();
        $this->post(route('register.code'), $form)->assertSessionHasNoErrors();
        $this->post(route('register.store'), $form + ['otp' => $this->code(), 'guardian_otp' => $this->code('guardian_consent')])->assertSessionHasNoErrors()->assertRedirect(route('register.setup'));
        $tanvir = User::query()->where('name', 'তানভীর হাসান')->sole();
        $this->assertTrue((bool) $tanvir->is_minor);
        $this->openShop($tanvir, 'personal');

        foreach (['bn', 'en'] as $locale) {
            $this->assertSame([], $this->walk([route('account.home'), route('account.consents.index'), route('panel.home')], $locale), $locale);
        }
        $this->get(route('ads.create'))->assertOk()->assertSee(__('classifieds.errors.minor'));
        $this->assertTrue(PolicyDocument::query()->live()->exists());
    }
}
