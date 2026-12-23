<?php

namespace App\Modules\PriceBoard\Tests;

use App\Models\Role;
use App\Models\Unit;
use App\Modules\Harvests\Models\Harvest;
use App\Modules\Harvests\Support\HarvestService;
use App\Modules\Ledger\Support\BusinessBooks;
use App\Modules\Ledger\Support\Posting;
use App\Modules\MarketPrices\Support\PriceBook;
use App\Modules\PriceBoard\Support\Board;
use App\Modules\PriceBoard\Support\Chart;
use App\Modules\PriceBoard\Support\Place;
use App\Modules\Stock\Support\Stores;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** M29.02 The board, one thing with its trend, and the own crop in store. Added by hand (batch 25). */
class BoardPagesTest extends TestCase
{
    use PriceBoardSetup;
    use RefreshDatabase;

    public function test_a_board_without_any_price_says_so_and_how_to_tell_one(): void
    {
        $this->get('/panel/market_prices')->assertOk()->assertSee('এখনও কোনো দাম জানানো হয়নি')->assertSee(route('panel.price_reports.create'));
        $this->get(route('panel.market_prices.show', $this->rice))->assertOk()->assertSee('গত কিছুদিনে এর দাম কেউ জানায়নি');
    }

    public function test_own_crops_come_first_with_the_price_of_the_own_upazila_and_how_it_moved(): void
    {
        $this->subject('onion', 'পেঁয়াজ', 'Onion', 'kg');
        $this->price($this->savar, $this->rice, '2026-12-22', 1200, 1260);
        $this->price($this->savar, $this->rice, '2026-12-15', 1150);
        $this->price($this->dhamrai, $this->rice, '2026-12-23', 1500);
        $this->price($this->savar, $this->potato, '2026-12-23', 20);
        $this->cycle('rice');

        $page = $this->get('/panel/market_prices')->assertOk()->assertSee('আপনার ফসল ও বেছে রাখা')
            ->assertSeeInOrder(['আপনার ফসল ও বেছে রাখা', 'ধান', 'গতকালের', '৳১,২০০', '৳১,২৬০', 'সাভার উপজেলা', 'যাচাই করা', 'এক সপ্তাহ আগের চেয়ে', '৳৮০ (৭%) বেশি', 'অন্য সব', 'আলু', 'আজকের', '৳২০', 'পেঁয়াজ']);
        $page->assertDontSee('৳১,৫০০');
        // Shown for a kg: 1,200 / 40.
        $this->get('/panel/market_prices?unit=kg')->assertOk()->assertSee('৳৩০')->assertSee('৳৩১.৫০');
        // Another district: no market there but one in the same division.
        $this->price($this->gazipur, $this->rice, '2026-12-20', 1100);
        $this->get('/panel/market_prices?district=gazipur')->assertOk()->assertSee('গাজীপুর জেলা')->assertSee('৳১,১০০')->assertSee('৩ দিন আগের')->assertSee('নিজের এলাকায় ফিরুন');
    }

    public function test_the_board_asks_the_database_the_same_few_questions_for_many_things(): void
    {
        $count = function (): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            Board::rows(PriceBook::subjects(), Place::of($this->business));
            DB::disableQueryLog();

            return count(DB::getQueryLog());
        };
        $this->price($this->savar, $this->rice, '2026-12-22', 1200);
        $few = $count();

        foreach (range(1, 12) as $n) {
            $s = $this->subject('thing_'.$n, 'জিনিস '.$n, 'Thing '.$n, 'kg');
            $this->price($this->savar, $s, '2026-12-22', 20 + $n);
            $this->price($this->savar, $s, '2026-12-15', 19 + $n);
        }

        $this->assertLessThanOrEqual($few, $count());
    }

    public function test_one_thing_with_its_markets_the_picture_and_the_months(): void
    {
        $this->price($this->savar, $this->rice, '2025-11-10', 1000);
        $this->price($this->savar, $this->rice, '2026-11-10', 1100);
        $this->price($this->savar, $this->rice, '2026-12-01', 1150);
        $this->price($this->savar, $this->rice, '2026-12-20', 1200, 1240);
        $this->price($this->savar, $this->rice, '2026-12-23', 1240);
        $this->price($this->dhamrai, $this->rice, '2026-12-22', 1300);
        $this->price($this->gazipur, $this->rice, '2026-12-21', 1400);

        $html = $this->get(route('panel.market_prices.show', $this->rice))->assertOk()
            ->assertSee('প্রতি মণ ৳১,২৪০')->assertSee('<svg viewBox="0 0 360 200"', false)->assertSee('দিন ধরে দাম')
            ->assertSee('মাস ধরে: গত বছর আর এ বছর')->assertSeeInOrder(['নভেম্বর', '৳১,০০০', '৳১,১০০'])
            ->assertSeeInOrder(['কোন হাটে কত', 'সাভার উপজেলা', 'সাভার হাট', 'ঢাকা জেলা', 'ধামরাই বাজার', 'ঢাকা বিভাগ', 'কাপাসিয়া আড়ত'])->getContent();
        // Three days of 30, one of them alone: one line between the two that lie close together.
        $this->assertSame(1, substr_count($html, '<polyline'));
        $this->assertSame(3, substr_count($html, 'r="3"'));

        // The trend of one market, by its own address.
        $this->get(route('panel.market_prices.show', ['subject' => $this->rice, 'market' => $this->dhamrai->getKey(), 'days' => 90]))->assertOk()->assertSee('ধামরাই বাজার, ধামরাই, ঢাকা')->assertSee('আবার পুরো এলাকা দেখুন');
        // Another kind nobody told.
        $this->get(route('panel.market_prices.show', ['subject' => $this->rice, 'kind' => 'retail']))->assertOk()->assertSee('গত কিছুদিনে এর দাম কেউ জানায়নি');
        // Nonsense in the address changes nothing; a thing off the list is not there.
        $this->get(route('panel.market_prices.show', ['subject' => $this->rice, 'days' => 'x', 'market' => 'x', 'unit' => 'ton', 'district' => 'nowhere']))->assertOk();
        $this->rice->update(['is_active' => false]);
        $this->get(route('panel.market_prices.show', $this->rice))->assertNotFound();
    }

    public function test_the_picture_leaves_days_without_a_price_open(): void
    {
        $day = fn (string $day, int $taka) => ['day' => $day, 'low' => $taka * 100000, 'high' => $taka * 100000 + 200000, 'middle' => $taka * 100000 + 100000];
        $chart = Chart::of([$day('2026-12-01', 20), $day('2026-12-05', 22), $day('2026-12-20', 25), $day('2026-12-23', 24)], '2026-11-24', '2026-12-23', 'kg', 8);
        $this->assertCount(2, $chart['lines']);
        $this->assertCount(4, $chart['points']);
        $this->assertLessThan($chart['points'][0]['y'], $chart['points'][2]['y']);
        $this->assertSame(350.0, $chart['points'][3]['x']);

        // One price only, and all the same.
        $one = Chart::of([['day' => '2026-12-23', 'low' => 2000000, 'high' => 2000000, 'middle' => 2000000]], '2026-11-24', '2026-12-23', 'kg', 8);
        $this->assertSame([], $one['lines']);
        $this->assertTrue($one['points'][0]['dot']);
        // Very many days: no dots on the line, but one for the day that stands alone.
        $many = array_map(fn (int $n) => $day(date('Y-m-d', strtotime('2026-01-01 +'.$n.' days')), 20 + $n % 3), range(0, 69));
        $dots = array_column(Chart::of([...$many, $day('2026-12-01', 30)], '2026-01-01', '2026-12-23', 'kg', 8)['points'], 'dot');
        $this->assertSame([70], array_keys(array_filter($dots)));
        $this->assertNull(Chart::of([], '2026-11-24', '2026-12-23', 'kg', 8));
    }

    public function test_the_own_crop_in_store_at_the_price_now_beside_its_cost(): void
    {
        BusinessBooks::setUp($this->business);
        $cycle = $this->cycle('rice');
        Posting::post($this->business, now()->subMonth()->toDateString(), ['5110' => ['debit' => 1200000], '1010' => ['credit' => 1200000]], ['type' => 'test_cost', 'id' => $cycle->id], dimensions: ['operation_id' => $cycle->id]);
        $put = fn (array $data) => HarvestService::create($this->business, $data + ['operation_id' => $cycle->id, 'unit_id' => Unit::where('key', 'kg')->value('id'), 'store_id' => Stores::ensureDefault($this->business)->id, 'harvested_on' => now()->toDateString()], userId: $this->user->id);
        $put(['line_role' => Harvest::MAIN, 'qty' => '600']);
        $put(['line_role' => Harvest::BY_PRODUCT, 'item_name' => 'খড়', 'qty' => '900']);

        $this->get('/panel/market_prices/held')->assertOk()->assertSee('গত কিছুদিনে এর দাম কেউ জানায়নি')->assertDontSee('খড়');
        $this->price($this->savar, $this->rice, '2026-12-23', 1200, 1300);
        // 600 kg = 15 maund at 1,250; cost 12,000 taka / 15 maund.
        $this->get('/panel/market_prices/held')->assertOk()->assertSee('৳১৮,৭৫০')->assertSee('প্রতি মণ ৳১,২৫০')->assertSee('আপনার নিজের খরচ পড়েছে প্রতি মণ ৳৮০০')->assertDontSee('খড়');
        $this->get('/panel/market_prices')->assertOk()->assertSee('আমার জমা ফসলের দাম');

        // Without the right to the books the cost stays away, without the right to the stock the page.
        $this->signInStaff($this->business, 'data_entry');
        $this->takeRight('core.ledger.ledger.view');
        $this->get('/panel/market_prices/held')->assertOk()->assertSee('৳১৮,৭৫০')->assertDontSee('আপনার নিজের খরচ');
        $this->takeRight('core.inventory.stock.view');
        $this->get('/panel/market_prices/held')->assertForbidden();
        $this->get('/panel/market_prices')->assertOk()->assertDontSee('আমার জমা ফসলের দাম');
    }

    private function takeRight(string $key): void
    {
        $role = Role::withoutGlobalScope('business')->where('business_id', $this->business->getKey())->where('key', 'data_entry')->sole();
        DB::table('role_permissions')->where('role_id', $role->getKey())->where('permission', $key)->delete();
        $this->freshAccess();
    }

    public function test_english_pages_have_all_their_words(): void
    {
        $this->price($this->savar, $this->rice, '2026-12-23', 1200, 1300);
        $this->price($this->savar, $this->rice, '2026-12-16', 1200);
        $this->price($this->savar, $this->rice, '2025-12-16', 1200);

        foreach (['/panel/market_prices', '/panel/market_prices/held', '/panel/market_prices/watches', '/panel/market_prices/'.$this->rice->getKey()] as $url) {
            $html = $this->english()->get($url)->assertOk()->getContent();
            $this->assertAllWords($html);
            // Only the name of the language switch stays Bangla in the part of this page.
            $this->assertStringNotContainsString('ধান', $html);
        }

        $this->english()->get('/panel/market_prices')->assertSee('Paddy')->assertSee('Savar upazila')->assertSee('৳50 (4.2%) more');
    }

    public function test_excel_csv_and_print(): void
    {
        $this->price($this->savar, $this->rice, '2026-12-23', 1200, 1255);
        $csv = $this->get('/panel/market_prices?export=csv')->assertOk()->getContent();
        $this->assertStringContainsString('ধান', $csv);
        $this->assertStringContainsString('1200,1255,1227.50', $csv);
        $this->assertStringContainsString('23-12-2026', $csv);
        $this->get('/panel/market_prices?export=pdf')->assertOk()->assertSee('বাজার দর')->assertSee('কেনাবেচার প্রস্তাব নয়');
        $this->get('/panel/market_prices?export=xlsx')->assertOk();
        $trend = $this->get(route('panel.market_prices.show', ['subject' => $this->rice, 'export' => 'csv', 'unit' => 'kg']))->assertOk()->getContent();
        $this->assertStringContainsString('30,31.38', $trend);
    }

    public function test_rights_and_the_switch_of_the_module(): void
    {
        $this->signInStaff($this->business, 'data_entry');
        $this->get('/panel/market_prices')->assertOk()->assertDontSee(route('panel.market_prices.watches'));
        $this->get('/panel/market_prices/watches')->assertForbidden();
        $this->post(route('panel.market_prices.watch', $this->rice), ['percent' => 10, 'unit' => 'kg'])->assertForbidden();

        $this->signInOwner('retail');
        $this->assertNotSame(200, $this->get('/panel/market_prices')->getStatusCode());
    }
}
