<?php

namespace App\Modules\BookGoods\Tests;

use App\Models\AuditLog;
use App\Modules\BookGoods\Models\BookGood;
use App\Modules\BookGoods\Support\BookException;
use App\Modules\BookGoods\Support\BookShelf;
use App\Modules\BookGoods\Support\BookSold;
use App\Modules\BookGoods\Support\Isbn;
use App\Modules\Items\Models\Item;
use App\Modules\Pos\Support\PosCatalogue;
use App\Modules\Pos\Support\PosOutlets;
use App\Modules\Reports\Support\ReportPeriod;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** M66.01 Books with author, class, edition and ISBN. Added by hand (batch 39). */
class BookGoodsTest extends TestCase
{
    use BookSetup;
    use RefreshDatabase;

    /** @return array<string, mixed> */
    private function form(array $more = []): array
    {
        return $more + ['kind' => 'book', 'name' => 'সহজ গণিত ৬ষ্ঠ', 'author' => 'নমুনা লেখক', 'publisher' => 'নমুনা প্রকাশনী', 'class_key' => 'c6', 'subject' => 'গণিত', 'year' => '২০২৬', 'isbn' => '', 'printed' => '২০০', 'off_percent' => '১০', 'buy_price' => '১৫০', 'sell_price' => '', 'opening_qty' => '১২', 'opening_date' => '2026-12-28'];
    }

    public function test_the_number_of_a_book(): void
    {
        // Examples of the ISBN manual's own arithmetic: 0-306-40615-2 is 978-0-306-40615-7.
        $this->assertSame('9780306406157', Isbn::keep(Isbn::clean('০-৩০৬-৪০৬১৫-২')));
        $this->assertTrue(Isbn::good('9780306406157'));
        $this->assertFalse(Isbn::good('9780306406158'));
        $this->assertFalse(Isbn::good('0306406153'));
        $this->assertTrue(Isbn::good('080442957X'));
        $this->assertSame('9780804429573', Isbn::keep(Isbn::clean('0 8044 2957 x')));
        // A right EAN of something else is no ISBN.
        $this->assertFalse(Isbn::good('4006381333931'));
        $this->assertSame('', Isbn::clean(['9780306406157']));
    }

    public function test_a_book_is_made_with_its_item_price_and_stock(): void
    {
        $this->post(route('panel.book_goods.store'), $this->form(['isbn' => '৯৭৮-০-৩০৬-৪০৬১৫-৭']))->assertSessionHasNoErrors()->assertRedirect();
        $good = BookGood::query()->with('item.stockCost')->sole();
        $this->assertSame(['c6', 2026, '9780306406157', false, 20000], [$good->class_key, $good->year, $good->isbn, $good->isbn_odd, $good->printed_paisa]);
        $this->assertSame(['180.00', '150.00', 12.0], [$good->item->sell_price, $good->item->buy_price, $good->item->stockQty()]);
        $this->assertSame(180000, (int) $good->item->stockCost->value_paisa);
        $this->assertSame('নমুনা লেখক · নমুনা প্রকাশনী · ৬ষ্ঠ শ্রেণি · গণিত · ২০২৬', $good->what());

        // The same name once more, a typed price before the percent, a pen without the words of a book.
        $this->post(route('panel.book_goods.store'), $this->form())->assertSessionHasErrors('name');
        $this->post(route('panel.book_goods.store'), $this->form(['name' => 'নীল কলম', 'kind' => 'pen_pencil', 'sell_price' => '১৭৫', 'opening_qty' => '']))->assertSessionHasNoErrors();
        $pen = BookGood::query()->where('kind', 'pen_pencil')->with('item')->sole();
        $this->assertSame([null, null, null, 'নমুনা প্রকাশনী', '175.00'], [$pen->author, $pen->class_key, $pen->year, $pen->publisher, $pen->item->sell_price]);
        $this->post(route('panel.book_goods.store'), $this->form(['name' => 'ক', 'opening_qty' => '3', 'buy_price' => '']))->assertSessionHasErrors('buy_price');
        $this->post(route('panel.book_goods.store'), ['name' => ['x'], 'kind' => ['y'], 'isbn' => ['z'], 'publisher' => ['p'], 'printed' => ['1']])->assertSessionHasErrors(['name', 'kind']);
        $this->assertSame(2, Item::query()->count());
    }

    public function test_a_wrong_or_taken_isbn(): void
    {
        $this->post(route('panel.book_goods.store'), $this->form(['isbn' => '9780306406158']))->assertSessionHasErrors('isbn');
        $this->assertSame(0, Item::query()->count());
        $this->post(route('panel.book_goods.store'), $this->form(['isbn' => '9780306406158', 'keep_isbn' => '1']))->assertSessionHasNoErrors();
        $good = BookGood::query()->sole();
        $this->assertTrue($good->isbn_odd);
        // Kept once, the next change needs no new yes.
        BookShelf::put($this->business, $good->item, ['isbn' => '9780306406158', 'author' => 'অন্য'], $this->by());
        $this->assertTrue($good->fresh()->isbn_odd);
        $this->post(route('panel.book_goods.store'), $this->form(['name' => 'খ', 'isbn' => '9780306406158', 'keep_isbn' => '1']))->assertSessionHasErrors('isbn');
        // A good whose own code is this number is found by it too.
        $this->book('গ', [], ['code' => '9780804429573']);
        $this->post(route('panel.book_goods.store'), $this->form(['name' => 'ঘ', 'isbn' => '080442957X']))->assertSessionHasErrors('isbn');
        $this->post(route('panel.book_goods.store'), $this->form(['name' => 'ঙ', 'isbn' => 'abc']))->assertSessionHasErrors('isbn');
    }

    public function test_a_new_edition_and_the_counter(): void
    {
        $old = $this->book('Easy Maths', ['isbn' => '9780306406157', 'year' => 2025, 'class_key' => 'c6']);
        $this->buy($old, '5');
        $this->clean($this->get(route('panel.book_goods.edition', $old->item_id)))->assertSee('Easy Maths');
        $form = $this->form(['name' => 'Easy Maths 2027', 'year' => '2027', 'isbn' => '9780306406157', 'opening_qty' => '']);
        $this->post(route('panel.book_goods.edition.store', $old->item_id), $form)->assertSessionHasNoErrors();
        $new = BookGood::query()->where('year', 2027)->sole();
        $this->assertSame((string) $new->item_id, (string) $old->fresh()->newer_item_id);
        $this->assertSame(['9780306406157', 5.0], [$new->isbn, $old->fresh()->item->fresh()->stockQty()]);
        $this->clean($this->get(route('panel.book_goods.show', $old->item_id)))->assertSee('পুরোনো সংস্করণ')->assertSee('Easy Maths 2027')->assertDontSee(route('panel.book_goods.edition', $old->item_id));

        // Pressed twice: refused, nothing more is made.
        $this->post(route('panel.book_goods.edition.store', $old->item_id), ['name' => 'Easy Maths 2028'] + $form)->assertSessionHas('error');
        $this->get(route('panel.book_goods.edition', $old->item_id))->assertRedirect();
        $this->assertSame(2, Item::query()->count());

        // The counter knows the number and tells the editions apart.
        $outlet = PosOutlets::ensureDefault($this->business, $this->by());
        $items = PosCatalogue::for($this->business, $outlet, $this->by())['items'];
        $this->assertSame(['Easy Maths (২০২৫, পুরোনো সংস্করণ)', '9780306406157'], [$items->{$old->item_id}['name'], $items->{$old->item_id}['isbn']]);
        $this->assertSame('Easy Maths 2027', $items->{$new->item_id}['name']);
        $this->get(route('panel.pos.screen', $outlet))->assertOk()->assertSee('9780306406157');

        // Old ones with stock on the list; taking the new one off makes the old one current again.
        $this->assertSame([(string) $old->item_id], BookShelf::query($this->business, ['state' => 'old_left'])->pluck('item_id')->all());
        $this->assertSame([(string) $new->item_id], BookShelf::query($this->business, ['state' => 'new'])->pluck('item_id')->all());
        $this->delete(route('panel.book_goods.destroy', $new->item_id))->assertRedirect(route('panel.book_goods.index'));
        $this->assertNull($old->fresh()->newer_item_id);
        $this->assertNotNull(Item::query()->find($new->item_id));
    }

    public function test_the_list_its_filters_and_papers(): void
    {
        $maths = $this->book('Easy Maths', ['author' => 'Writer A', 'publisher' => 'House One', 'class_key' => 'c6', 'subject' => 'Maths', 'isbn' => '9780306406157']);
        $this->book('Story Book', ['kind' => 'story', 'author' => 'Writer B', 'publisher' => 'House Two']);
        $this->buy($maths, '10', '120');
        $of = fn (array $q) => $this->clean($this->get(route('panel.book_goods.index', $q)));
        $of([])->assertSee('Easy Maths')->assertSee('Story Book')->assertSee('৳১,২০০');

        foreach ([['class' => 'c6'], ['subject' => 'Maths'], ['publisher' => 'House One'], ['kind' => 'book'], ['q' => 'writer a'], ['q' => '৯৭৮-০৩০৬']] as $q) {
            $of($q)->assertSee(route('panel.book_goods.show', $maths->item_id))->assertDontSee('Writer B ·');
        }

        $of(['class' => 'c9'])->assertDontSee(route('panel.book_goods.show', $maths->item_id));
        $of(['class' => ['x'], 'q' => ['y'], 'state' => 'zzz'])->assertSee('Easy Maths');
        $this->get(route('panel.book_goods.index', ['export' => 'csv']))->assertOk()->assertSee('Easy Maths');
        $this->get(route('panel.book_goods.index', ['export' => 'xlsx']))->assertOk();
        $this->get(route('panel.book_goods.index', ['export' => 'pdf', 'class' => 'c6']))->assertOk()->assertSee('Writer A');

        // Cost only with the key of costs.
        $this->only(['core.inventory.item.view', 'core.sales.sale.view', 'core.report.report.export']);
        $this->get(route('panel.book_goods.index'))->assertOk()->assertSee('Easy Maths')->assertDontSee('৳১,২০০');
        $this->get(route('panel.book_goods.show', $maths->item_id))->assertOk()->assertDontSee('৳১,২০০');
        $this->get(route('panel.book_goods.sold'))->assertOk()->assertDontSee('৳১,২০০');
        $this->get(route('panel.book_goods.create'))->assertForbidden();
        $this->get(route('panel.book_goods.edit', $maths->item_id))->assertForbidden();
        $this->put(route('panel.book_goods.update', $maths->item_id), $this->form())->assertForbidden();
    }

    public function test_change_tie_and_price(): void
    {
        $good = $this->book('Easy Maths', ['printed_paisa' => 20000]);
        $this->clean($this->get(route('panel.book_goods.edit', $good->item_id)));
        $this->put(route('panel.book_goods.update', $good->item_id), ['kind' => 'book', 'author' => 'নতুন লেখক', 'printed' => '২২০', 'off_percent' => ''])->assertSessionHasNoErrors();
        $this->assertSame(['150.00', 22000, 'নতুন লেখক'], [$good->item->fresh()->sell_price, $good->fresh()->printed_paisa, $good->fresh()->author]);
        $this->put(route('panel.book_goods.update', $good->item_id), ['kind' => 'book', 'printed' => '২২০', 'off_percent' => '৫'])->assertSessionHasNoErrors();
        $this->assertSame('209.00', $good->item->fresh()->sell_price);
        $this->assertSame(1, AuditLog::query()->where('event', 'commerce.book_shop.good.priced')->count());

        $loose = Item::query()->create(['item_type' => 'goods', 'name' => 'Old atlas', 'category_id' => BookShelf::categoryId(), 'base_unit_id' => $this->unit('piece')]);
        $this->clean($this->get(route('panel.book_goods.tie')))->assertSee('Old atlas');
        $this->post(route('panel.book_goods.tie.store'), ['item_id' => $loose->id, 'kind' => 'book', 'publisher' => 'House'])->assertSessionHasNoErrors();
        $this->assertSame('House', BookGood::query()->where('item_id', $loose->id)->value('publisher'));
        $this->post(route('panel.book_goods.tie.store'), ['item_id' => $loose->id, 'kind' => 'book'])->assertSessionHasErrors('item_id');
    }

    public function test_sold_by_class_and_publisher(): void
    {
        $a = $this->book('A', ['class_key' => 'c6', 'publisher' => 'House One']);
        $b = $this->book('B', ['class_key' => 'c6', 'publisher' => 'House Two']);
        $c = $this->book('C');

        foreach ([$a, $b, $c] as $good) {
            $this->buy($good, '10');
        }

        $this->sell($a, '3');
        $this->sell($b, '1', '140');
        $this->sell($c, '2', '150', '2026-11-20');
        $rows = BookSold::rows($this->business, ReportPeriod::make('custom', '2026-12-01', '2026-12-31'), BookGood::BOOKS);
        $by = collect(BookSold::by($rows, 'class_key'))->keyBy('word');
        $this->assertSame([2, 4.0, 59000, 16.0, 160000], array_values(array_diff_key($by['৬ষ্ঠ শ্রেণি'], ['word' => 1])));
        $this->assertSame([1, 0.0, 0, 8.0, 80000], array_values(array_diff_key($by['শ্রেণি লেখা নেই'], ['word' => 1])));
        $this->assertSame(['House One', 'House Two', 'প্রকাশক লেখা নেই'], array_column(BookSold::by($rows, 'publisher'), 'word'));
        // The sum is what the books say of these days.
        $this->assertSame(59000, (int) DB::table('vouchers')->where('business_id', $this->business->id)->where('voucher_type', 'sale')->where('voucher_date', '>=', '2026-12-01')->sum('total_paisa'));
        $this->clean($this->get(route('panel.book_goods.sold')))->assertSee('৳৫৯০');
        $this->clean($this->get(route('panel.book_goods.sold', ['by' => 'publisher'])))->assertSee('House One');

        foreach (['csv', 'xlsx', 'pdf'] as $format) {
            $this->get(route('panel.book_goods.sold', ['by' => 'publisher', 'export' => $format]))->assertOk();
        }

        $this->clean($this->get(route('panel.small_goods.sold')))->assertDontSee('House One');
    }

    public function test_another_shop_and_the_switch(): void
    {
        $good = $this->book('Easy Maths');
        [, $other] = $this->owner('books');
        \App\Models\BusinessModule::query()->withoutGlobalScopes()->updateOrCreate(['business_id' => $other->id, 'module' => 'M66'], ['enabled' => true]);
        $this->freshAccess();
        $this->get(route('panel.book_goods.show', $good->item_id))->assertNotFound();
        $this->put(route('panel.book_goods.update', $good->item_id), ['kind' => 'book'])->assertNotFound();
        $this->delete(route('panel.book_goods.destroy', $good->item_id))->assertNotFound();
        $this->post(route('panel.book_goods.tie.store'), ['item_id' => $good->item_id, 'kind' => 'book'])->assertSessionHasErrors('item_id');
        $this->expectException(BookException::class);
        BookShelf::put($other, $good->item, ['kind' => 'story'], $this->by());
    }

    public function test_the_pages_in_english(): void
    {
        $old = $this->book('Easy Maths', ['class_key' => 'c6', 'year' => 2025, 'printed_paisa' => 20000, 'publisher' => 'House']);
        $this->buy($old, '3');
        $this->sell($old, '1', '150', '2026-12-20');
        BookShelf::edition($this->business, $old, ['item_type' => 'goods', 'name' => 'Easy Maths 2027', 'category_id' => BookShelf::categoryId(), 'base_unit_id' => $this->unit('piece'), 'track_stock' => true], ['kind' => 'book', 'year' => 2027], $this->by());

        foreach ([route('panel.book_goods.index'), route('panel.book_goods.create'), route('panel.book_goods.tie'), route('panel.book_goods.show', $old->item_id), route('panel.book_goods.edit', $old->item_id), route('panel.book_goods.sold')] as $url) {
            $this->english($url);
        }
    }
}
