<?php

namespace App\Modules\RestWaste\Tests;

use App\Models\Voucher;
use App\Modules\Reports\Support\ReportPeriod;
use App\Modules\RestMarket\Tests\MarketSetup;
use App\Modules\RestMenu\Support\MenuBook;
use App\Modules\RestOrders\Support\Orders;
use App\Modules\RestWaste\Models\RestWaste;
use App\Modules\RestWaste\Support\Waste;
use App\Modules\RestWaste\Support\WasteException;
use App\Modules\RestWaste\Support\WasteReport;
use App\Modules\Stock\Support\Adjustments;
use App\Modules\Vouchers\Support\Vouchers;
use Closure;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M82.04 Wasted food: the stock and 5230, dishes without a recipe, the staff apart, taking back from every page, food called off after it was cooked. Added by hand (batch 46). */
class WasteTest extends TestCase
{
    use MarketSetup;
    use RefreshDatabase;

    /** Ten plates of biryani take 2 kg of beef (৳700) and 1 kg of rice (৳80): ৳148 a plate. */
    private function kitchen(): array
    {
        $this->market([['Beef', '10', 7000_00], ['Rice', '20', 1600_00], ['Tomato', '5', 200_00]]);
        $biryani = $this->dish('Biryani', 300, 160, ['Beef' => ['2', 'kg'], 'Rice' => ['1', 'kg']]);
        $soup = $this->dish('Soup', 60);

        return [...$biryani->sizes()->pluck('item_id')->map(strval(...))->all(), (string) $soup->sizes()->first()->item_id];
    }

    /** @param array<string, mixed> $data */
    private function waste(array $data): Collection
    {
        return Waste::write($this->business, $data + ['day' => '2027-01-20', 'form_key' => (string) Str::uuid(), 'reason' => 'left'], $this->by);
    }

    public function test_a_dish_takes_its_raw_material_out_and_one_without_a_recipe_is_only_counted(): void
    {
        [$full, $half, $soup] = $this->kitchen();
        $key = (string) Str::uuid();
        $form = ['form_key' => $key, 'dishes' => [['item_id' => $full, 'qty' => '3'], ['item_id' => $half, 'qty' => '২'], ['item_id' => $soup, 'qty' => '4'], ['item_id' => '', 'qty' => '']], 'goods' => [['item_id' => (string) $this->item('Tomato')->id, 'qty' => '৫০০ গ্রাম']]];
        $rows = $this->waste($form);
        $this->assertSame($rows->pluck('id')->all(), $this->waste($form)->pluck('id')->all());

        // 3 full and 2 half plates = 4 plates: 0.8 kg of beef, 0.4 kg of rice; half a kilo of tomatoes.
        $this->assertSame([9200, 19600, 4500], [$this->held('Beef'), $this->held('Rice'), $this->held('Tomato')]);
        $this->assertSame([560_00 + 32_00 + 20_00, 0], [$this->on('5230'), $this->on('5945')]);
        $this->assertSame(['waste' => 612_00, 'staff' => 0], Waste::sums($this->business, '2027-01-20', '2027-01-20'));
        $this->assertSame([null, 2], [$rows[2]->fresh()->dishUse, $this->posted('dish_use')]);
        $this->booksEven();

        foreach ($rows as $row) {
            Waste::undo($row->fresh(), 'Written wrongly', $this->by);
            $this->assertFalse($row->fresh()->stands());
        }

        $this->assertSame([10000, 20000, 5000, 0], [$this->held('Beef'), $this->held('Rice'), $this->held('Tomato'), $this->on('5230')]);
        $this->refuses('gone', fn () => Waste::undo($rows[0]->fresh(), 'Once more', $this->by));
        $this->assertSame(0, Waste::query($this->business)->standing()->count());
        $this->booksEven();
    }

    public function test_the_food_of_the_staff_stands_apart_and_what_is_wasted_often_is_on_top(): void
    {
        [$full, , $soup] = $this->kitchen();
        $this->waste(['dishes' => [['item_id' => $full, 'qty' => '1']]]);
        $this->waste(['dishes' => [['item_id' => $soup, 'qty' => '2']], 'reason' => 'dropped']);
        $this->waste(['dishes' => [['item_id' => $soup, 'qty' => '5']], 'reason' => 'spoilt', 'day' => '2027-01-19']);
        $this->waste(['dishes' => [['item_id' => $full, 'qty' => '4']], 'reason' => 'staff']);
        $this->assertSame(['waste' => 148_00, 'staff' => 592_00], Waste::sums($this->business, '2027-01-01', '2027-01-20'));
        $this->assertSame(148_00 + 592_00, $this->on('5230'));
        $this->assertSame([['name' => 'Soup', 'times' => 2]], WasteReport::often($this->business, '2027-01-01', '2027-01-20'));

        app()->setLocale('en');
        $report = fn (string $by) => WasteReport::report($this->business, ReportPeriod::make('this_month'), $by);
        $this->assertSame(['Soup', 'Biryani'], array_column($report('thing')['rows'], 'name'));
        $this->assertSame(['name' => 'Total', 'plates' => '8', 'goods' => '', 'cost' => '৳148.00', 'staff' => '4', 'staff_cost' => '৳592.00'], $report('day')['totals']);
        $this->assertCount(2, $report('day')['rows']);
        $reasons = $report('reason');
        $this->assertSame([__('rest_waste.reasons.left'), __('rest_waste.reasons.spoilt'), __('rest_waste.reasons.dropped'), __('rest_waste.report.staff_line')], array_column($reasons['rows'], 'name'));
        $this->assertSame([__('rest_waste.report.waste_total'), '3', '৳148.00'], [$reasons['totals']['name'], $reasons['totals']['times'], $reasons['totals']['cost']]);
    }

    public function test_a_paper_taken_back_on_its_own_page_takes_the_row_with_it(): void
    {
        [$full] = $this->kitchen();
        [$dish, $raw] = $this->waste(['dishes' => [['item_id' => $full, 'qty' => '1']], 'goods' => [['item_id' => (string) $this->item('Tomato')->id, 'qty' => '1']]])->all();
        Vouchers::reverse(Voucher::query()->where('voucher_type', 'dish_use')->sole(), 'Written wrongly', $this->by);
        Adjustments::reverse($raw->entry, 'Written wrongly', userId: $this->by);
        $this->assertSame([false, false, 0, 0], [$dish->fresh()->stands(), $raw->fresh()->stands(), $this->on('5230'), Waste::query($this->business)->standing()->count()]);
        $this->assertSame(['waste' => 0, 'staff' => 0], Waste::sums($this->business, '2027-01-20', '2027-01-20'));
    }

    public function test_more_than_the_stock_has_and_wrong_rows_are_refused_and_write_nothing(): void
    {
        [$full] = $this->kitchen();
        $tomato = (string) $this->item('Tomato')->id;

        try {
            $this->waste(['dishes' => [['item_id' => $full, 'qty' => '1']], 'goods' => [['item_id' => $tomato, 'qty' => '6']]]);
            $this->fail('More than there is.');
        } catch (\Throwable $e) {
            $this->assertNotNull(Vouchers::message($e), $e::class);
        }

        $this->assertSame([0, 10000], [RestWaste::query()->count(), $this->held('Beef')]);
        $this->refuses('empty', fn () => $this->waste([]));
        $this->refuses('dish', fn () => $this->waste(['dishes' => [['item_id' => $tomato, 'qty' => '1']]]));
        $this->refuses('thing', fn () => $this->waste(['goods' => [['item_id' => $full, 'qty' => '1']]]));
        $this->refuses('qty', fn () => $this->waste(['dishes' => [['item_id' => $full, 'qty' => '0']]]));
        $this->refuses('unit', fn () => $this->waste(['goods' => [['item_id' => $tomato, 'qty' => '1', 'unit_id' => $this->unit('litre')]]]));
        $this->refuses('reason_words', fn () => $this->waste(['reason' => 'other', 'dishes' => [['item_id' => $full, 'qty' => '1']]]));

        // Raw material the stock does not have waits, as it does with a sale; the plate is counted all the same.
        $row = $this->waste(['dishes' => [['item_id' => $full, 'qty' => '60']]])->first();
        $this->assertSame([true, 10000, 14000], [$row->fresh()->stands(), $this->held('Beef'), $this->held('Rice')]);
    }

    public function test_food_called_off_after_it_was_cooked_is_counted(): void
    {
        [$full] = $this->kitchen();
        $cola = MenuBook::add($this->business, ['name' => 'Cola', 'section_id' => DB::table('rest_sections')->value('id'), 'kind' => 'bought', 'unit' => 'piece', 'sizes' => [['size' => 'full', 'share' => '1', 'price' => '25']]], $this->by);
        $colaItem = (string) $cola->sizes()->first()->item_id;
        $order = Orders::open($this->business, ['kind' => 'parcel', 'rows' => [['item_id' => $full, 'qty' => 2], ['item_id' => $colaItem, 'qty' => 2]]], $this->by);
        $line = $order->lines->firstWhere('item_id', $full);
        $row = Waste::fromOrder($order, $line, 1, 'The guest left', $this->by);
        $this->assertSame([148_00, 'other', (string) $order->id, '1.000'], [$this->on('5230'), $row->reason, $row->order_id, $row->fresh()->qty]);
        $this->assertStringContainsString('The guest left', (string) $row->reason_words);

        // A bottle: off the stock when there is one, else only counted.
        $bottle = $order->lines->firstWhere('item_id', $colaItem);
        $this->assertSame('cooked', Waste::fromOrder($order, $bottle, 1, 'Broken', $this->by)->kind);
        $this->market([['Cola', '10', 180_00, 'piece']]);
        $this->assertSame('raw', Waste::fromOrder($order, $bottle, 1, 'Broken', $this->by)->kind);
        $this->assertSame([9000, 148_00 + 18_00], [$this->held('Cola'), $this->on('5230')]);
        $this->booksEven();
    }

    private function refuses(string $reason, Closure $do): void
    {
        try {
            $do();
        } catch (WasteException $e) {
            $this->assertStringNotContainsString('.errors.', $e->userMessage());
            $this->assertSame($reason, $e->reason);

            return;
        }

        $this->fail('Nothing was refused: '.$reason);
    }
}
