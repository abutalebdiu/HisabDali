<?php

namespace App\Modules\RestBills\Tests;

use App\Models\Voucher;
use App\Modules\RestBills\Models\RestBill;
use App\Modules\RestKitchen\Models\RestSlip;
use App\Modules\RestMarket\Models\RestBuyRow;
use App\Modules\RestMarket\Models\RestMarket;
use App\Modules\RestMarket\Support\Markets;
use App\Modules\RestMenu\Support\MenuBook;
use App\Modules\RestOrders\Models\RestOrder;
use App\Modules\RestOrders\Support\Orders;
use App\Modules\RestTables\Support\Tables;
use App\Modules\RestWaiters\Support\Waiters;
use App\Modules\RestWaste\Support\Waste;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M82 What a waiter, a cook, a buyer and a cashier may open and see, and names with code in them on every page and paper. Added by hand (batch 46). */
class RestSecretsTest extends TestCase
{
    use BillSetup;

    public function test_each_helper_opens_only_his_own_pages_and_no_cost_is_on_them(): void
    {
        // Rice bought at ৳80 a kilo: a kacchi costs ৳16, three of them ৳48. Nobody below may read that.
        $order = $this->order(['kacchi' => 3], ['kind' => 'delivery', 'table_id' => null, 'customer_name' => 'Rahima', 'customer_mobile' => '01819345678']);
        Orders::send($order);
        $this->bill($order);
        $this->order(['dal' => 1]);
        Waste::write($this->business, ['day' => '2027-01-20', 'form_key' => (string) Str::uuid(), 'reason' => 'spoilt', 'dishes' => [['item_id' => $this->goods['kacchi'], 'qty' => '1']]], (string) $this->user->id);
        $this->assertGreaterThan(0, DB::table('rest_uses')->count());
        $use = Voucher::query()->where('voucher_type', 'dish_use')->firstOrFail();
        $pages = $this->pages();
        $may = [
            'waiter' => [['order.view', 'order.record'], ['rest_orders.index', 'rest_orders.show', 'rest_orders.create', 'rest_orders.more', 'rest_orders.day', 'rest_kitchen.print']],
            'cook' => [['kitchen.record'], ['rest_kitchen.index', 'rest_kitchen.print']],
            'buyer' => [['market.view', 'market.record'], ['rest_market.index', 'rest_market.create', 'rest_market.show', 'rest_market.list', 'rest_market.report', 'rest_waste.index', 'rest_waste.create', 'rest_waste.report']],
            'cashier' => [['bill.view', 'bill.record'], ['rest_bills.index', 'rest_bills.create', 'rest_bills.show', 'rest_bills.receipt', 'rest_bills.draft_again']],
        ];

        foreach ($may as $who => [$rights, $open]) {
            $this->only(array_map(fn ($r) => 'service.restaurant.'.$r, $rights));

            foreach ($pages as $name => $url) {
                $page = $this->get($url);
                $this->assertSame(in_array($name, $open, true), $page->status() !== 403, $who.' '.$name.' '.$page->status());

                if ($page->status() !== 200) {
                    continue;
                }

                $html = strip_tags((string) preg_replace('/<(script|style)\b.*?<\/\1>/su', '', (string) $page->getContent()));

                foreach (['৳১৬.০০', '৳৪৮.০০', '৳৮০.০০', '01819345678', '০১৮১৯৩৪৫৬৭৮', '+8801819345678', ...($who === 'cook' ? ['৳', 'Rahima'] : [])] as $secret) {
                    $this->assertStringNotContainsString($secret, substr($html, (int) strpos($html, $who === 'cook' ? 'রান্না' : '')), $who.' '.$name);
                }
            }

            foreach ([route('panel.dish_uses.index'), route('panel.rest_day.index'), route('panel.rest_day.index', ['export' => 'xlsx']), route('panel.vouchers.show', $use)] as $url) {
                $this->assertContains($this->get($url)->status(), [403, 404], $who.' '.$url);
            }
            // The first page and the list of reports: none of the day sheet, of recipes or of what was sold.
            $this->get(route('panel.home'))->assertOk()->assertDontSee('৳৪৮.০০')->assertDontSee('৳৬০০.০০')->assertDontSee(route('panel.rest_day.index'))->assertDontSee(route('panel.rest_recipes.index'));
            $reports = $this->get(route('panel.reports.index'));
            $reports->status() === 200 && $reports->assertDontSee(route('panel.rest_day.index'));
        }
    }

    public function test_names_with_code_in_them_run_on_no_page_and_no_paper(): void
    {
        $me = (string) $this->user->id;
        $bad = fn (string $n) => '<script>'.$n.'</script>"\'`{{7*7}}';
        $dish = MenuBook::add($this->business, ['name' => $bad('dish'), 'section_new' => $bad('part'), 'kind' => 'cooked', 'unit' => 'plate', 'note' => $bad('note'), 'sizes' => [['size' => 'full', 'price' => '50']]], $me);
        $item = (string) $dish->sizes()->value('item_id');
        $table = Tables::add($this->business, ['name' => $bad('table'), 'place' => $bad('place'), 'seats' => 2], $me);
        $waiter = Waiters::add($this->business, ['name' => $bad('waiter')], $me);
        $make = fn (array $more) => Orders::open($this->business, $more + ['waiter_id' => (string) $waiter->id, 'note' => $bad('say'), 'rows' => [['item_id' => $item, 'qty' => 2, 'note' => $bad('hot')]]], $me);
        $one = $make(['kind' => 'delivery', 'customer_name' => $bad('guest'), 'customer_mobile' => '01819345678', 'goes_to' => $bad('street')]);
        Orders::send($one);
        $this->bill($one);
        $two = $make(['kind' => 'table', 'table_id' => (string) $table->id]);
        Orders::send($two);
        Orders::cancelLine($two, $two->lines()->first(), 1, $bad('why'), true, $me);
        Markets::write($this->business, ['day' => '2027-01-20', 'form_key' => (string) Str::uuid(), 'account_id' => $this->cash(), 'who' => $bad('bazar'), 'bought_by' => $bad('buyer'), 'note' => $bad('paper'), 'loose' => [['words' => $bad('bag'), 'paisa' => 10_00]],
            'goods' => [['name' => $bad('fish'), 'qty' => '4', 'paisa' => 1600_00, 'unit_id' => (string) DB::table('units')->where('key', 'kg')->value('id'), 'new' => true]]], $me);
        tap((new RestBuyRow)->forceFill(['business_id' => $this->business->id, 'words' => $bad('list')]))->save();
        $seen = '';

        foreach ($this->pages() + ['menu' => route('panel.rest_menu.index'), 'prices' => route('panel.rest_menu.prices'), 'sections' => route('panel.rest_menu.sections'), 'print' => route('panel.rest_menu.print'), 'edit' => route('panel.rest_menu.edit', $dish), 'recipes' => route('panel.rest_recipes.index'), 'recipe' => route('panel.rest_recipes.show', $dish), 'cook' => route('panel.rest_recipes.edit', $dish),
            'tables' => route('panel.rest_tables.index'), 'table' => route('panel.rest_tables.edit', $table), 'waiters' => route('panel.rest_waiters.index'), 'waiter' => route('panel.rest_waiters.edit', $waiter), 'uses' => route('panel.dish_uses.index'), 'day' => route('panel.rest_day.index'), 'pos' => route('panel.pos.index')] as $name => $url) {
            $html = (string) $this->followingRedirects()->get($url)->assertOk()->getContent();
            $this->assertDoesNotMatchRegularExpression('/<script>(dish|part|note|table|place|waiter|say|hot|guest|street|why|bazar|buyer|paper|bag|fish|list)/', $html, $name);
            // Alpine works out no words of a name: an x- attribute that holds one has it as data.
            $this->assertDoesNotMatchRegularExpression('/\b(?:x-[a-z]+|@[a-z.]+|:[a-z]+)="[^"]*&lt;script/', $html, $name);
            $seen .= $html;
        }

        foreach (['dish', 'table', 'waiter', 'hot', 'why', 'guest', 'bazar', 'bag', 'fish', 'list'] as $n) {
            $this->assertMatchesRegularExpression('/(&lt;|\\\\u003C)script(&gt;|\\\\u003E)'.$n.'/', $seen, $n.' is on none of the pages');
        }
    }

    /** @return array<string, string> the pages of orders, kitchen, bills, market and waste */
    private function pages(): array
    {
        $open = (string) RestOrder::query()->where('state', 'open')->value('id');
        $market = (string) (RestMarket::query()->value('id') ?? Markets::write($this->business, ['day' => '2027-01-20', 'form_key' => (string) Str::uuid(), 'account_id' => $this->cash(), 'loose' => [['words' => 'Bags', 'paisa' => 10_00]]], (string) $this->user->id)->id);
        $bill = (string) RestBill::query()->value('id');

        return array_map(fn (array $r) => route('panel.'.$r[0], $r[1] ?? []), ['rest_orders.index' => ['rest_orders.index'], 'rest_orders.show' => ['rest_orders.show', $open], 'rest_orders.create' => ['rest_orders.create', ['kind' => 'parcel']], 'rest_orders.more' => ['rest_orders.more', $open], 'rest_orders.day' => ['rest_orders.day'],
            'rest_kitchen.index' => ['rest_kitchen.index'], 'rest_kitchen.print' => ['rest_kitchen.print', (string) RestSlip::query()->value('id')],
            'rest_bills.index' => ['rest_bills.index'], 'rest_bills.create' => ['rest_bills.create', $open], 'rest_bills.show' => ['rest_bills.show', $bill], 'rest_bills.receipt' => ['rest_bills.receipt', $bill], 'rest_bills.draft_again' => ['rest_bills.draft_again', $open],
            'rest_market.index' => ['rest_market.index'], 'rest_market.create' => ['rest_market.create'], 'rest_market.show' => ['rest_market.show', $market], 'rest_market.list' => ['rest_market.list'], 'rest_market.report' => ['rest_market.report'],
            'rest_waste.index' => ['rest_waste.index'], 'rest_waste.create' => ['rest_waste.create'], 'rest_waste.report' => ['rest_waste.report']]);
    }
}
