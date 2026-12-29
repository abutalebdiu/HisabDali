<?php

namespace App\Modules\VetVaccines\Tests;

use App\Models\Voucher;
use App\Modules\ExpiryWatch\Support\ExpiredSaleException;
use App\Modules\ExpiryWatch\Support\SaleStops;
use App\Modules\Licences\Support\LicenceList;
use App\Modules\Lots\Support\StockAlerts;
use App\Modules\Notifications\Models\Notification;
use App\Modules\Sales\Support\SalesForms;
use App\Modules\Sales\Support\SalesService;
use App\Modules\VetVisits\Support\VisitBills;
use App\Modules\VetVisits\Support\Visits;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M78.04 The goods, the watch on expiry and the papers of a feed shop serve a vet clinic; credit to farmers and dues to companies stay shut; medicine out of date is sold on no way. Added by hand (batch 45). */
class ClinicGoodsTest extends TestCase
{
    use RefreshDatabase;
    use VetSetup;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpClinic();
    }

    /** @param array<string, mixed> $more */
    private function sale(string $itemId, array $more = []): Voucher
    {
        $unit = (string) DB::table('items')->where('id', $itemId)->value('base_unit_id');

        return SalesService::createSale($this->clinic, ['voucher_date' => '2027-01-20', 'items' => [['item_id' => $itemId, 'unit_id' => $unit, 'qty' => '1', 'rate' => '100', 'stock_location_id' => SalesForms::defaultStore($this->clinic)]], 'payments' => [['account_id' => DB::table('accounts')->where('business_id', $this->clinic->id)->where('code', '1010')->value('id'), 'amount' => '100']]] + $more, $this->by)[0];
    }

    public function test_pages_in_the_words_of_a_clinic(): void
    {
        $page = $this->get('/panel/feed_goods')->assertOk()->assertSee('ওষুধ ও টিকা')->assertDontSee('ফিড ও ওষুধ')->assertDontSee('খামারির বাকি')->assertDontSee('কোম্পানির হিসাব');
        $this->assertStringNotContainsString('feed_goods.clinic', (string) $page->getContent());
        $good = $this->good();
        $over = $this->good('পুরোনো ওষুধ', 'medicine', '2027-01-10', lot: 'P1');
        $this->get('/panel/feed_goods/'.$good->item_id)->assertOk()->assertSee('ক্লিনিকে আছে')->assertDontSee('দোকানে');
        $this->get('/panel/feed_goods/lots')->assertOk()->assertSee('লট P1');
        $this->get('/panel/expiry_watch')->assertOk()->assertSee('পুরোনো ওষুধ');
        $this->get('/panel/licences')->assertOk()->assertSee('ড্রাগ লাইসেন্স')->assertSee('ধারা ২, ১৪, ১৫')->assertDontSee('পশুখাদ্য');
        $this->assertSame(['clinic'], LicenceList::parts($this->clinic));
        // A new one starts as a medicine.
        $this->assertMatchesRegularExpression('/value="medicine"[^>]*checked/', (string) $this->get('/panel/feed_goods/create')->assertOk()->getContent());

        foreach (['farmer_credits', 'company_dues'] as $shut) {
            $this->get('/panel/'.$shut)->assertRedirect();
        }
        foreach (['feed_goods', 'feed_goods/create', 'feed_goods/lots', 'feed_goods/'.$over->item_id, 'expiry_watch', 'expiry_watch/days', 'licences'] as $url) {
            $html = (string) $this->withSession(['locale' => 'en'])->get('/panel/'.$url)->assertOk()->getContent();
            $this->assertStringNotContainsString('in the shop', $html);
            $this->assertStringNotContainsString('In the shop', $html);
        }
        foreach (['feed_goods', 'feed_goods/lots', 'expiry_watch'] as $url) {
            $this->get('/panel/'.$url.'?export=xlsx')->assertOk();
        }
    }

    public function test_out_of_date_is_sold_on_no_way(): void
    {
        $old = $this->good('পুরোনো ওষুধ', 'medicine', '2027-01-10', lot: 'P1');
        $feed = $this->good('ফিড', 'feed', '2027-01-10', lot: 'F1');
        $item = (string) $old->item_id;
        $this->assertSame([SaleStops::NEVER, SaleStops::ASK], [SaleStops::rule($this->clinic, $item), SaleStops::rule($this->clinic, (string) $feed->item_id)]);
        $cow = $this->animal();
        $visit = Visits::save($this->clinic, null, ['form_key' => (string) Str::uuid(), 'day' => '2027-01-20', 'place' => 'clinic', 'animals' => [(string) $cow->id]], $this->by);
        $lot = (string) DB::table('lots')->where('item_id', $item)->value('id');
        $ways = [
            fn () => $this->sale($item), fn () => $this->sale($item, ['expired_note' => 'জেনে কিনছেন']),
            fn () => VisitBills::write($visit, ['form_key' => (string) Str::uuid(), 'goods' => [['item_id' => $item, 'qty' => '1', 'paisa' => 10000]], 'pay' => 'now'], $this->by),
            fn () => VisitBills::write($visit, ['form_key' => (string) Str::uuid(), 'goods' => [['item_id' => $item, 'qty' => '1', 'paisa' => 10000, 'lot_id' => $lot]], 'pay' => 'due'], $this->by),
        ];

        foreach ($ways as $i => $way) {
            try {
                $way();
                $this->fail('Sold out of date: '.$i);
            } catch (ExpiredSaleException $e) {
                $this->assertStringContainsString('ক্লিনিকে', $e->userMessage());
            }
        }

        $this->assertSame(0, DB::table('vouchers')->where('voucher_type', 'sale')->count());
        // Feed: only knowingly, as in a shop.
        $this->assertInstanceOf(Voucher::class, $this->sale((string) $feed->item_id, ['expired_note' => 'জেনে কিনছেন']));
    }

    public function test_the_clinic_hears_of_a_lot_that_ends(): void
    {
        $this->good('ওষুধ ক', 'medicine', '2027-02-10', lot: 'A');
        $this->good('ওষুধ খ', 'vaccine', '2027-02-12', lot: 'B');
        StockAlerts::runFor($this->clinic);
        $this->assertSame(1, Notification::query()->where('type', 'feed_shop.expiry')->where('channel', 'in_app')->count());
    }
}
