<?php

namespace Tests\Feature\Site;

use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** Public website pages (MS1a part 1): every page opens in Bangla and English, all services shown, no "coming soon". */
class SiteTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }

    /** @return array<string, array{0: string, 1: string, 2: string}> route, Bangla text, English text */
    public static function pages(): array
    {
        return [
            'home' => ['home', 'আপনার ব্যবসার পুরো হিসাব, এক জায়গায়', 'All your business accounts in one place'],
            'features' => ['site.features', 'সুবিধা ও ব্যবসার ধরন', 'Features and business types'],
            'pricing' => ['site.pricing', '৳১৯৯', '৳199'],
            'about' => ['site.about', 'আমাদের লক্ষ্য', 'Our mission'],
            'contact' => ['site.contact', 'বার্তা পাঠান', 'Send a message'],
            'help' => ['site.help', 'সাধারণ প্রশ্ন', 'Common questions'],
            'terms' => ['site.terms', 'শর্তাবলি', 'Terms'],
            'privacy' => ['site.privacy', 'গোপনীয়তা', 'Privacy'],
            'login' => ['login', 'আবার স্বাগতম', 'Welcome back'],
            'register' => ['register', 'মোবাইল নম্বর যাচাই', 'Verify your mobile number'],
            'forgot' => ['password.request', 'পাসওয়ার্ড ভুলে গেলে', 'Forgot password'],
            'shop' => ['shop.index', 'মিনিকেট চাল', 'Miniket rice'],
            'products' => ['shop.products', 'কাঁচা মরিচ', 'Green chillies'],
            'types' => ['site.types', 'সাধারণ দোকান', 'Retail shop'],
            'track' => ['shop.track', 'অর্ডার কোথায় আছে', 'Track your order'],
        ];
    }

    #[DataProvider('pages')]
    public function test_each_page_opens_in_bangla_and_english(string $route, string $bn, string $en): void
    {
        $this->withSession(['locale' => 'bn'])->get(route($route))
            ->assertOk()
            ->assertSee('<html lang="bn">', false)
            ->assertSee($bn);

        $this->withSession(['locale' => 'en'])->get(route($route))
            ->assertOk()
            ->assertSee('<html lang="en">', false)
            ->assertSee($en);
    }

    public function test_sign_in_pages_have_the_site_menu_and_a_show_password_button(): void
    {
        foreach (['login', 'register', 'password.request'] as $route) {
            $this->withSession(['locale' => 'bn'])->get(route($route))
                ->assertOk()
                ->assertSee(__('site.nav.features'))
                ->assertSee(__('site.auth.show_password'))
                ->assertSee('type="password"', false);
        }
    }

    public function test_every_layout_has_the_language_switch(): void
    {
        foreach (['home', 'login', 'shop.index'] as $route) {
            $this->get(route($route))
                ->assertSee(route('locale.switch', 'bn'), false)
                ->assertSee(route('locale.switch', 'en'), false);
        }
    }

    public function test_the_website_never_says_coming_soon(): void
    {
        foreach (array_column(self::pages(), 0) as $route) {
            $this->withSession(['locale' => 'bn'])->get(route($route))
                ->assertDontSee('শীঘ্রই')
                ->assertDontSee('প্রস্তাবিত')
                ->assertDontSee('খসড়া');

            $this->withSession(['locale' => 'en'])->get(route($route))
                ->assertDontSee('Coming soon')
                ->assertDontSee('coming soon');
        }
    }

    public function test_form_buttons_look_normal(): void
    {
        foreach (['site.contact', 'login', 'register', 'password.request'] as $route) {
            $this->get(route($route))->assertDontSee('aria-disabled', false);
        }
    }

    public function test_home_shows_every_service_group_and_every_business_type(): void
    {
        $response = $this->withSession(['locale' => 'bn'])->get(route('home'));

        foreach (__('site.home.services', [], 'bn') as $group) {
            $response->assertSee($group['title']);
        }

        foreach (\App\Support\Site\SiteContent::businessTypes() as $type) {
            $response->assertSee($type['bn']);
        }
    }

    public function test_contact_details_show_only_when_set(): void
    {
        config(['hisabdali.site.contact.phone' => '09600000000', 'hisabdali.site.contact.address' => '']);

        $this->withSession(['locale' => 'en'])->get(route('site.contact'))
            ->assertSee('09600000000')
            ->assertDontSee('Address');
    }

    public function test_help_search_filters_topics(): void
    {
        $this->withSession(['locale' => 'en'])->get(route('site.help', ['q' => 'bKash']))
            ->assertSee('Paying by bKash')
            ->assertDontSee('Adding a plot');

        $this->withSession(['locale' => 'en'])->get(route('site.help', ['q' => 'zzzz']))
            ->assertSee('Nothing found');
    }

    public function test_shop_filters_by_category_and_search(): void
    {
        $this->withSession(['locale' => 'en'])->get(route('shop.products', ['category' => 'dairy-eggs']))
            ->assertSee('Fresh cow milk')
            ->assertDontSee('Miniket rice');

        $this->withSession(['locale' => 'bn'])->get(route('shop.products', ['q' => 'চাল']))
            ->assertSee('মিনিকেট চাল')
            ->assertDontSee('কাস্তে');
    }

    public function test_product_page_and_unknown_product(): void
    {
        $this->withSession(['locale' => 'bn'])->get(route('shop.show', 'miniket-rice'))
            ->assertOk()
            ->assertSee('৳৬৮')
            ->assertSee('রহিম ট্রেডার্স');

        $this->get(route('shop.show', 'no-such-product'))->assertNotFound();
    }

    public function test_business_type_pages_search_and_detail(): void
    {
        $this->withSession(['locale' => 'en'])->get(route('site.types', ['group' => 'farm']))
            ->assertOk()
            ->assertSee('Farm')
            ->assertDontSee('Retail shop');

        $this->withSession(['locale' => 'en'])->get(route('site.types', ['q' => 'zzzz']))
            ->assertSee('No business type matches this search.');

        $this->withSession(['locale' => 'bn'])->get(route('site.type', 'retail'))
            ->assertOk()
            ->assertSee('সাধারণ দোকান')
            ->assertSee('POS কাউন্টার');

        $this->withSession(['locale' => 'en'])->get(route('site.type', 'farm'))
            ->assertOk()
            ->assertSee('Farms and plots');

        $this->get(route('site.type', 'no_such_type'))->assertNotFound();
    }

    public function test_bag_add_change_remove_and_bangla_digits(): void
    {
        $this->post(route('shop.cart.add'), ['slug' => 'miniket-rice', 'qty' => '২'])
            ->assertSessionHas('shop.cart', ['miniket-rice' => 2]);

        $this->withSession(['shop.cart' => ['miniket-rice' => 2], 'locale' => 'bn'])->get(route('shop.cart'))
            ->assertOk()
            ->assertSee('মিনিকেট চাল')
            ->assertSee('৳১৩৬');

        $this->withSession(['shop.cart' => ['miniket-rice' => 2]])
            ->post(route('shop.cart.update'), ['slug' => 'miniket-rice', 'qty' => 0])
            ->assertSessionHas('shop.cart', []);

        $this->post(route('shop.cart.add'), ['slug' => 'no-such-product'])->assertNotFound();
    }

    public function test_checkout_needs_a_bag_checks_fields_and_shows_the_order(): void
    {
        $this->get(route('shop.checkout'))->assertRedirect(route('shop.cart'));

        $this->withSession(['shop.cart' => ['miniket-rice' => 1]])
            ->post(route('shop.checkout.store'), [])
            ->assertSessionHasErrors(['name', 'mobile', 'district', 'thana', 'address', 'payment']);

        $response = $this->withSession(['shop.cart' => ['miniket-rice' => 1], 'locale' => 'en'])
            ->post(route('shop.checkout.store'), [
                'name' => 'Abu Taleb', 'mobile' => '০১৭১২৩৪৫৬৭৮',
                'district' => 'dhaka', 'thana' => 'সাভার', 'address' => 'House 12, Road 4', 'payment' => 'cod',
            ]);
        $response->assertSessionHasNoErrors()->assertSessionMissing('shop.cart');

        $this->followRedirects($response)->assertOk()->assertSee('Thank you, your order is in')->assertSee('৳218');

        $this->get(route('shop.order', 'HD-000000-0000'))->assertNotFound();
    }

    public function test_buyer_district_sets_charge_and_blocks_far_or_vehicle_items(): void
    {
        $this->post(route('shop.location'), ['district' => 'nowhere'])->assertSessionHasErrors('district');
        $this->post(route('shop.location'), ['district' => 'dhaka'])->assertSessionHas('shop.location', 'dhaka');

        $this->withSession(['shop.location' => 'dhaka'])
            ->post(route('shop.cart.add'), ['slug' => 'pickup-1-ton'])
            ->assertSessionHasErrors('slug');

        $cart = \App\Support\Site\SampleCatalog::cart(['miniket-rice' => 1, 'bottle-gourd' => 1], 'dhaka');
        $this->assertSame(200, $cart['delivery']);
        $this->assertSame(0, $cart['blocked']);
        $this->assertTrue(\App\Support\Site\Locations::reaches('district', 'dhaka', 'dhaka'));
        $this->assertFalse(\App\Support\Site\Locations::reaches('district', 'naogaon', 'dhaka'));
    }

    public function test_unknown_page_shows_the_friendly_not_found_page(): void
    {
        $this->get('/no-such-page')
            ->assertNotFound()
            ->assertSee(__('site.not_found.title'));
    }
}
