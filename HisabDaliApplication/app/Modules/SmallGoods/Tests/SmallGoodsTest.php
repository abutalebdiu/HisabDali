<?php

namespace App\Modules\SmallGoods\Tests;

use App\Models\Voucher;
use App\Modules\BookGoods\Models\BookGood;
use App\Modules\BookGoods\Support\BookException;
use App\Modules\BookGoods\Tests\BookSetup;
use App\Modules\Items\Models\Item;
use App\Modules\Pos\Support\PosOutlets;
use App\Modules\SmallGoods\Models\SmallKey;
use App\Modules\SmallGoods\Support\SmallKeys;
use App\Modules\SmallGoods\Support\SmallLabels;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** M66.02 Many small goods at once, quick keys of the counter, labels, what sells. Added by hand (batch 39). */
class SmallGoodsTest extends TestCase
{
    use BookSetup;
    use RefreshDatabase;

    /** @return array<string, string> */
    private function row(array $more): array
    {
        return $more + ['name' => '', 'kind' => 'pen_pencil', 'unit' => 'piece', 'pieces' => '', 'buy' => '', 'sell' => '', 'qty' => '', 'code' => ''];
    }

    public function test_a_sheet_of_goods(): void
    {
        $this->clean($this->get(route('panel.small_goods.sheet')))->assertSee('rows[19][name]', false);
        $rows = [
            $this->row(['name' => 'নীল কলম', 'unit' => 'box', 'pieces' => '৫০', 'buy' => '২০০', 'sell' => '৫', 'qty' => '২']),
            $this->row(['name' => 'খাতা', 'kind' => 'exercise_book', 'unit' => 'dozen', 'buy' => '১০০', 'sell' => '১২', 'qty' => '৩']),
            $this->row(['name' => 'অফসেট কাগজ', 'kind' => 'other', 'unit' => 'ream', 'buy' => '৪০০', 'sell' => '১', 'qty' => '1']),
            $this->row([]),
            $this->row(['name' => 'নীল  কলম', 'sell' => '৫']),
            $this->row(['name' => 'রাবার', 'unit' => 'box', 'buy' => '১০']),
            $this->row(['name' => 'স্কেল', 'qty' => '5', 'code' => 'SC1']),
            $this->row(['name' => 'কাঁটা কম্পাস', 'kind' => 'phone', 'sell' => 'abc']),
        ];
        $this->post(route('panel.small_goods.sheet.store'), ['rows' => $rows])->assertRedirect(route('panel.small_goods.sheet'))
            ->assertSessionHasErrors(['rows.0.name', 'rows.1.pieces', 'rows.2.buy', 'rows.3.kind', 'rows.3.sell'])->assertSessionHas('success', '৩টা পণ্য যোগ হলো।');

        // What was refused is still typed; the empty line is no mistake.
        $page = $this->clean($this->get(route('panel.small_goods.sheet')));
        $page->assertSee('value="স্কেল"', false)->assertSee('value="abc"', false)->assertDontSee('value="খাতা"', false);

        $item = fn (string $name) => Item::query()->where('name', $name)->with(['stockCost', 'packUnit', 'baseUnit'])->sole();
        $this->assertSame(['box', '4.00', '5.00', 100.0, 40000], [$item('নীল কলম')->packUnit->key, $item('নীল কলম')->buy_price, $item('নীল কলম')->sell_price, $item('নীল কলম')->stockQty(), (int) $item('নীল কলম')->stockCost->value_paisa]);
        // 100 taka for a dozen is no whole paisa for a piece: the stock is worth 300 taka all the same.
        $this->assertSame(['8.33', 36.0, 30000], [$item('খাতা')->buy_price, $item('খাতা')->stockQty(), (int) $item('খাতা')->stockCost->value_paisa]);
        $this->assertSame(['sheet', 500.0], [$item('অফসেট কাগজ')->baseUnit->key, $item('অফসেট কাগজ')->stockQty()]);
        $this->assertSame(1, DB::table('stock_entries')->where('business_id', $this->business->id)->where('entry_type', 'opening')->count());
        $sums = DB::table('ledger_lines')->where('business_id', $this->business->id)->selectRaw('sum(debit) as d, sum(credit) as c')->first();
        $this->assertSame((string) $sums->d, (string) $sums->c);

        // The same sheet sent again makes nothing more.
        $this->post(route('panel.small_goods.sheet.store'), ['rows' => array_slice($rows, 0, 3)])->assertSessionHasErrors('rows.0.name');
        $this->assertSame(3, BookGood::query()->count());
        $this->post(route('panel.small_goods.sheet.store'), ['rows' => [$this->row([])]])->assertSessionHas('error');
        $this->post(route('panel.small_goods.sheet.store'), ['rows' => 'x'])->assertSessionHasErrors('rows');
        $this->post(route('panel.small_goods.sheet.store'), ['rows' => ['x', ['name' => ['y']]]])->assertSessionHas('error');
    }

    public function test_quick_keys_at_the_counter(): void
    {
        $pen = $this->book('Blue pen', ['kind' => 'pen_pencil'], ['pack_unit_id' => $this->unit('box'), 'pack_factor' => '50']);
        $outlet = PosOutlets::ensureDefault($this->business, $this->by());
        $this->get(route('panel.pos.screen', $outlet))->assertOk()->assertDontSee('data-small-key=', false);

        $this->clean($this->get(route('panel.small_keys.create')))->assertSee('Blue pen');
        $this->clean($this->get(route('panel.small_keys.create', ['q' => 'blue'])))->assertSee(route('panel.small_keys.create', ['item' => $pen->item_id]));
        $this->clean($this->get(route('panel.small_keys.create', ['item' => $pen->item_id])))->assertSee('name="unit_id"', false);
        $form = ['item_id' => $pen->item_id, 'unit_id' => $this->unit('piece'), 'colour' => 'blue', 'label' => 'কলম', 'place' => '৩'];
        $this->post(route('panel.small_keys.store'), $form)->assertSessionHasNoErrors()->assertRedirect(route('panel.small_keys.index'));
        $this->post(route('panel.small_keys.store'), $form)->assertSessionHasErrors('unit_id');
        $this->post(route('panel.small_keys.store'), ['unit_id' => $this->unit('box'), 'label' => ''] + $form)->assertSessionHasNoErrors();
        $this->post(route('panel.small_keys.store'), ['unit_id' => $this->unit('kg')] + $form)->assertSessionHasErrors('unit_id');
        $this->post(route('panel.small_keys.store'), ['colour' => 'red'] + $form)->assertSessionHasErrors('colour');

        // What is not worth a name: once, a service without a price.
        $this->post(route('panel.small_keys.loose'))->assertRedirect();
        $this->post(route('panel.small_keys.loose'))->assertRedirect();
        $loose = SmallKey::query()->where('loose', true)->with('item')->sole();
        $this->assertSame(['service', false, null], [$loose->item->item_type, $loose->item->track_stock, $loose->item->sell_price]);

        $keys = $this->getJson(route('panel.pos.catalogue', $outlet))->assertOk()->json('keys');
        $this->assertSame([['কলম', '', 'pen_pencil', false], ['Blue pen', 'বক্স', 'pen_pencil', false], ['এমনি ছোট বিক্রি', '', 'loose', true]], array_map(fn (array $k) => [$k['label'], $k['unit'], $k['group'], $k['loose']], $keys));
        $this->get(route('panel.pos.screen', $outlet))->assertOk()->assertSee('data-small-key="'.$pen->item_id.'"', false)->assertSee('data-loose', false)->assertSee("'small:pick'", false);
        $this->clean($this->get(route('panel.small_keys.index')))->assertSee('কলম');

        // Two lines without a name on one bill, beside a pen: an ordinary sale, stock only of the pen.
        $this->buy($pen, '10', '4');
        $line = fn (string $item, string $rate) => ['item_id' => $item, 'unit_id' => $this->unit('piece'), 'qty' => '1', 'rate' => $rate, 'discount_type' => 'amount', 'discount_value' => null];
        $this->postJson(route('panel.pos.store', $outlet), ['kind' => 'retail', 'party_id' => null, 'items' => [$line((string) $loose->item_id, '7'), $line((string) $loose->item_id, '13'), $line((string) $pen->item_id, '5')], 'bill_discount_type' => 'amount', 'bill_discount_value' => null, 'payments' => [['account_id' => (string) $outlet->payment_account_id, 'amount' => '25']], 'auto_pay' => false])->assertSuccessful();
        $this->assertSame(2500, (int) Voucher::query()->where('voucher_type', 'sale')->sole()->total_paisa);
        $this->assertSame(9.0, $pen->item->fresh()->stockQty());

        // Changed, put away, taken off.
        $first = SmallKey::query()->where('label', 'কলম')->sole();
        $this->clean($this->get(route('panel.small_keys.edit', $first->id)));
        $this->put(route('panel.small_keys.update', $first->id), ['unit_id' => $this->unit('piece'), 'colour' => 'green', 'label' => 'নীল', 'place' => '1'])->assertSessionHasNoErrors();
        $this->assertSame(['green', 'নীল'], [$first->fresh()->colour, $first->fresh()->label]);
        $pen->item->forceFill(['status' => Item::ARCHIVED])->save();
        $this->assertCount(1, SmallKeys::forCounter($this->business, $outlet));
        $this->clean($this->get(route('panel.small_keys.index')))->assertSee('কাউন্টারে দেখাবে না');
        $this->delete(route('panel.small_keys.destroy', $first->id))->assertRedirect();
        $this->assertNull($first->fresh());
    }

    public function test_the_most_keys_and_other_people(): void
    {
        config(['hisabdali.book_shop.keys_max' => 1]);
        $pen = $this->book('Blue pen', ['kind' => 'pen_pencil']);
        $key = SmallKeys::save($this->business, null, $pen->item, ['unit_id' => $this->unit('piece')], $this->by());

        try {
            SmallKeys::save($this->business, null, $pen->item, ['unit_id' => $this->unit('dozen')], $this->by());
            $this->fail('One key too many.');
        } catch (BookException $e) {
            $this->assertSame('keys_many', $e->reason);
        }

        $this->only(['core.inventory.item.view']);
        $this->get(route('panel.small_keys.index'))->assertOk()->assertDontSee(route('panel.small_keys.edit', $key->id));
        $this->get(route('panel.small_keys.create'))->assertForbidden();
        $this->post(route('panel.small_keys.loose'))->assertForbidden();
        $this->get(route('panel.small_goods.sheet'))->assertForbidden();
        $this->post(route('panel.small_goods.labels'), ['pick' => [$pen->item_id]])->assertForbidden();
        $this->get(route('panel.small_goods.sold'))->assertForbidden();
        $this->clean($this->get(route('panel.small_goods.index')))->assertSee('Blue pen')->assertDontSee('name="pick[]"', false);

        [, $other] = $this->owner('books');
        \App\Models\BusinessModule::query()->withoutGlobalScopes()->updateOrCreate(['business_id' => $other->id, 'module' => 'M66'], ['enabled' => true]);
        $this->freshAccess();
        $this->get(route('panel.small_keys.edit', $key->id))->assertNotFound();
        $this->delete(route('panel.small_keys.destroy', $key->id))->assertNotFound();
        $this->post(route('panel.small_keys.store'), ['item_id' => $pen->item_id, 'unit_id' => $this->unit('piece'), 'colour' => 'gray'])->assertSessionHasErrors('item_id');
    }

    public function test_labels_with_the_numbers_of_the_last_purchase(): void
    {
        $pen = $this->book('Blue pen', ['kind' => 'pen_pencil']);
        $ruler = $this->book('Ruler', ['kind' => 'school_thing'], ['code' => 'S00041']);
        $this->buy($pen, '30', '4', '2026-12-01');
        $this->buy($pen, '12', '4', '2026-12-20');
        $this->assertSame([(string) $pen->item_id => 12, (string) $ruler->item_id => 1], SmallLabels::came($this->business, [(string) $pen->item_id, (string) $ruler->item_id]));
        $this->clean($this->get(route('panel.small_goods.index')))->assertSee('name="n['.$pen->item_id.']" value="১২"', false);

        $to = $this->post(route('panel.small_goods.labels'), ['pick' => [$pen->item_id, $ruler->item_id, 'x', ['y']], 'n' => [$pen->item_id => '১২', $ruler->item_id => ['z']]])->assertRedirect()->assertSessionHas('success', 'একটা পণ্যে নতুন কোড বসানো হলো।')->headers->get('Location');
        $this->assertSame('S00042', $pen->item->fresh()->code);
        $this->get($to)->assertOk()->assertSee('Blue pen · S00042')->assertSee('name="items[0][copies]"', false)->assertSee('value="১২"', false);
        $this->post(route('panel.small_goods.labels'), [])->assertSessionHas('error');
        $this->get(route('panel.pos.labels', ['copies' => 'x']))->assertOk();
    }

    public function test_what_sells_what_stands_and_what_runs_out(): void
    {
        $pen = $this->book('Blue pen', ['kind' => 'pen_pencil'], ['low_stock_qty' => '5']);
        $ruler = $this->book('Ruler', ['kind' => 'school_thing']);
        $new = $this->book('New crayon', ['kind' => 'art']);
        $this->buy($pen, '10', '4', '2026-08-01');
        $this->buy($ruler, '10', '8', '2026-08-01');
        $this->buy($new, '10', '8', '2026-12-20');
        $this->sell($ruler, '1', '15', '2026-08-10');
        $this->sell($pen, '6', '5', '2026-12-12');
        $page = $this->clean($this->get(route('panel.small_goods.sold')));
        $html = (string) $page->getContent();
        $slow = strstr($html, 'অনেক দিন যায়নি') ?: '';
        $this->assertStringContainsString('Ruler', $slow);
        $this->assertStringNotContainsString('Blue pen', $slow);
        $this->assertStringNotContainsString('New crayon', $html);
        $low = strstr(strstr($html, 'শেষের দিকে') ?: '', 'অনেক দিন যায়নি', true) ?: '';
        $this->assertStringContainsString('Blue pen', $low);
        $page->assertSee('৳৩০');

        foreach (['csv', 'xlsx', 'pdf'] as $format) {
            $this->get(route('panel.small_goods.sold', ['export' => $format]))->assertOk();
        }
    }

    public function test_the_pages_in_english(): void
    {
        $pen = $this->book('Blue pen', ['kind' => 'pen_pencil'], ['name_en' => 'Blue pen']);
        $this->buy($pen, '5', '4', '2026-08-01');
        $key = SmallKeys::save($this->business, null, $pen->item, ['unit_id' => $this->unit('piece')], $this->by());

        foreach ([route('panel.small_goods.index'), route('panel.small_goods.sheet'), route('panel.small_goods.sold'), route('panel.small_keys.index'), route('panel.small_keys.create'), route('panel.small_keys.create', ['item' => $pen->item_id]), route('panel.small_keys.edit', $key->id)] as $url) {
            $this->english($url);
        }
    }
}
