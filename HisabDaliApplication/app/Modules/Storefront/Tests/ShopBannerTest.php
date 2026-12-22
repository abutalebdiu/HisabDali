<?php

namespace App\Modules\Storefront\Tests;

use App\Models\AuditLog;
use App\Models\ProductCategory;
use App\Modules\Storefront\Models\ShopBanner;
use App\Modules\Storefront\Support\Banners;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** M16.01 The banners of the shop: picture, links inside the website only, the days they run and who may change them. Added by hand (batch 12). */
class ShopBannerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        Storage::fake('local');
        $this->signInAdmin();
    }

    private function form(array $over = []): array
    {
        return array_replace([
            'title_bn' => 'শীতের সবজি', 'title_en' => 'Winter vegetables', 'text_bn' => 'ক্ষেত থেকে', 'text_en' => 'From the field',
            'link_type' => 'none', 'starts_on' => now('Asia/Dhaka')->toDateString(), 'ends_on' => '', 'sort' => '১০', 'is_active' => '1',
        ], $over);
    }

    public function test_a_banner_with_a_picture_shows_on_the_shop_and_leaves_with_it(): void
    {
        $this->post(route('admin.shop_banners.store'), $this->form(['picture' => UploadedFile::fake()->image('b.png', 3000, 1000)]))->assertSessionHasNoErrors();
        $banner = ShopBanner::query()->firstOrFail();
        $size = getimagesizefromstring(Banners::disk()->get($banner->picture_path));
        $this->assertSame([1600, 'image/jpeg'], [$size[0], $size['mime']]);
        $this->assertTrue(AuditLog::query()->where('event', 'admin.shop_front.banner_created')->exists());

        $this->get(route('shop.index'))->assertOk()->assertSee('শীতের সবজি')->assertSee('ক্ষেত থেকে')->assertSee(route('shop.banner_picture', $banner));
        $this->withSession(['locale' => 'en'])->get(route('shop.index'))->assertSee('Winter vegetables');
        $this->get(route('shop.banner_picture', $banner))->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');

        // Another picture: the old file goes.
        $old = $banner->picture_path;
        $this->put(route('admin.shop_banners.update', $banner), $this->form(['picture' => UploadedFile::fake()->image('c.jpg', 800, 300)]))->assertSessionHasNoErrors();
        $this->assertFalse(Banners::disk()->exists($old));
        $this->get(route('admin.shop_banners.show', $banner))->assertOk();
        $this->get(route('admin.shop_banners.picture', $banner))->assertOk();

        $this->put(route('admin.shop_banners.update', $banner), $this->form(['is_active' => '0']))->assertSessionHasNoErrors();
        $this->get(route('shop.index'))->assertDontSee('শীতের সবজি');
        $this->get(route('shop.banner_picture', $banner))->assertNotFound();
        $this->get(route('admin.shop_banners.picture', $banner))->assertOk();

        $path = $banner->refresh()->picture_path;
        $this->delete(route('admin.shop_banners.destroy', $banner))->assertRedirect(route('admin.shop_banners.index'));
        $this->assertFalse(Banners::disk()->exists($path));
    }

    public function test_only_the_ones_whose_days_include_today_run_in_order(): void
    {
        // 01:30 at night in Dhaka is still the day before in UTC.
        Carbon::setTestNow(Carbon::parse('2026-12-24 19:30:00', 'UTC'));
        $make = fn (string $title, string $from, ?string $to, int $sort, bool $on = true) => Banners::save(null, ['title_bn' => $title, 'title_en' => $title, 'link_type' => 'none', 'starts_on' => $from, 'ends_on' => $to, 'sort' => $sort, 'is_active' => $on], null);
        $make('B', '2026-12-25', '2026-12-25', 20);
        $make('A', '2026-12-01', null, 10);
        $make('waiting', '2026-12-26', null, 1);
        $make('over', '2026-12-01', '2026-12-24', 1);
        $make('off', '2026-12-01', null, 1, false);

        $this->assertSame(['A', 'B'], Banners::running()->pluck('title_bn')->all());
        $this->assertSame(['running', 'running', 'waiting', 'over', 'off'], ShopBanner::query()->orderBy('created_at')->orderBy('id')->get()->map->state()->all());
        config(['hisabdali.storefront.home_banners' => 1]);
        $this->assertSame(['A'], Banners::running()->pluck('title_bn')->all());
    }

    public function test_a_click_goes_only_inside_the_website(): void
    {
        $category = ProductCategory::create(['key' => 'fish_meat', 'name_bn' => 'মাছ ও মাংস', 'name_en' => 'Fish and meat', 'sections' => ['shop']]);
        $save = fn (array $over) => $this->post(route('admin.shop_banners.store'), $this->form($over));

        $save(['link_type' => 'category'])->assertSessionHasErrors('category_id');
        $save(['link_type' => 'page', 'page' => 'https://example.com'])->assertSessionHasErrors('page');
        $save(['link_type' => 'product'])->assertSessionHasErrors('product_slug');
        foreach (['https://example.com/shop/products/miniket-rice', '//example.com/shop/products/miniket-rice', 'javascript:alert(1)', '/panel', 'no-such-product'] as $bad) {
            $save(['link_type' => 'product', 'product_slug' => $bad])->assertSessionHasErrors('product_slug');
        }
        $save(['ends_on' => '2020-01-01'])->assertSessionHasErrors('ends_on');
        $save(['picture' => UploadedFile::fake()->create('x.svg', 10, 'image/svg+xml')])->assertSessionHasErrors('picture');
        $this->assertSame(0, ShopBanner::query()->count());

        $save(['title_bn' => 'মাছের ব্যানার', 'link_type' => 'category', 'category_id' => (string) $category->id, 'page' => 'help'])->assertSessionHasNoErrors();
        $save(['title_bn' => 'চালের ব্যানার', 'link_type' => 'product', 'product_slug' => url('/shop/products/miniket-rice').'?x=1'])->assertSessionHasNoErrors();
        $save(['title_bn' => 'বিক্রির ব্যানার', 'link_type' => 'page', 'page' => 'sell'])->assertSessionHasNoErrors();

        $banners = ShopBanner::query()->get()->keyBy('title_bn');
        $this->assertNull($banners['মাছের ব্যানার']->page);
        $this->assertSame(route('shop.products', ['category' => 'fish-meat']), Banners::link($banners['মাছের ব্যানার']));
        $this->assertSame(route('shop.show', 'miniket-rice'), Banners::link($banners['চালের ব্যানার']));
        $this->assertSame(route('site.sell'), Banners::link($banners['বিক্রির ব্যানার']));

        // The product is gone: the banner stays, but leads nowhere.
        config(['hisabdali.storefront.sample_products' => false]);
        $this->assertNull(Banners::link($banners['চালের ব্যানার']));
        $this->get(route('admin.shop_banners.show', $banners['চালের ব্যানার']))->assertOk()->assertSee(__('shop_banners.target_gone'));
    }

    public function test_only_admins_with_the_right_may_change_banners(): void
    {
        $banner = Banners::save(null, ['title_bn' => 'ক', 'title_en' => 'A', 'link_type' => 'none', 'starts_on' => '2026-12-01', 'sort' => 1, 'is_active' => true], null);

        $this->signInAdmin(['operations']);
        $this->get(route('admin.shop_banners.index'))->assertOk();
        $this->get(route('admin.shop_banners.create'))->assertForbidden();
        $this->put(route('admin.shop_banners.update', $banner), $this->form())->assertForbidden();
        $this->delete(route('admin.shop_banners.destroy', $banner))->assertForbidden();

        $this->signInAdmin(['content']);
        $this->put(route('admin.shop_banners.update', $banner), $this->form())->assertSessionHasNoErrors();

        $this->signInAdmin(['finance']);
        $this->get(route('admin.shop_banners.index'))->assertForbidden();
    }
}
