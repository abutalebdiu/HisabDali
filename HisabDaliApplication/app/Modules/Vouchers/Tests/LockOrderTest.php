<?php

namespace App\Modules\Vouchers\Tests;

use App\Models\Account;
use App\Models\Business;
use App\Models\ProductCategory;
use App\Models\Unit;
use App\Models\Voucher;
use App\Modules\Categories\Database\Seeders\ProductCategorySeeder;
use App\Modules\InputUse\Support\OutCosts;
use App\Modules\Items\Models\Item;
use App\Modules\Ledger\Support\BooksLock;
use App\Modules\Ledger\Support\BusinessBooks;
use App\Modules\Parties\Models\Party;
use App\Modules\Purchases\Support\PurchaseBook;
use App\Modules\Sales\Support\SalesBook;
use App\Modules\Sales\Support\SalesService;
use App\Modules\Stock\Support\Adjustments;
use App\Modules\Stock\Support\OpeningStock;
use App\Modules\Stock\Support\Stores;
use App\Modules\UnitConversions\Database\Seeders\UnitConversionSeeder;
use App\Modules\Vouchers\Support\Vouchers;
use Database\Seeders\UnitSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Batch 47: whoever writes in the books holds the business before the stock
 * and before the person, also when something is taken back (BooksLock). Four
 * people selling and cancelling at once ended in a deadlock every few presses
 * while reverse() had the stock first.
 */
class LockOrderTest extends TestCase
{
    use RefreshDatabase;

    private Business $b;

    private string $u;

    private Item $item;

    private string $store;

    private string $kg;

    private string $cash;

    private Party $party;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([UnitSeeder::class, UnitConversionSeeder::class, ProductCategorySeeder::class]);
        ['user' => $user, 'business' => $this->b] = $this->signInOwner('retail');
        $this->u = (string) $user->getKey();
        BusinessBooks::setUp($this->b);
        $this->store = (string) Stores::ensureDefault($this->b)->getKey();
        $this->kg = (string) Unit::where('key', 'kg')->value('id');
        $this->item = (new Item)->forceFill(['business_id' => $this->b->id, 'item_type' => 'goods', 'name' => 'মসুর ডাল', 'category_id' => ProductCategory::query()->value('id'), 'base_unit_id' => $this->kg, 'buy_price' => 80, 'sell_price' => 110, 'track_stock' => true, 'status' => Item::ACTIVE]);
        $this->item->save();
        OpeningStock::create($this->b, [['item_id' => $this->item->id, 'store_id' => $this->store, 'qty' => '100', 'unit_id' => $this->kg, 'rate' => '80']], $this->today(), userId: $this->u);
        $this->cash = (string) SalesBook::cashAccountId($this->b);
        $this->party = new Party(['name' => 'নাসির']);
        $this->party->business_id = $this->b->id;
        $this->party->save();
    }

    private function today(): string
    {
        return now('Asia/Dhaka')->toDateString();
    }

    private function sale(): Voucher
    {
        return SalesService::createSale($this->b, ['voucher_date' => $this->today(), 'party_id' => $this->party->id,
            'items' => [['item_id' => $this->item->id, 'stock_location_id' => $this->store, 'qty' => '2', 'unit_id' => $this->kg, 'rate' => '110']],
            'payments' => [['account_id' => $this->cash, 'amount' => '50']], 'confirm_below_cost' => '1'], $this->u)[0];
    }

    /** The rows that are held one after the other: tables of locking selects, and of the writes on the stock. @return list<string> */
    private function held(\Closure $do): array
    {
        $log = [];
        $on = true;
        DB::listen(function ($q) use (&$log, &$on) {
            if ($on && (preg_match('/^select .* from "(\w+)" .* for (no key update|update|share)$/s', $q->sql, $m) === 1 || preg_match('/^(?:insert into|update) "(item_costs|stock_balances)"/', $q->sql, $m) === 1)) {
                $log[] = ($m[2] ?? '') === 'share' ? $m[1].' shared' : $m[1];
            }
        });
        $do();
        $on = false;

        return array_values(array_unique($log));
    }

    private function assertBusinessFirst(array $held, string $what): void
    {
        $at = array_search('businesses', $held, true);
        $this->assertNotFalse($at, $what);
        $this->assertSame([], array_intersect(array_slice($held, 0, $at), ['item_costs', 'stock_balances', 'parties']), $what.': '.implode(', ', $held));
        $this->assertNotContains('businesses shared', $held, $what);
    }

    public function test_the_business_is_held_before_the_stock_whoever_writes_or_takes_back(): void
    {
        $sale = null;
        $this->assertBusinessFirst($held = $this->held(function () use (&$sale) { $sale = $this->sale(); }), 'sale');
        $this->assertContains('item_costs', $held);
        $this->assertBusinessFirst($held = $this->held(fn () => SalesService::reverseSale($sale, 'ভুল করে লেখা হয়েছিল')), 'sale taken back');
        $this->assertContains('item_costs', $held);
        $this->assertLessThan(array_search('businesses', $held, true), array_search('vouchers', $held, true), 'the voucher before the business, as a return has it');

        $sale = $this->sale();
        $line = SalesBook::lines($sale, 'item')->first();
        $back = null;
        $this->assertBusinessFirst($this->held(function () use (&$back, $sale, $line) {
            $back = SalesService::createReturn($this->b, $sale, ['voucher_date' => $this->today(), 'return_reason' => 'ভালো না', 'lines' => [$line->id => ['qty' => '1', 'stock_location_id' => $this->store]], 'refunds' => []], $this->u);
        }), 'return');
        $this->assertBusinessFirst($this->held(fn () => SalesService::reverseReturn($back, 'ভুল করে লেখা হয়েছিল')), 'return taken back');

        $count = null;
        $this->assertBusinessFirst($this->held(function () use (&$count) {
            $count = Adjustments::create($this->b, 'count', ['item_id' => $this->item->id, 'store_id' => $this->store, 'qty' => '90', 'unit_id' => $this->kg, 'date' => $this->today(), 'reason' => 'গুনে দেখা হলো'], userId: $this->u);
        }), 'count');
        $this->assertBusinessFirst($this->held(fn () => Adjustments::reverse($count, 'ভুল করে লেখা হয়েছিল', userId: $this->u)), 'count taken back');
    }

    public function test_a_purchase_and_money_to_a_supplier_hold_the_business_before_the_supplier(): void
    {
        $buy = null;
        $this->assertBusinessFirst($this->held(function () use (&$buy) {
            $buy = PurchaseBook::purchase($this->b, ['party_id' => $this->party->id, 'voucher_date' => $this->today(), 'lines' => [['item_id' => $this->item->id, 'qty' => '10', 'unit_id' => $this->kg, 'rate' => '28']], 'payments' => []], $this->u);
        }), 'purchase');

        $paid = null;
        $held = $this->held(function () use (&$paid) {
            $paid = PurchaseBook::payment($this->b, ['party_id' => $this->party->id, 'voucher_date' => $this->today(), 'payments' => [['account_id' => $this->cash, 'amount' => '100']]], $this->u);
        });
        $this->assertContains('parties', $held);
        $this->assertBusinessFirst($held, 'payment');
        $this->assertBusinessFirst($this->held(fn () => Vouchers::reverse($paid, 'ভুল করে লেখা হয়েছিল', $this->u)), 'payment taken back');
        $this->assertBusinessFirst($this->held(fn () => Vouchers::reverse($buy, 'ভুল করে লেখা হয়েছিল', $this->u)), 'purchase taken back');
    }

    public function test_a_corrected_voucher_never_only_shares_the_business(): void
    {
        $cost = (string) Account::withoutGlobalScope('business')->where('business_id', $this->b->id)->where('is_category', true)->where('account_type', 'expense')->where('requires_party', false)->value('id');
        $lines = fn (int $paisa) => [['line_kind' => 'account', 'account_id' => $cost, 'amount_paisa' => $paisa], ['line_kind' => 'payment', 'account_id' => $this->cash, 'amount_paisa' => $paisa]];
        $old = Vouchers::create($this->b, 'expense', ['voucher_date' => $this->today()], $lines(5000), $this->u);

        $this->assertBusinessFirst($this->held(fn () => Vouchers::correct($old, 'ভুল করে লেখা হয়েছিল', ['voucher_date' => $this->today()], $lines(7000), $this->u)), 'corrected');
    }

    /** Feed, fertiliser, oil, paper or coal out of the stock is counted before its voucher is written: the business first there too. */
    public function test_goods_used_hold_the_business_before_their_cost_is_worked_out(): void
    {
        $held = $this->held(fn () => DB::transaction(function () {
            $this->assertSame([16000], OutCosts::preview($this->b, [['item_id' => (string) $this->item->id, 'qty_base' => 2000]]));
            $this->sale();
        }));
        $this->assertBusinessFirst($held, 'goods used');
        $this->assertContains('item_costs', $held);
    }

    /** Batch 48: whoever takes a paper back never holds it while he waits for the business (tried with two real connections: before, one of the two was ended by PostgreSQL). */
    public function test_a_paper_and_its_business_are_taken_together_when_it_is_taken_back(): void
    {
        $cost = (string) Account::withoutGlobalScope('business')->where('business_id', $this->b->id)->where('is_category', true)->where('account_type', 'expense')->where('requires_party', false)->value('id');
        $v = Vouchers::create($this->b, 'expense', ['voucher_date' => $this->today()], [['line_kind' => 'account', 'account_id' => $cost, 'amount_paisa' => 5000], ['line_kind' => 'payment', 'account_id' => $this->cash, 'amount_paisa' => 5000]], $this->u);
        $sql = [];
        DB::listen(function ($q) use (&$sql) { preg_match('/from "(vouchers|businesses)".* (for (?:no key )?update.*)$/s', $q->sql, $m) === 1 && $sql[] = $m[1].' '.$m[2]; });
        Vouchers::reverse($v, 'ভুল করে লেখা হয়েছিল', $this->u);
        $this->assertSame(['vouchers for update skip locked', 'businesses for no key update skip locked'], array_slice($sql, 0, 2));
        $level = DB::transactionLevel();
        BooksLock::papers(['00000000-0000-7000-8000-000000000000'], [(string) $this->b->id]);
        $this->assertSame($level, DB::transactionLevel(), 'nothing is left open for a paper that is not there');

        try {
            Vouchers::reverse($v, 'ভুল করে লেখা হয়েছিল', $this->u);
            $this->fail('taken back twice');
        } catch (\App\Modules\Vouchers\Support\VoucherException $e) {
            $this->assertSame('already_reversed', $e->codeKey);
        }
    }

    public function test_the_one_whose_press_was_ended_for_the_other_reads_a_calm_sentence(): void
    {
        $dead = new \Illuminate\Database\QueryException('pgsql', 'select 1', [], new class('deadlock detected') extends \PDOException
        {
            protected $code = '40P01';
        });
        $this->assertSame(__('vouchers.errors.busy'), Vouchers::message($dead));
        $this->assertSame(__('vouchers.errors.busy'), Vouchers::message(new \Illuminate\Database\DeadlockException('deadlock detected', 0, $dead)));
        $this->assertNull(Vouchers::message(new \RuntimeException('something else')));

        // Also from a module whose page knows nothing of it; what was typed comes back, but no secret.
        \Illuminate\Support\Facades\Route::middleware('web')->post('/_busy', fn () => throw $dead);
        \Illuminate\Support\Facades\Route::middleware('web')->get('/_busy', fn () => throw $dead);
        $this->from('/here')->post('/_busy', ['words' => 'পাম্প', 'nid' => 'no', 'password' => 'no'])->assertRedirect('/here')->assertSessionHas('error', __('vouchers.errors.busy'));
        $this->assertSame(['words' => 'পাম্প'], array_diff_key((array) session('_old_input'), ['_token' => 1]));
        $this->get('/_busy')->assertStatus(500);
        $this->postJson('/_busy')->assertStatus(500);
    }

    public function test_a_new_customer_is_written_with_the_business_in_the_hand(): void
    {
        // Batch 51: a repair and a used phone of the same shop, each with a new customer, take the business first and the list of customers next.
        $order = [];
        DB::listen(function ($q) use (&$order) {
            preg_match('/from "businesses".* (for .*)$/s', $q->sql, $m) === 1 && $order[] = 'business '.$m[1];
            str_contains($q->sql, 'advisory') && str_starts_with((string) ($q->bindings[0] ?? ''), 'tailor.customer') && $order[] = 'customers';
            str_starts_with($q->sql, 'insert into "parties"') && $order[] = 'party';
        });
        DB::transaction(fn () => \App\Modules\TailorMeasures\Support\Customers::of($this->b, ['name' => 'দুই নম্বর', 'mobile' => '+8801683386002']));
        $this->assertSame(['business for no key update', 'customers', 'party'], array_slice($order, 0, 3));

        // A lock on a business is the lock of the books: it never waits for a customer somebody else is just writing (batch 47 for the vouchers, now for every module).
        $order = [];
        DB::transaction(fn () => Business::query()->whereKey($this->b->getKey())->lockForUpdate()->first());
        $this->assertSame(['business for no key update'], $order);
    }

    public function test_several_businesses_are_taken_in_the_order_of_their_ids(): void
    {
        $sql = [];
        DB::listen(function ($q) use (&$sql) { $sql[] = $q->sql; });
        BooksLock::take((string) $this->b->id, (string) $this->b->id, '00000000-0000-7000-8000-000000000000');

        $this->assertSame(['select "id" from "businesses" where "id" in (?, ?) order by "id" asc for no key update'], $sql);
    }
}
