<?php

namespace App\Modules\PriceBoard\Tests;

use App\Modules\MarketPrices\Models\MarketPrice;
use App\Modules\PriceBoard\Support\BoardSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** M29.02 The pages without an account, and the admin's settings. Added by hand (batch 25). */
class SitePricesTest extends TestCase
{
    use PriceBoardSetup;
    use RefreshDatabase;

    private function out(): void
    {
        auth()->guard('web')->logout();
        $this->freshAccess();
    }

    public function test_everybody_sees_prices_by_district_without_an_account(): void
    {
        $this->user->forceFill(['mobile' => '01711998877'])->save();
        $this->price($this->savar, $this->rice, '2026-12-21', 1200, 1300);
        $this->price($this->savar, $this->rice, '2026-12-14', 1200);
        MarketPrice::query()->update(['user_id' => $this->user->getKey()]);
        $this->out();

        $this->get('/market_prices?district=dhaka')->assertOk()->assertSee('<title>আজকের বাজার দর: ঢাকা', false)->assertSee('<meta name="description" content="ঢাকা এলাকার', false)
            ->assertSee('ধান')->assertSee('২ দিন আগের')->assertSee('৳১,২০০')->assertSee('ঢাকা জেলা')->assertSee('৳৫০ (৪.২%) বেশি')->assertSee('কেনাবেচার প্রস্তাব নয়')
            ->assertDontSee('01711998877')->assertDontSee($this->user->name);
        $this->get('/market_prices/rice?district=dhaka&unit=kg')->assertOk()->assertSee('ধান-এর আজকের বাজার দর: ঢাকা')->assertSee('<svg viewBox', false)->assertSee('প্রতি কেজি')->assertSee('৳৩২.৫০')->assertSee('সাভার হাট')->assertDontSee($this->user->name);
        $this->get('/market_prices?district=nowhere')->assertOk()->assertSee('সারা দেশ');
        $this->get('/market_prices/nothing')->assertNotFound();
        $this->get('/')->assertOk()->assertSee(route('site.market_prices'));
    }

    public function test_nothing_to_show_says_how_a_price_can_be_told(): void
    {
        $this->out();
        $this->get('/market_prices?district=all')->assertOk()->assertSee('কোনো দাম এখনও জানানো হয়নি')->assertSee('ফ্রি অ্যাকাউন্ট');
        $this->get('/market_prices/rice')->assertOk()->assertSee('গত কিছুদিনে এর দাম কেউ জানায়নি');
    }

    public function test_the_second_visitor_does_not_ask_the_price_tables(): void
    {
        $this->price($this->savar, $this->rice, '2026-12-21', 1200);
        $this->out();
        $this->get('/market_prices/rice?district=dhaka')->assertOk();
        $this->get('/market_prices?district=dhaka')->assertOk();
        DB::enableQueryLog();
        $this->get('/market_prices?district=dhaka&unit=kg')->assertOk()->assertSee('৳৩০');
        $this->get('/market_prices/rice?district=dhaka')->assertOk()->assertSee('৳১,২০০');
        $this->assertSame([], array_values(array_filter(array_column(DB::getQueryLog(), 'query'), fn (string $q) => str_contains($q, 'market_prices" as') || str_contains($q, 'from "price_subjects'))));
    }

    public function test_english(): void
    {
        $this->price($this->savar, $this->rice, '2026-12-21', 1200, 1300);
        $this->out();

        foreach (['/market_prices?district=dhaka', '/market_prices/rice?district=dhaka&days=90'] as $url) {
            $html = $this->english()->get($url)->assertOk()->assertSee('Paddy')->getContent();
            $this->assertAllWords($html);
            $this->assertStringNotContainsString('ধান', $html);
        }
    }

    public function test_the_admin_sets_the_rules_and_can_close_the_pages(): void
    {
        $this->signInAdmin(['operations']);
        $this->get('/admin/price_board')->assertOk()->assertSee('অ্যাকাউন্ট ছাড়া সবাই');
        $values = array_intersect_key(BoardSettings::DEFAULTS, BoardSettings::RANGES);
        $this->put('/admin/price_board', ['news_on' => 1, 'news_hour' => '২০', 'percent_start' => '৫'] + $values)->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame([0, 1, 20, 5], array_map(BoardSettings::get(...), ['public_on', 'news_on', 'news_hour', 'percent_start']));
        $this->assertDatabaseHas('audit_logs', ['event' => 'platform.price_board.settings.updated']);
        $this->put('/admin/price_board', ['news_hour' => 23] + $values)->assertSessionHasErrors('news_hour');
        $this->get('/market_prices')->assertNotFound();
        $this->get('/')->assertOk();
        $html = $this->english()->get('/admin/price_board')->assertOk()->getContent();
        $this->assertAllWords($html);

        $this->signInAdmin(['support']);
        $this->put('/admin/price_board', $values)->assertForbidden();
    }
}
