<?php

namespace App\Modules\FactoryCosts\Tests;

use App\Models\Membership;
use App\Models\Voucher;
use App\Modules\FactoryCosts\Support\Costs;
use App\Modules\FactoryCosts\Support\FactoryCostException;
use App\Modules\FactoryCosts\Support\ProductCosts;
use App\Modules\FactoryOrders\Models\FactoryOrder;
use App\Modules\FactoryOrders\Support\FactoryRuns;
use App\Modules\FactoryOrders\Support\Orders;
use App\Modules\IncomeExpense\Support\CategoryVouchers;
use App\Modules\Items\Models\Item;
use App\Modules\Vouchers\Support\Vouchers;
use App\Modules\WorkWages\Support\Entries;
use App\Modules\WorkWages\Tests\WorkSetup;
use App\Support\Access\CurrentBusiness;
use Closure;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** M70.04 What a piece costs, in the workshop of WorkSetup: a bucket takes half a kilo of grain at ৳100. Added by hand (batch 42). */
class FactoryCostsTest extends TestCase
{
    use RefreshDatabase;
    use WorkSetup {
        clean as cleanFactory;
    }

    /** @param array<string, mixed> $more */
    private function cost(int $taka, string $kind = 'power', ?FactoryOrder $order = null, array $more = []): Voucher
    {
        // The accounts to pay from are those of the open business, as on the page.
        CurrentBusiness::set($this->business, Membership::query()->withoutGlobalScopes()->where('business_id', $this->business->id)->where('user_id', $this->by)->first());

        return Costs::write($this->business, $more + ['form_key' => (string) Str::uuid(), 'kind' => $kind, 'paisa' => $taka * 100, 'day' => '2027-01-14', 'order' => $order?->id, 'pay' => 'now', 'account_id' => $this->cash], $this->by);
    }

    /** @return array<string, mixed> */
    private function row(string $good, ?string $from = null, ?string $to = null): array
    {
        return collect(ProductCosts::report($this->business, $from, $to)['products'])->first(fn (array $r) => (string) $r['item']->id === $this->goods[$good]) ?? [];
    }

    private function expense(string $where, array $with = []): int
    {
        return (int) DB::table('ledger_lines as l')->join('ledger_entries as e', 'e.id', '=', 'l.entry_id')->join('vouchers as v', 'v.id', '=', 'e.voucher_id')->join('accounts as a', 'a.id', '=', 'l.account_id')->where('l.business_id', $this->business->id)->where('a.account_type', 'expense')->whereRaw($where, $with)->selectRaw('coalesce(sum(l.debit - l.credit), 0) as n')->value('n');
    }

    private function refusedWith(Closure $do): ?string
    {
        try {
            $do();
        } catch (FactoryCostException $e) {
            $this->assertStringNotContainsString('.errors.', $e->userMessage());

            return $e->reason;
        }

        return null;
    }

    private function clean(TestResponse $page): TestResponse
    {
        $this->cleanFactory($page);
        $this->assertSame(0, preg_match('/(?<![\w.\/])(factory_costs|work_wages)\.[a-z_]+(\.[a-z_0-9]+)*(?![\w(\/])/', (string) $page->getContent(), $m), $m[0] ?? '');

        return $page;
    }

    /** Two orders of buckets and one of mugs, with wages reckoned and not, and costs of an order and of the whole factory. @return array{0: FactoryOrder, 1: FactoryOrder, 2: FactoryOrder} */
    private function workshop(): array
    {
        $this->bom('mug', '10', ['grain' => ['1', 'kg']]);
        [$one, $two, $mugs] = [$this->order('bucket', 100), $this->order('bucket', 50), $this->order('mug', 100)];
        $this->make($one, 40, 0, [], '2027-01-10');
        $this->make($one, 40, 10, [], '2027-01-12');
        $this->make($two, 30, 0, [], '2027-01-13');
        $this->make($mugs, 0, 5, [], '2027-01-13');
        $this->make($mugs, 60, 0, [], '2027-01-14');
        $this->rate(2);
        $this->work($this->karim, ['operation_id' => (string) $one->operation_id, 'item_id' => $this->goods['bucket'], 'qty' => '80', 'day' => '2027-01-12']);
        $this->work($this->rahim, ['operation_id' => (string) $two->operation_id, 'item_id' => $this->goods['bucket'], 'qty' => '30', 'day' => '2027-01-13']);
        // Sweeping: for no product. Handles of mugs: a product, no order.
        $this->work($this->karim, ['qty' => '25', 'step' => 'Sweeping']);
        $this->work($this->karim, ['item_id' => $this->goods['mug'], 'qty' => '10']);
        $this->reckon([$this->karim], ['add' => 700, 'add_words' => 'tea']);
        $this->cost(330, 'repair', $one);
        $this->cost(1000);
        $this->cost(501, 'rent');

        return [$one, $two, $mugs];
    }

    public function test_a_piece_costs_materials_wages_and_other_costs_and_the_sums_are_those_of_the_ledger(): void
    {
        [$one, $two] = $this->workshop();
        // Materials: 120 buckets handled at 50 = 6000; the ten spoilt are carried by the good. Wages 160 reckoned, 60 not yet. Repair 330.
        $row = $this->row('bucket');
        $this->assertSame([110000, 10000, 600000, 0, 16000, 6000, 33000, 0, 655000], array_map(fn (string $k) => $row[$k], ['good', 'spoilt', 'materials', 'waste', 'wages', 'open', 'others', 'shared', 'total']));
        $this->assertSame(5955, $row['one']); // 6550 / 110
        // Mugs: 5 all spoilt (50) and 60 good at 10; 20 of wages without an order.
        $mug = $this->row('mug');
        $this->assertSame([60000, 5000, 60000, 5000, 2000, 0, 67000], array_map(fn (string $k) => $mug[$k], ['good', 'spoilt', 'materials', 'waste', 'wages', 'others', 'total']));

        $r = ProductCosts::report($this->business);
        $this->assertSame([5000, 0, 700, 150100, ['power' => 100000, 'rent' => 50100], 155800, 0], [$r['common']['wages'], $r['common']['open'], $r['common']['hand'], $r['common']['others'], $r['common']['kinds'], $r['pool'], $r['shared']]);
        // To the paisa what the books have: wages, materials that became goods, waste, and other costs.
        $this->assertSame($this->net('5140'), $r['sums']['wages'] + $r['common']['wages'] + $r['common']['hand']);
        $this->assertSame($this->net('5230'), $r['sums']['waste']);
        $this->assertSame((int) DB::table('voucher_lines as l')->join('vouchers as v', 'v.id', '=', 'l.voucher_id')->where('v.voucher_type', 'factory_run')->where('v.status', 'posted')->whereRaw("l.meta->>'side' = 'in'")->sum('l.amount_paisa'), $r['sums']['materials']);
        $this->assertSame($this->expense("v.voucher_type = 'expense'"), $r['sums']['others'] + $r['common']['others']);

        // By order, the same as the wages module says.
        $wages = Entries::byOperation($this->business, [(string) $one->operation_id, (string) $two->operation_id]);
        [$a, $b] = [ProductCosts::order($this->business, $one), ProductCosts::order($this->business, $two)];
        $this->assertSame([[$a['wages'], $a['open']], [$b['wages'], $b['open']]], array_map(fn (array $w) => [$w['reckoned'], $w['open']], array_values($wages)));
        $this->assertSame([449000 + 50000, 5613 + 625], [$a['total'], $a['one']]);
        $this->assertSame([156000, 5200, 0], [$b['total'], $b['one'], $b['others']]);
        $this->assertSame($row['total'], $a['total'] + $b['total']);

        $p = ProductCosts::product($this->business, Item::query()->findOrFail($this->goods['bucket']));
        $this->assertSame([(string) $one->id, (string) $two->id, 15000, 15000 - 5955, 5455], [(string) $p['dearest']['order']->id, (string) $p['cheapest']['order']->id, $p['sell'], $p['left'], $p['store']]);
        $this->assertSame([5000, 6250], array_column(array_values(collect($p['orders'])->first(fn (array $o) => $o['order']->is($one))['list']), 'one'));
        $this->assertSame(2000, ProductCosts::product($this->business, Item::query()->findOrFail($this->goods['mug']))['without']['wages']);
    }

    public function test_common_costs_are_shared_only_when_the_factory_says_how_and_to_the_last_paisa(): void
    {
        $this->workshop();
        $this->assertSame(ProductCosts::NONE, ProductCosts::sharing($this->business));

        // By worth 6000 : 600, by pieces 110 : 60.
        foreach ([ProductCosts::WORTH => [141636, 14164], ProductCosts::PIECES => [100812, 54988]] as $how => $parts) {
            ProductCosts::setSharing($this->business, $how);
            $r = ProductCosts::report($this->business->fresh());
            $this->assertSame([$parts, 155800, 155800], [array_column($r['products'], 'shared'), $r['pool'], $r['shared']]);
        }

        $this->assertSame(['none', 'worth'], DB::table('audit_logs')->where('event', 'commerce.factory.cost.sharing')->orderBy('created_at')->orderBy('id')->limit(1)->get()->map(fn ($r) => json_decode($r->changes, true)['share'])->first());
        // Days in which nothing was made: there is nothing to carry it.
        $this->cost(100, 'fuel', null, ['day' => '2027-01-02']);
        $r = ProductCosts::report($this->business, '2027-01-02', '2027-01-02');
        $this->assertSame([[], 10000, 0], [$r['products'], $r['pool'], $r['shared']]);
    }

    public function test_only_the_days_asked_for_count_and_what_is_taken_back_is_gone(): void
    {
        [$one] = $this->workshop();
        $row = $this->row('bucket', '2027-01-12', '2027-01-13');
        $this->assertSame([70000, 400000, 16000, 6000, 0], [$row['good'], $row['materials'], $row['wages'], $row['open'], $row['others']]);
        $this->assertSame([], $this->row('bucket', '2027-01-01', '2027-01-05'));
        Costs::undo(Costs::list($this->business, null, null, (string) $one->operation_id)->sole(), 'wrong', $this->by);
        $run = $one->runs()->orderBy('day')->first();
        FactoryRuns::undo($run, 'written wrongly', $this->by);
        $row = $this->row('bucket');
        $this->assertSame([70000, 400000, 0], [$row['good'], $row['materials'], $row['others']]);
    }

    public function test_an_order_without_a_good_piece_or_a_rate_says_so(): void
    {
        $order = $this->order('bucket', 10);
        $this->make($order, 0, 4);
        $this->work($this->karim, ['operation_id' => (string) $order->operation_id, 'item_id' => $this->goods['bucket'], 'qty' => '4']);
        $c = ProductCosts::order($this->business, $order);
        $this->assertSame([null, 20000, 0, 1, 20000], [$c['one'], $c['waste'], $c['open'], $c['unrated'], $c['total']]);
        $this->clean($this->get(route('panel.factory_costs.order', $order)))->assertSee(__('factory_costs.no_good'))->assertSee('১টা কাজের মজুরি');
    }

    public function test_a_cost_is_an_ordinary_expense_paid_or_owed_and_written_once(): void
    {
        $order = $this->order('bucket', 10);
        $this->make($order, 10);
        Orders::finish($order, null);
        $key = (string) Str::uuid();
        // The bill of the mechanic comes when the order is over.
        $one = $this->cost(300, 'repair', $order, ['form_key' => $key, 'pay' => 'owed', 'who' => 'Salam Mechanic']);
        $this->assertSame((string) $one->id, (string) $this->cost(300, 'repair', $order, ['form_key' => $key, 'pay' => 'owed', 'who' => 'Salam Mechanic'])->id);
        $this->assertSame([30000, -30000, 'expense', (string) $order->operation_id], [$this->net('5160'), $this->net('2010'), $one->voucher_type, (string) $one->operation_id]);
        $this->assertSame([0, 0, 0], [$this->net('5180'), $this->net('5956'), $this->net('5100')]);
        $this->cost(10, 'fuel');
        $this->cost(20, 'pack');
        $this->cost(30, 'rent');
        $this->assertSame([1000, 2000, 3000], [$this->net('5180'), $this->net('5956'), $this->net('5100')]);
        $this->assertSame('who', $this->refusedWith(fn () => $this->cost(1, 'power', null, ['pay' => 'owed'])));
        $this->assertSame('heading', $this->refusedWith(fn () => $this->cost(1, 'other')));
        $this->assertSame('account', $this->refusedWith(fn () => $this->cost(1, 'power', null, ['account_id' => (string) Str::uuid()])));
        $off = $this->order('bucket', 5);
        Orders::cancel($off, 'not wanted');
        $this->assertSame('order', $this->refusedWith(fn () => $this->cost(1, 'power', $off)));
        // An expense that names the order on the common page counts for the order; one without it is told of, not counted.
        $heading = DB::table('accounts')->where('business_id', $this->business->id)->where('code', '5290')->value('id');
        $line = fn (int $paisa) => ['voucher_date' => '2027-01-14', 'lines' => [['account_id' => $heading, 'amount_paisa' => $paisa]], 'payments' => [['account_id' => $this->cash, 'amount_paisa' => $paisa]]];
        CategoryVouchers::record($this->business, 'expense', ['operation_id' => (string) $order->operation_id] + $line(500), $this->by);
        CategoryVouchers::record($this->business, 'expense', $line(700), $this->by);
        $this->assertSame([30500, 700], [ProductCosts::order($this->business, $order)['others'], ProductCosts::report($this->business)['elsewhere']]);
    }

    public function test_the_pages_in_bangla(): void
    {
        [$one] = $this->workshop();
        $page = $this->clean($this->get(route('panel.factory_costs.index', ['period' => 'all'])))->assertSee('৳৫৯.৫৫')->assertSee(__('factory_costs.common.left'))->assertSee('Bucket');
        $this->assertStringNotContainsString('Karim', (string) $page->getContent());
        $this->post(route('panel.factory_costs.sharing'), ['share' => 'x'])->assertSessionHasErrors('share');
        $this->post(route('panel.factory_costs.sharing'), ['share' => 'pieces'])->assertSessionHasNoErrors();
        $this->clean($this->get(route('panel.factory_costs.index', ['period' => 'all'])))->assertSee(__('factory_costs.common.done'));
        $this->clean($this->get(route('panel.factory_costs.show', $this->goods['bucket'])))->assertSee(__('factory_costs.show.dearest'))->assertSee('৳১৫০');
        $this->clean($this->get(route('panel.factory_costs.order', $one)))->assertSee('Grain')->assertSee('৳৩৩০')->assertSee(__('factory_costs.twice'));
        $this->clean($this->get(route('panel.factory_costs.create', ['kind' => 'power', 'order' => $one->id])))->assertSee('value="'.$one->id.'" selected', false);
        $form = ['form_key' => (string) Str::uuid(), 'kind' => 'power', 'sum' => '১,২৫০.৫০', 'day' => '২০২৭-০১-১৪', 'order' => (string) $one->id, 'pay' => 'now', 'account_id' => $this->cash, 'words' => 'ডিসেম্বরের বিল'];

        foreach (['sum' => '০', 'kind' => 'x', 'account_id' => '', 'pay' => ''] as $field => $bad) {
            $this->post(route('panel.factory_costs.store'), [$field => $bad] + $form)->assertSessionHasErrors($field);
        }
        $this->post(route('panel.factory_costs.store'), $form)->assertSessionHasNoErrors()->assertRedirect(route('panel.factory_costs.costs'));
        $this->clean($this->get(route('panel.factory_costs.costs')))->assertSee('ডিসেম্বরের বিল')->assertSee('৳১,২৫০.৫০');
        $this->assertSame(33000 + 125050, ProductCosts::order($this->business, $one)['others']);
        $cost = Costs::list($this->business)->where('total_paisa', 125050)->sole();
        $this->post(route('panel.factory_costs.undo', $cost), ['why' => 'twice'])->assertSessionHasNoErrors();
        $this->assertSame(33000, ProductCosts::order($this->business, $one)['others']);
        // From the page of the order and of the list of materials there is a way here; no word of a next step is left.
        $this->clean($this->get(route('panel.factory_orders.show', $one)))->assertSee(route('panel.factory_costs.order', $one))->assertDontSee('পরের ধাপে');
        $this->clean($this->get(route('panel.factory_orders.report')))->assertSee('panel/factory_costs?', false);
    }

    public function test_every_page_in_english_and_every_file(): void
    {
        [$one] = $this->workshop();

        foreach ([['index', ['period' => 'all']], ['index', []], ['show', [$this->goods['bucket']]], ['show', [$this->goods['handle']]], ['order', [$one]], ['costs', []], ['create', []]] as [$page, $with]) {
            $this->english(route('panel.factory_costs.'.$page, $with));
        }
        ProductCosts::setSharing($this->business, ProductCosts::WORTH);

        foreach (['all', 'this_month'] as $period) {
            foreach (['xlsx', 'csv', 'pdf'] as $format) {
                $this->get(route('panel.factory_costs.index', ['period' => $period, 'export' => $format]))->assertOk();
            }
        }
    }

    public function test_who_may_see_and_write_and_another_business(): void
    {
        [$one] = $this->workshop();
        $cost = Costs::list($this->business)->first();
        // Production without the key of costs: neither the link nor a sum of wages.
        $this->only(['commerce.factory.order.view', 'core.purchase.purchase.view']);
        $this->clean($this->get(route('panel.factory_orders.show', $one)))->assertDontSee('panel/factory_costs');

        foreach (['index' => [], 'costs' => [], 'create' => [], 'show' => [$this->goods['bucket']], 'order' => [$one]] as $page => $with) {
            $this->get(route('panel.factory_costs.'.$page, $with))->assertForbidden();
        }
        // Who writes only: the form, no sums.
        $this->only(['commerce.factory.cost.record']);
        $this->clean($this->get(route('panel.factory_costs.create')))->assertDontSee(route('panel.factory_costs.costs'));
        $this->post(route('panel.factory_costs.store'), ['form_key' => (string) Str::uuid(), 'kind' => 'power', 'sum' => '5', 'day' => '2027-01-14', 'pay' => 'now', 'account_id' => $this->cash])->assertRedirect(route('panel.factory_costs.create'));
        $this->post(route('panel.factory_costs.sharing'), ['share' => 'worth'])->assertForbidden();
        $this->post(route('panel.factory_costs.undo', $cost), ['why' => 'wrong'])->assertSessionHas('error');
        $this->only(['commerce.factory.cost.view']);
        $this->clean($this->get(route('panel.factory_costs.order', $one)))->assertDontSee('Grain')->assertDontSee(route('panel.factory_costs.create'));
        $this->get(route('panel.factory_costs.create'))->assertForbidden();

        [, $theirs] = $this->owner('factory');
        $this->factoryOn($theirs);
        $this->get(route('panel.factory_costs.order', $one))->assertNotFound();
        $this->get(route('panel.factory_costs.show', $this->goods['bucket']))->assertNotFound();
        $this->post(route('panel.factory_costs.undo', $cost), ['why' => 'wrong'])->assertNotFound();
        $this->get(route('panel.factory_costs.index', ['period' => 'all']))->assertOk()->assertDontSee('Bucket');
    }

    /** Its button stays with a cost that is put right on the common page of expenses, so it is still in the list here. */
    public function test_a_cost_put_right_on_the_common_page_stays_in_the_list(): void
    {
        $order = $this->order('bucket', 10);
        $power = $this->cost(400, 'power', $order);
        [$header, $lines] = CategoryVouchers::build('expense', ['voucher_date' => '2027-01-14', 'operation_id' => $order->operation_id, 'lines' => [['account_id' => $power->lines()->where('line_kind', 'account')->value('account_id'), 'amount_paisa' => 45000]], 'payments' => [['account_id' => $this->cash, 'amount_paisa' => 45000]]]);
        Vouchers::correct($power, 'the bill said more', $header, $lines, $this->by);
        $this->assertSame([45000], Costs::list($this->business, null, null, (string) $order->operation_id)->where('status', Voucher::POSTED)->pluck('total_paisa')->map(intval(...))->all());
    }
}
