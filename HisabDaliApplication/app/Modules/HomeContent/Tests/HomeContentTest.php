<?php

namespace App\Modules\HomeContent\Tests;

use App\Models\AuditLog;
use App\Models\Setting;
use App\Modules\HomeContent\Models\HomeFaq;
use App\Modules\HomeContent\Support\HomeContent;
use App\Modules\Sellers\Models\SellerStore;
use App\Modules\ShopOrders\Tests\ShopOrderTestSetup;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** M24.06 The front pages as the admin wants them: words, parts, notice, picks, questions, a look first, back to the start. Added by hand (batch 15). */
class HomeContentTest extends TestCase
{
    use RefreshDatabase, ShopOrderTestSetup {
        ShopOrderTestSetup::setUp as setUpShop;
        ShopOrderTestSetup::tearDown as tearDownShop;
    }

    protected function setUp(): void
    {
        $this->setUpShop();
        HomeContent::fake(null);
    }

    protected function tearDown(): void
    {
        HomeContent::fake(null);
        $this->travelBack();
        $this->tearDownShop();
    }

    /** The form as it stands when nothing was changed. @param array<string, mixed> $over */
    private function filled(array $over = []): array
    {
        $form = ['notice' => ['bn' => '', 'en' => '', 'link' => '', 'from' => '', 'to' => '', 'place' => 'both'], 'picks' => ['products' => '', 'sellers' => '']];

        foreach (HomeContent::PAGES as $page) {
            $form[$page] = ['title_bn' => '', 'title_en' => '', 'text_bn' => '', 'text_en' => ''];
            foreach (HomeContent::SECTIONS[$page] as $i => $section) {
                $form[$page]['at'][$section] = (string) (($i + 1) * 10);
                $form[$page]['on'][$section] = '1';
            }
        }

        return array_replace_recursive($form, $over);
    }

    private function publish(array $form)
    {
        $this->signInAdmin(['content']);

        return $this->put(route('admin.home_content.update'), $form);
    }

    /** Where each part stands on the front page of the website. */
    private function home(string $locale = 'bn')
    {
        $this->visitor();

        return $this->withSession(['locale' => $locale])->get(route('home'))->assertOk();
    }

    private function shop(string $locale = 'bn')
    {
        $this->visitor();

        return $this->withSession(['locale' => $locale])->get(route('shop.index'))->assertOk();
    }

    public function test_with_nothing_set_both_pages_are_as_they_were_made(): void
    {
        $this->home()->assertSeeInOrder([__('site.home.hero_title'), __('site.home.services_title'), __('site.home.types_title'), __('site.home.steps_title'), __('site.home.features_title'), __('site.home.pricing_title'), __('site.home.app_title')])
            ->assertDontSee('সাধারণ প্রশ্ন');
        $this->shop()->assertSeeInOrder([__('site.shop.hero_title'), __('site.shop.categories'), __('storefront.home.new'), 'মসুর ডাল'])->assertDontSee('আমাদের বাছাই');

        // Saving the untouched form changes nothing either.
        $this->publish($this->filled())->assertSessionHasNoErrors()->assertRedirect(route('admin.home_content.index'));
        $this->assertSame(HomeContent::defaults(), HomeContent::all());
        $this->home()->assertSeeInOrder([__('site.home.services_title'), __('site.home.app_title')]);
    }

    public function test_the_admin_sets_words_order_and_what_shows(): void
    {
        $form = $this->filled(['site' => ['title_bn' => 'নতুন বছরের হিসাব', 'title_en' => 'Books for the new year', 'at' => ['app' => '৫', 'services' => '৯০']]]);
        unset($form['site']['on']['steps'], $form['shop']['on']['new'], $form['shop']['on']['popular'], $form['shop']['on']['rows']);
        $this->publish($form)->assertSessionHasNoErrors();
        $this->home()->assertSeeInOrder(['নতুন বছরের হিসাব', __('site.home.app_title'), __('site.home.types_title'), __('site.home.services_title')])
            ->assertDontSee(__('site.home.steps_title'))->assertDontSee(__('site.home.hero_title'))->assertSee(__('site.home.hero_text'));
        $this->home('en')->assertSee('Books for the new year');
        $this->shop()->assertDontSee(__('storefront.home.new'))->assertSee(__('site.shop.categories'));
        $this->assertSame(1, AuditLog::query()->withoutGlobalScopes()->where('event', 'admin.shop_front.content_updated')->count());

        // Back to the start.
        $this->signInAdmin(['content']);
        $this->delete(route('admin.home_content.reset'))->assertSessionHas('success');
        $this->assertNull(Setting::query()->find(HomeContent::KEY));
        $this->home()->assertSee(__('site.home.hero_title'))->assertSee(__('site.home.steps_title'))->assertDontSee('নতুন বছরের হিসাব');
    }

    public function test_the_notice_shows_on_its_days_and_its_page_with_a_safe_link(): void
    {
        $today = now('Asia/Dhaka');
        $notice = ['on' => '1', 'bn' => 'ঈদে তিন দিন অফিস বন্ধ', 'en' => 'Closed for three days', 'link' => '/shop', 'place' => 'shop', 'from' => $today->copy()->addDay()->toDateString(), 'to' => $today->copy()->addDays(3)->toDateString()];
        $this->publish($this->filled(['notice' => $notice]))->assertSessionHasNoErrors();
        $this->shop()->assertDontSee('ঈদে তিন দিন অফিস বন্ধ');
        $this->travel(2)->days();
        $this->shop()->assertSee('ঈদে তিন দিন অফিস বন্ধ')->assertSee('href="'.url('/shop').'"', false);
        $this->shop('en')->assertSee('Closed for three days');
        $this->home()->assertDontSee('ঈদে তিন দিন অফিস বন্ধ');
        $this->travel(2)->days();
        $this->shop()->assertDontSee('ঈদে তিন দিন অফিস বন্ধ');

        $this->signInAdmin(['content']);
        foreach (['javascript:alert(1)', '//evil.example', 'http://example.com', 'https://me@evil.example', '/\\evil.example', 'shop'] as $bad) {
            $this->put(route('admin.home_content.update'), $this->filled(['notice' => ['link' => $bad] + $notice]))->assertSessionHasErrors('notice.link');
        }
        $this->put(route('admin.home_content.update'), $this->filled(['notice' => ['en' => ''] + $notice]))->assertSessionHasErrors('notice.en');
        $this->put(route('admin.home_content.update'), $this->filled(['notice' => ['from' => $today->copy()->addDays(9)->toDateString(), 'to' => $today->copy()->addDays(8)->toDateString()] + $notice]))->assertSessionHasErrors('notice.to');
    }

    public function test_the_words_are_never_read_as_code(): void
    {
        $this->publish($this->filled(['notice' => ['on' => '1', 'bn' => 'ছাড় 5 < 10 & "বেশি"', 'en' => 'x'.'yz', 'place' => 'both'], 'shop' => ['title_bn' => '{{ config("app.key") }}']]))->assertSessionHasNoErrors();
        $this->shop()->assertSee('ছাড় 5 &lt; 10 &amp; &quot;বেশি&quot;', false)->assertSee('{{ config("app.key") }}')->assertDontSee((string) config('app.key'));
    }

    public function test_picked_products_sellers_and_categories(): void
    {
        $other = $this->makeListing($this->makeItem('মুগ ডাল'));
        $store = SellerStore::query()->where('business_id', $this->business->id)->first() ?? new SellerStore;
        $store->forceFill(['business_id' => $this->business->id, 'name' => $this->business->name, 'slug' => 'rahim-farm', 'is_published' => true])->save();
        $slug = (string) \App\Support\Site\ShopCategories::all()[0]['slug'];
        $picks = ['products' => route('shop.show', $other->slug)."\n".$this->listing->slug, 'sellers' => 'rahim-farm', 'categories' => [$slug]];
        $this->publish($this->filled(['picks' => $picks]))->assertSessionHasNoErrors();
        $this->assertSame([[$slug], [$other->slug, $this->listing->slug], ['rahim-farm']], array_values(HomeContent::all()['picks']));
        $this->shop()->assertSeeInOrder(['আমাদের বাছাই', 'মুগ ডাল', 'মসুর ডাল']);

        // One that is no longer sold is left out by itself.
        $other->forceFill(['status' => 'paused'])->save();
        \App\Modules\Listings\Support\PublicListings::forget();
        HomeContent::fake(null);
        $this->visitor();
        $this->assertSame([$this->listing->slug], array_column(HomeContent::picked()['products'], 'slug'));

        $this->signInAdmin(['content']);
        foreach (['products' => 'nei-emon', 'sellers' => 'nei-emon'] as $key => $bad) {
            $this->put(route('admin.home_content.update'), $this->filled(['picks' => [$key => $bad]]))->assertSessionHasErrors('picks.'.$key);
        }
        $this->put(route('admin.home_content.update'), $this->filled(['picks' => ['products' => implode("\n", array_fill(0, 9, $this->listing->slug))]]))->assertSessionHasErrors('picks.products');
        $this->put(route('admin.home_content.update'), $this->filled(['picks' => ['categories' => ['nei-emon']]]))->assertSessionHasErrors('picks.categories.0');
    }

    public function test_questions_show_on_their_page_in_their_order(): void
    {
        foreach ([['কীভাবে শুরু করব?', 'site', 20, true], ['ফি কত?', 'both', 10, true], ['পণ্য ফেরত দেব কীভাবে?', 'shop', 5, true], ['পুরোনো প্রশ্ন?', 'both', 1, false]] as [$q, $place, $sort, $on]) {
            HomeFaq::create(['question_bn' => $q, 'question_en' => 'Q '.$sort, 'answer_bn' => 'উত্তর '.$sort, 'answer_en' => 'A '.$sort, 'place' => $place, 'sort' => $sort, 'is_active' => $on]);
        }
        $this->home()->assertSeeInOrder(['সাধারণ প্রশ্ন', 'ফি কত?', 'উত্তর 10', 'কীভাবে শুরু করব?'])->assertDontSee('পণ্য ফেরত দেব কীভাবে?')->assertDontSee('পুরোনো প্রশ্ন?');
        $this->shop()->assertSeeInOrder(['পণ্য ফেরত দেব কীভাবে?', 'ফি কত?'])->assertDontSee('কীভাবে শুরু করব?');
        $this->home('en')->assertSee('Q 20')->assertSee('A 20')->assertDontSee('ফি কত?');
    }

    public function test_a_look_first_shows_only_the_admin_and_changes_nothing(): void
    {
        $this->publish($this->filled(['shop' => ['title_bn' => 'দেখে নেওয়ার লেখা'], 'look' => 'shop']))->assertRedirect(route('admin.home_content.preview', 'shop'));
        $page = $this->get(route('admin.home_content.preview', 'shop'))->assertOk()->assertSee('দেখে নেওয়ার লেখা')->assertSee('এটা শুধু আপনি দেখছেন।');
        $this->assertStringStartsWith('<!DOCTYPE', ltrim($page->getContent()));
        $this->get(route('admin.home_content.index', ['draft' => 1]))->assertOk()->assertSee('দেখে নেওয়ার লেখা');
        $this->get(route('admin.home_content.index'))->assertOk()->assertDontSee('দেখে নেওয়ার লেখা');
        $this->get(route('admin.home_content.preview', 'site'))->assertOk();
        $this->shop()->assertDontSee('দেখে নেওয়ার লেখা')->assertSee(__('site.shop.hero_title'));
        auth('admin')->logout();
        $this->get(route('admin.home_content.preview', 'shop'))->assertRedirect();
    }

    public function test_who_may(): void
    {
        $this->signInAdmin(['operations']);
        $this->get(route('admin.home_content.index'))->assertOk();
        $this->put(route('admin.home_content.update'), $this->filled())->assertForbidden();
        $this->delete(route('admin.home_content.reset'))->assertForbidden();
        $this->get(route('admin.home_faqs.index'))->assertOk();
        $this->get(route('admin.home_faqs.create'))->assertForbidden();
        $this->signInAdmin(['support']);
        $this->get(route('admin.home_content.index'))->assertForbidden();
        $this->get(route('admin.home_faqs.index'))->assertForbidden();
    }
}
