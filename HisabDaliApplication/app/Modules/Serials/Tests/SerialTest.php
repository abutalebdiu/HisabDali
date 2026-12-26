<?php

namespace App\Modules\Serials\Tests;

use App\Models\AuditLog;
use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\Items\Models\Item;
use App\Modules\Ledger\Support\Posting;
use App\Modules\Notifications\Models\Notification;
use App\Modules\PhoneGoods\Support\PhoneBook;
use App\Modules\Purchases\Support\PurchaseBook;
use App\Modules\Sales\Support\SalesService;
use App\Modules\Serials\Models\SerialUnit;
use App\Modules\Serials\Support\Missing;
use App\Modules\Serials\Support\SerialBook;
use App\Modules\Serials\Support\Serials;
use App\Modules\Serials\Support\SerialText;
use App\Modules\Serials\Support\StockCount;
use App\Modules\Stock\Models\StockEntry;
use App\Modules\Stock\Support\Adjustments;
use App\Modules\Stock\Support\StockService;
use App\Modules\Vouchers\Support\VoucherException;
use App\Modules\Vouchers\Support\Vouchers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** M63.01 Goods by IMEI or serial through the vouchers: in, out, back, undone. Added by hand (batch 38). */
class SerialTest extends TestCase
{
    use PhoneSetup;
    use RefreshDatabase;

    private function refused(string $code, callable $do): void
    {
        try {
            $do();
        } catch (VoucherException $e) {
            $this->assertSame('serial_'.$code, $e->codeKey, $e->getMessage());
            $this->assertStringNotContainsString('serials.errors', $e->getMessage());

            return;
        }

        $this->fail("Not refused: {$code}");
    }

    public function test_a_number_is_cleaned_and_looked_at(): void
    {
        $this->assertSame('490154203237518', Serials::clean(' ৪৯-০১৫৪২০ ৩২৩৭৫১/৮ '));
        $this->assertSame('SN12AB', Serials::clean('sn-12 ab'));
        $this->assertNull(Serials::clean(' - '));
        $this->assertTrue(Serials::imeiOk('490154203237518'));
        $this->assertFalse(Serials::imeiOk('490154203237519'));
        $this->assertFalse(Serials::imeiOk('49015420323751'));
        $this->assertTrue(Serials::imeiOk(self::imei(7)));
        $this->assertSame([['490154203237518'], ['AB12', 'CD34']], SerialText::lines("49 015420 323751 8\r\n\nab12, cd34"));
    }

    public function test_numbers_come_in_with_a_purchase_and_never_more_than_were_bought(): void
    {
        $good = $this->phone();
        $purchase = $this->buy($good, 3);
        $this->assertSame(3, Missing::ofPurchase($purchase)[$good->item_id]['missing']);
        $units = $this->numbers($good, $purchase, 1, 2);
        $this->assertSame([SerialUnit::IN_STOCK, SerialUnit::IN_STOCK], $units->pluck('state')->all());
        $this->assertSame(1, Missing::ofPurchase($purchase)[$good->item_id]['missing']);
        $this->refused('more_than_bought', fn () => $this->numbers($good, $purchase, 3, 2));
        $this->refused('there_already', fn () => $this->numbers($good, $purchase, 2, 1));
        $this->refused('imei_digit', fn () => Serials::add($this->business, $good->item, [['number' => '490154203237519']], $purchase, (string) $this->user->id));
        $this->refused('imei', fn () => Serials::add($this->business, $good->item, [['number' => '12345']], $purchase, (string) $this->user->id));
        Serials::add($this->business, $good->item, [['number' => '490154203237519', 'anyway' => true]], $purchase, (string) $this->user->id);
        $this->assertSame(0, Missing::ofPurchase($purchase)[$good->item_id]['missing']);
        $this->assertSame([], StockCount::purchases($this->business));
        $this->assertSame((string) $units[0]->id, (string) Serials::find($this->business, '০০ ০০০০০০-০০০০০১'.substr(self::imei(1), 14))->id);
        $this->assertStringNotContainsString(self::imei(1), (string) AuditLog::query()->where('event', 'commerce.phone_shop.serial.created')->first()?->toJson());
    }

    public function test_a_sale_takes_the_named_pieces_and_a_wrong_one_refuses_it(): void
    {
        $good = $this->phone();
        [$a, $b] = $this->numbers($good, $this->buy($good, 2), 1, 2)->all();
        $other = $this->phone('অন্য ফোন', ['model' => 'বি২']);
        [$c] = $this->numbers($other, $this->buy($other, 1), 50, 1)->all();
        $this->refused('not_in_stock', fn () => $this->sell($good, 1, [(string) $c->id]));
        $this->refused('too_many', fn () => $this->sell($good, 1, [(string) $a->id, (string) $b->id]));
        $this->assertSame(0, Voucher::query()->where('voucher_type', 'sale')->count());

        $sale = $this->sell($good, 1, [(string) $a->id]);
        $this->assertSame(SerialUnit::SOLD, $this->state($a));
        $this->assertSame([(string) $a->id], Serials::ofSale($sale)->modelKeys());
        $this->refused('not_in_stock', fn () => $this->sell($good, 1, [(string) $a->id]));
        // The purchase cannot go while one of its phones is sold.
        $this->refused('went_on', fn () => PurchaseBook::reverse($a->purchase, 'ভুল করে লেখা হয়েছিল', (string) $this->user->id));

        // Taken back on the common page: the phone is here again.
        SalesService::reverseSale($sale, 'ক্রেতা নেননি, ভুল বিল', (string) $this->user->id);
        $this->assertSame(SerialUnit::IN_STOCK, $this->state($a));
        $this->assertNull($a->sale_voucher_id);
        PurchaseBook::reverse($a->purchase, 'ভুল করে লেখা হয়েছিল', (string) $this->user->id);
        $this->assertSame(SerialUnit::DROPPED, $this->state($a));
        $this->assertNull(Serials::find($this->business, $a->number));
        // The number is free for a piece written anew.
        $this->numbers($good, $this->buy($good, 1), 1, 1);
    }

    public function test_a_corrected_purchase_keeps_its_numbers(): void
    {
        $good = $this->phone();
        $old = $this->buy($good, 2);
        $units = $this->numbers($good, $old, 1, 2);
        $line = $old->lines()->where('line_kind', 'item')->first();
        $new = Vouchers::correct($old, 'দাম ভুল লেখা হয়েছিল', ['voucher_date' => '2026-12-10', 'party_id' => $old->party_id], [['line_kind' => 'item', 'item_id' => $line->item_id, 'stock_location_id' => $line->stock_location_id, 'description' => $line->description, 'qty' => '2', 'unit_id' => $line->unit_id, 'factor' => $line->factor, 'qty_base' => '2', 'rate_paisa' => 950000]], (string) $this->user->id);
        $this->assertSame([SerialUnit::IN_STOCK, SerialUnit::IN_STOCK], $units->map(fn ($u) => $this->state($u))->all());
        $this->assertSame((string) $new->id, (string) $units[0]->purchase_voucher_id);
        $this->assertSame(0, Missing::ofPurchase($new)[$good->item_id]['missing']);
    }

    public function test_a_price_put_right_on_the_page_of_the_purchase_keeps_the_numbers(): void
    {
        $good = $this->phone();
        $old = $this->buy($good, 3);
        [$sold, $here, $third] = $this->numbers($good, $old, 1, 3)->all();
        $sale = $this->sell($good, 1, [(string) $sold->id]);
        $line = $old->lines()->where('line_kind', 'item')->first();
        $right = fn (Voucher $paper, string $qty, string $rate) => PurchaseBook::correct($this->business, $paper, ['voucher_date' => '2026-12-10', 'party_id' => $old->party_id, 'pay_mode' => 'none', 'lines' => [['item_id' => (string) $line->item_id, 'unit_id' => (string) $line->unit_id, 'qty' => $qty, 'rate' => $rate]]], 'দাম ভুল লেখা হয়েছিল', (string) $this->user->id)[1];
        $new = $right($old, '3', '9500');
        $this->assertSame([SerialUnit::SOLD, SerialUnit::IN_STOCK, SerialUnit::IN_STOCK], array_map(fn ($u) => $this->state($u), [$sold, $here, $third]));
        $this->assertSame([(string) $new->id], array_values(array_unique(array_map(fn ($u) => (string) $u->purchase_voucher_id, [$sold, $here, $third]))));
        $this->assertSame([(string) $sold->id], Serials::ofSale($sale)->modelKeys());
        $this->assertSame(0, Missing::ofPurchase($new)[$good->item_id]['missing']);
        // One less than was written: a piece that stands in the shop has no paper any more, never the sold one.
        $less = $right($new, '2', '9500');
        $this->assertSame([SerialUnit::SOLD, SerialUnit::IN_STOCK, SerialUnit::DROPPED], array_map(fn ($u) => $this->state($u), [$sold, $here, $third]));
        // And the corrected paper is taken back like any other.
        SalesService::reverseSale($sale, 'ক্রেতা নেননি, ভুল বিল', (string) $this->user->id);
        PurchaseBook::reverse($less, 'ভুল করে লেখা হয়েছিল', (string) $this->user->id);
        $this->assertSame([SerialUnit::DROPPED, SerialUnit::DROPPED], array_map(fn ($u) => $this->state($u), [$sold, $here]));
    }

    public function test_which_piece_comes_back_is_chosen_or_clear(): void
    {
        $good = $this->phone();
        $units = $this->numbers($good, $this->buy($good, 3), 1, 3);
        $sale = $this->sell($good, 3, $units->modelKeys());
        $line = $sale->lines->firstWhere('line_kind', 'item');
        $give = fn (string $qty, array $serials = []) => SalesService::createReturn($this->business, $sale, ['voucher_date' => '2026-12-22', 'return_reason' => 'পছন্দ হয়নি তাই ফেরত', 'lines' => [(string) $line->id => ['qty' => $qty, 'serials' => $serials]], 'refunds' => [['account_id' => $this->cash(), 'amount' => (string) (12000 * (int) $qty)]]], (string) $this->user->id);
        // The page asks which.
        $form = ['voucher_date' => '2026-12-22', 'return_reason' => 'পছন্দ হয়নি তাই ফেরত', 'lines' => [(string) $line->id => ['qty' => '১', 'stock_location_id' => $this->store()]], 'refunds' => [['account_id' => $this->cash(), 'amount' => '12000']]];
        $this->clean($this->get(route('panel.sale_returns.create', ['sale' => $sale->id])))->assertSee($units[1]->number);
        $this->post(route('panel.sales.return_store', $sale), $form)->assertSessionHasErrors('lines');
        $form['lines'][(string) $line->id]['serials'] = [(string) $units[1]->id];
        $this->post(route('panel.sales.return_store', $sale), $form)->assertSessionHasNoErrors();
        $this->assertSame([SerialUnit::SOLD, SerialUnit::IN_STOCK, SerialUnit::SOLD], $units->map(fn ($u) => $this->state($u))->all());
        // A service that did not say: kept, and asked for later on the page of the sale.
        $give('1');
        $this->assertSame(1, SerialBook::backOpen($sale)[(string) $line->id]['count']);
        $this->clean($this->get(route('panel.sales.show', $sale)))->assertSee(route('panel.serials.sale', $sale));
        $this->clean($this->get(route('panel.serials.sale', $sale)));
        $this->post(route('panel.serials.sale.back', [$sale, $line->id]), ['serials' => [(string) $units[0]->id]])->assertSessionHasNoErrors();
        $this->assertSame([], SerialBook::backOpen($sale));
        // The rest of the line: by itself.
        $last = $give('1');
        $this->assertSame(SerialUnit::IN_STOCK, $this->state($units[2]));
        Vouchers::reverse($last, 'ফেরতটা ভুল করে লেখা', (string) $this->user->id);
        $this->assertSame(SerialUnit::SOLD, $this->state($units[2]));
        $this->assertSame((string) $sale->id, (string) $units[2]->sale_voucher_id);
        $this->assertSame([], array_filter(StockCount::of($this->business), fn ($r) => $r['missing'] + $r['over'] > 0));
    }

    public function test_goods_go_back_to_the_supplier(): void
    {
        $good = $this->phone();
        $purchase = $this->buy($good, 3);
        $units = $this->numbers($good, $purchase, 1, 2);
        $line = $purchase->lines()->where('line_kind', VoucherLine::ITEM)->first();
        $form = fn (string $qty, array $ids = []) => ['voucher_date' => '2026-12-12', 'reason' => 'ভাঙা এসেছে', 'lines' => [(string) $line->id => ['qty' => $qty, 'store_id' => $this->store(), 'serials' => $ids]]];
        $this->clean($this->get(route('panel.purchases.return_create', $purchase)))->assertSee($units[0]->number);
        // One of three may be the one without a number; two may not.
        $this->post(route('panel.purchases.return_store', $purchase), $form('2'))->assertSessionHasErrors('lines');
        $this->post(route('panel.purchases.return_store', $purchase), $form('1', [(string) $units[0]->id]))->assertSessionHasNoErrors();
        $this->assertSame(SerialUnit::WITH_SUPPLIER, $this->state($units[0]));
        $this->assertSame(1, Missing::ofPurchase($purchase)[$good->item_id]['missing']);
        $back = Voucher::query()->where('voucher_type', 'purchase_return')->firstOrFail();
        $this->clean($this->get(route('panel.purchases.return_show', $back)))->assertSee($units[0]->number);
        PurchaseBook::reverse($back, 'সরবরাহকারী নেননি', (string) $this->user->id);
        $this->assertSame(SerialUnit::IN_STOCK, $this->state($units[0]));
    }

    public function test_a_bill_without_numbers_is_kept_where_nobody_sits_and_filled_in_later(): void
    {
        $good = $this->phone();
        $this->numbers($good, $this->buy($good, 3), 1, 2);
        $sale = $this->sell($good, 2, origin: 'pos', channel: Posting::SYNC);
        $this->assertSame(Voucher::POSTED, $sale->status);
        $line = (string) $sale->lines->firstWhere('line_kind', 'item')->id;
        $this->assertSame(2, Missing::ofSale($sale)[$line]['missing']);
        $told = Notification::query()->where('type', 'phone_shop.numbers')->get();
        $this->assertGreaterThan(0, $told->count());
        $this->assertStringNotContainsString('0017', $told->toJson());
        $this->assertEquals(['missing' => 1, 'waits' => 2], array_intersect_key(StockCount::of($this->business)[$good->item_id], ['missing' => 1, 'waits' => 1]));
        $this->clean($this->get(route('panel.serials.index')))->assertSee($sale->number);
        $this->clean($this->get(route('panel.serials.sale', $sale)));
        // One from the stock, one the shop never wrote.
        $this->post(route('panel.serials.sale.save', [$sale, $line]), ['numbers' => self::imei(2)."\n".self::imei(9)])->assertSessionHasNoErrors();
        $this->assertSame([], Missing::ofSale($sale));
        $this->assertSame([self::imei(2), self::imei(9)], Serials::ofSale($sale)->pluck('number')->sort()->values()->all());
        $this->assertSame([], array_filter(StockCount::of($this->business), fn ($r) => $r['missing'] + $r['over'] > 0));
        $this->post(route('panel.serials.sale.save', [$sale, $line]), ['numbers' => self::imei(1)])->assertSessionHasErrors('numbers');
    }

    public function test_a_piece_that_is_not_there_leaves_the_stock_and_may_come_back(): void
    {
        $good = $this->phone();
        [$unit] = $this->numbers($good, $this->buy($good, 1), 1, 1)->all();
        $this->post(route('panel.serials.gone', $unit), ['kind' => 'adjust_out', 'word' => 'তাকে নেই, খুঁজে দেখা হচ্ছে'])->assertSessionHasNoErrors();
        $this->assertSame(SerialUnit::GONE, $this->state($unit));
        $this->assertSame(0, StockService::onHand((string) $good->item_id));
        $this->clean($this->get(route('panel.serials.show', $unit)));
        $this->post(route('panel.serials.found', $unit), ['word' => 'গুদামের তাকে ছিল'])->assertSessionHasNoErrors();
        $this->assertSame(SerialUnit::IN_STOCK, $this->state($unit));
        $this->assertSame(1000, StockService::onHand((string) $good->item_id));
        // Undone on the page of the stock: the piece follows.
        SerialBook::gone($this->business, $unit, 'damage', 'হাত থেকে পড়ে ভেঙেছে', (string) $this->user->id);
        Adjustments::reverse(StockEntry::query()->where('kind', 'damage')->firstOrFail(), 'ভুল পিস লেখা হয়েছিল');
        $this->assertSame(SerialUnit::IN_STOCK, $this->state($unit));
        $this->put(route('panel.serials.update', $unit), ['number' => self::imei(8), 'word' => 'ভুল লেখা হয়েছিল'])->assertSessionHasNoErrors();
        $this->assertSame((string) $unit->id, (string) Serials::find($this->business, self::imei(8))->id);
        $this->assertNull(Serials::find($this->business, self::imei(1)));
        $this->clean($this->get(route('panel.serials.show', $unit)))->assertSee(self::imei(1));
        $this->delete(route('panel.serials.destroy', $unit))->assertSessionHasErrors();
    }

    public function test_other_goods_and_other_businesses_stay_as_they_are(): void
    {
        $plain = $this->phone('নমুনা কভার', ['kind' => 'accessory', 'number_kind' => 'none', 'warranty_by' => 'none', 'warranty_months' => null], '50', '100');
        $this->buy($plain, 5, rate: '50');
        $sale = $this->sell($plain, 2, rate: '100');
        $this->assertArrayNotHasKey('serials_wanted', (array) $sale->lines->firstWhere('line_kind', 'item')->meta);
        $good = $this->phone();
        [$unit] = $this->numbers($good, $this->buy($good, 1), 1, 1)->all();
        // Two sets of the shop with one number: only while the first is out.
        $sold = $this->sell($good, 1, [(string) $unit->id]);
        [$again] = $this->numbers($good, $this->buy($good, 1), 1, 1)->all();
        $this->assertSame((string) $again->id, (string) Serials::find($this->business, self::imei(1))->id);
        $this->refused('there_already', fn () => SalesService::reverseSale($sold, 'ভুল বিক্রি লেখা হয়েছে'));

        ['business' => $other] = $this->signInOwner('electronics');
        $this->phonesOn($other);
        $this->get(route('panel.serials.show', $unit))->assertNotFound();
        $this->get(route('panel.serials.opening', $good->item_id))->assertNotFound();
        $this->assertNull(Serials::find($other, self::imei(1)));
    }

    public function test_the_kind_of_number_stays_while_pieces_are_there(): void
    {
        $good = $this->phone();
        $this->numbers($good, $this->buy($good, 1), 1, 1);
        $this->put(route('panel.phone_goods.update', $good->item_id), ['kind' => 'phone', 'number_kind' => 'none', 'warranty_by' => 'none'])->assertSessionHasErrors('number_kind');
        $this->delete(route('panel.phone_goods.destroy', $good->item_id))->assertSessionHas('error');
        $this->assertSame('imei', PhoneBook::find($this->business, (string) $good->item_id)->number_kind);
        $this->assertSame(1, Item::query()->count());
    }
}
