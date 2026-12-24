<?php

namespace App\Modules\Funds\Tests;

use App\Models\Asset;
use App\Models\BusinessModule;
use App\Models\ProductCategory;
use App\Models\Unit;
use App\Models\Voucher;
use App\Modules\Categories\Database\Seeders\ProductCategorySeeder;
use App\Modules\Depreciation\Support\DepreciationSettings;
use App\Modules\Funds\Models\Fund;
use App\Modules\Instalments\Models\InstalmentPlan;
use App\Modules\Items\Models\Item;
use App\Modules\Ledger\Support\SystemAccounts;
use App\Modules\RecurringBills\Support\Bills;
use App\Modules\RecurringBills\Support\BillScheduler;
use App\Modules\Stock\Support\Stores;
use App\Modules\UnitConversions\Database\Seeders\UnitConversionSeeder;
use Database\Seeders\UnitSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * M48.05 The fund on the forms of other modules: the money leaves the right
 * fund, a fund that is short is told at the box, zakat for something else is
 * asked, and a business without funds sees nothing new. Added by hand (batch 30).
 */
class FundFormsTest extends TestCase
{
    use FundSetup;
    use RefreshDatabase;

    private Fund $building;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpFunds();

        foreach (['M33', 'M12', 'M11'] as $module) {
            BusinessModule::query()->updateOrCreate(['business_id' => $this->mosque->getKey(), 'module' => $module], ['enabled' => true]);
        }

        $this->mosque->refresh();
        $this->asMosqueOwner();
        $this->building = $this->fund(Fund::BUILDING);
        $this->came(5000, $this->building);
    }

    /** @param array<string, mixed> $more @return array<string, mixed> */
    private function category(string $code, string $amount, array $more = []): array
    {
        return $more + ['_form' => '1', 'voucher_date' => '2026-12-23', 'paid_in_full' => '1', 'full_account_id' => $this->account('1010'), 'lines' => [['account_id' => $this->account($code), 'amount' => $amount]], 'fund_id' => (string) $this->building->getKey()];
    }

    private function withoutFollowing(): void
    {
        $this->followRedirects = false;
    }

    public function test_costs_and_income_and_the_voucher_page_and_paper(): void
    {
        $this->get(route('panel.expenses.create'))->assertOk()->assertSee('name="fund_id"', false)->assertSee('সাধারণ ফান্ড')->assertSee('নির্মাণ');
        $this->post(route('panel.expenses.store'), $this->category('5160', '১২০০'))->assertSessionHasNoErrors();
        $this->assertSame([3800, 0], [$this->has($this->building), $this->has()]);
        $voucher = Voucher::query()->where('voucher_type', 'expense')->sole();
        $words = 'ফান্ড: নির্মাণ';
        $this->get(route('panel.expenses.show', $voucher))->assertOk()->assertSee($words);
        $this->get(route('panel.vouchers.show', $voucher))->assertOk()->assertSee($words);
        $this->get(route('panel.vouchers.print', $voucher))->assertOk()->assertSee($words);

        $this->post(route('panel.incomes.store'), $this->category('4090', '২০০'))->assertSessionHasNoErrors();
        $this->assertSame(4000, $this->has($this->building));

        // Too much: told at the fund, nothing written, what was typed is still there.
        $this->from(route('panel.expenses.create'))->followingRedirects()->post(route('panel.expenses.store'), $this->category('5160', '৪০০১'))->assertOk()->assertSee('id="fund_id_error"', false)->assertSee('নির্মাণ-এ এত টাকা নেই')->assertSee('selected>নির্মাণ', false);
        $this->withoutFollowing();
        $this->assertSame(4000, $this->has($this->building));

        // No fund named: the general one.
        $this->post(route('panel.expenses.store'), ['fund_id' => ''] + $this->category('5160', '50'))->assertSessionHasNoErrors();
        $this->assertSame(-50, $this->has());
        $this->get(route('panel.expenses.create'))->assertDontSee('fund_sure');
    }

    public function test_zakat_for_something_else_is_asked_first(): void
    {
        $zakat = $this->fund();
        $this->came(1000, $zakat);
        SystemAccounts::ensure($this->mosque, '5978');
        $data = ['fund_id' => (string) $zakat->getKey()] + $this->category('5110', '300');

        $this->from(route('panel.expenses.create'))->followingRedirects()->post(route('panel.expenses.store'), $data)->assertOk()->assertSee('একজন আলেমের কাছে জেনে নিন')->assertSee('name="fund_sure"', false);
        $this->withoutFollowing();
        $this->assertSame(1000, $this->has($zakat));
        $this->post(route('panel.expenses.store'), $data + ['fund_sure' => '1'])->assertSessionHasNoErrors();
        $this->assertSame(700, $this->has($zakat));

        // Giving zakat needs no such yes, and neither does zakat that comes in.
        $this->post(route('panel.expenses.store'), ['fund_id' => (string) $zakat->getKey()] + $this->category('5978', '200'))->assertSessionHasNoErrors();
        $this->post(route('panel.incomes.store'), ['fund_id' => (string) $zakat->getKey()] + $this->category('4090', '100'))->assertSessionHasNoErrors();
        $this->assertSame(600, $this->has($zakat));
    }

    public function test_a_transfer_takes_only_its_charge_from_the_fund(): void
    {
        $this->get(route('panel.transfers.create'))->assertOk()->assertSee('name="fund_id"', false);
        $send = fn (string $charge) => $this->from(route('panel.transfers.create'))->post(route('panel.transfers.store'), ['voucher_date' => '2026-12-23', 'from_account_id' => $this->account('1010'), 'to_account_id' => $this->account('1030'), 'amount' => '১০০০', 'charge_amount' => $charge, 'charge_paid_from_account_id' => $this->account('1030'), 'token' => (string) Str::uuid7(), 'fund_id' => (string) $this->building->getKey()]);
        $send('১৫')->assertSessionHasNoErrors();
        $this->assertSame(4985, $this->has($this->building));
        $send('4990')->assertSessionHasErrors('fund_id');
        $this->assertSame([4985, 0], [$this->has($this->building), $this->has()]);
    }

    public function test_a_regular_bill_is_paid_from_a_fund(): void
    {
        $bill = Bills::save($this->mosque, null, ['name' => 'মাইক ভাড়া', 'bill_kind' => 'other', 'expense_account_id' => $this->account('5160'), 'party_id' => null, 'frequency' => 'monthly', 'interval_days' => null, 'day_of_month' => 20, 'month_of_year' => null, 'starts_on' => '2026-12-01', 'ends_on' => null, 'amount_kind' => 'fixed', 'amount_paisa' => 80000, 'estimated_paisa' => null, 'due_after_days' => 7, 'remind_before_days' => 3, 'auto_create' => 'draft', 'payment_account_id' => $this->account('1010'), 'active' => true], $this->mosqueUserId);
        BillScheduler::run('2026-12-23');
        $run = $bill->runs()->firstOrFail();
        $this->get(route('panel.recurring_bills.runs.pay', $run))->assertOk()->assertSee('name="fund_id"', false);
        $this->post(route('panel.recurring_bills.runs.pay.store', $run), ['amount' => '৮০০', 'paid_on' => '2026-12-23', 'payment_account_id' => $this->account('1010'), 'fund_id' => (string) $this->building->getKey()])->assertSessionHasNoErrors();
        $this->assertSame([4200, 0], [$this->has($this->building), $this->has()]);
    }

    public function test_a_supplier_and_a_customer(): void
    {
        $shop = $this->person('সিমেন্টের দোকান', null, ['supplier', 'customer']);
        $pay = fn (string $amount) => ['party_id' => (string) $shop->getKey(), 'voucher_date' => '2026-12-23', 'payments' => [['account_id' => $this->account('1010'), 'amount' => $amount]], 'confirm_advance' => '1', 'fund_id' => (string) $this->building->getKey()];
        $this->get(route('panel.supplier_payments.create', ['party' => $shop->getKey()]))->assertOk()->assertSee('name="fund_id"', false);
        $this->post(route('panel.supplier_payments.store'), $pay('২০০০'))->assertSessionHasNoErrors();
        $this->assertSame([3000, 0], [$this->has($this->building), $this->has()]);
        $this->post(route('panel.supplier_payments.store'), $pay('৩০০১'))->assertSessionHasErrors('fund_id');
        $this->get(route('panel.purchases.create'))->assertOk()->assertSee('name="fund_id"', false);
        $this->get(route('panel.collections.create', ['party' => $shop->getKey()]))->assertOk()->assertSee('name="fund_id"', false);
    }

    public function test_goods_bought_and_the_purchase_put_right(): void
    {
        $this->seed([UnitSeeder::class, UnitConversionSeeder::class, ProductCategorySeeder::class]);
        $kg = Unit::where('key', 'kg')->value('id');
        $item = (new Item)->forceFill(['business_id' => $this->mosque->getKey(), 'item_type' => 'goods', 'name' => 'রড', 'category_id' => ProductCategory::query()->value('id'), 'base_unit_id' => $kg, 'buy_price' => 90, 'sell_price' => 90, 'track_stock' => true]);
        $item->save();
        $form = fn (string $qty) => ['voucher_date' => '2026-12-23', 'store_id' => Stores::ensureDefault($this->mosque)->getKey(), 'lines' => [['item_id' => $item->getKey(), 'qty' => $qty, 'unit_id' => $kg, 'rate' => '100']], 'pay_mode' => 'full', 'payments' => [['account_id' => $this->account('1010')]]];
        $this->post(route('panel.purchases.store'), $form('৫০') + ['fund_id' => (string) $this->building->getKey()])->assertSessionHasNoErrors();
        $this->assertSame([0, 0], [$this->has($this->building), $this->has()]);
        $old = Voucher::query()->where('voucher_type', 'purchase')->sole();
        $this->get(route('panel.purchases.correct', $old))->assertOk()->assertSee('selected>নির্মাণ', false);

        // The fund is empty while both halves are written; the new one keeps the fund although the form did not send it.
        $this->post(route('panel.purchases.correct_store', $old), $form('৪০') + ['reason' => 'পরিমাণ ভুল লেখা হয়েছিল'])->assertSessionHasNoErrors();
        $this->assertSame([1000, 0], [$this->has($this->building), $this->has()]);
        $this->post(route('panel.purchases.store'), $form('১১') + ['fund_id' => (string) $this->building->getKey()])->assertSessionHasErrors('fund_id');
    }

    /** A single payment locks its fund and then the business. Whoever writes more than one thing does the same, or two people would wait for each other for ever. */
    public function test_funds_are_locked_before_the_business(): void
    {
        $other = $this->fund(Fund::ORPHAN);
        SystemAccounts::ensure($this->mosque, '3050');
        $gift = $this->came(700, $this->building);
        $sql = [];
        \Illuminate\Support\Facades\DB::listen(function ($q) use (&$sql) {
            if (preg_match('/from "(funds|businesses)".* for (?:no key update|update|share)/', $q->sql, $m)) {
                $sql[] = str_contains($q->sql, '"id"') && ! str_contains($q->sql, 'order by "id"') || str_contains($q->sql, '"id" in') ? $m[1] : 'all '.$m[1];
            }
        });
        $lines = [['line_kind' => 'account', 'account_id' => $this->account('4020'), 'amount_paisa' => 70000, 'side' => 'credit'], ['line_kind' => 'payment', 'account_id' => $this->account('1010'), 'amount_paisa' => 70000, 'side' => 'debit']];
        \App\Modules\Vouchers\Support\Vouchers::correct($gift, 'এতিমদের টাকা ছিল', ['voucher_date' => '2026-12-10', 'fund_id' => (string) $other->getKey()], $lines, $this->mosqueUserId);
        $this->assertSame([5000, 700], [$this->has($this->building), $this->has($other)]);
        // All of them at once, before anything of the business.
        $this->assertSame('all funds', $sql[0]);
        $this->assertContains('businesses', $sql);

        $sql = [];
        \Illuminate\Support\Facades\DB::transaction(fn () => \App\Modules\Depreciation\Support\Books::lock($this->mosque));
        $this->assertSame(['all funds', 'businesses'], $sql);
    }

    public function test_petty_cash_to_staff_comes_back_to_its_fund(): void
    {
        $man = $this->person('সুমন', null, ['worker']);
        $this->get(route('panel.staff_cash.advance'))->assertOk()->assertSee('name="fund_id"', false);
        $this->post(route('panel.staff_cash.advance.store'), ['party_id' => (string) $man->getKey(), 'amount' => '২,০০০', 'from_account_id' => $this->account('1010'), 'given_on' => '2026-12-22', 'purpose' => 'রড কেনা', 'fund_id' => (string) $this->building->getKey()])->assertSessionHasNoErrors();
        $this->assertSame([3000, 0], [$this->has($this->building), $this->has()]);
        $advance = Voucher::query()->where('voucher_type', 'staff_advance')->sole();
        $this->post(route('panel.staff_cash.settle.store', $advance), ['lines' => [['account_id' => $this->account('5160'), 'amount' => '১৫০০', 'note' => 'রড']], 'returned_amount' => '৫০০', 'extra_paid' => '', 'return_account_id' => $this->account('1010'), 'settled_on' => '2026-12-23', 'full' => '1'])->assertSessionHasNoErrors();
        $this->assertSame([3500, 0], [$this->has($this->building), $this->has()]);
    }

    public function test_an_asset_put_in_the_books_from_a_fund(): void
    {
        DepreciationSettings::save($this->mosque, ['start_on' => '2026-07-01']);
        $asset = new Asset(['name' => 'আইপিএস', 'asset_type' => 'machine', 'status' => 'active']);
        $asset->forceFill(['business_id' => $this->mosque->getKey(), 'code' => 'MC-1', 'purchase_date' => '2026-12-20'])->save();
        $this->get(route('panel.depreciation.books.create', $asset))->assertOk()->assertSee('name="fund_id"', false);
        $send = fn (string $cost) => $this->post(route('panel.depreciation.books.store', $asset), ['form_key' => (string) Str::uuid(), 'way' => 'now', 'cost' => $cost, 'paid' => $cost, 'payment_account_id' => $this->account('1010'), 'bought_on' => '2026-12-20', 'used_from' => '', 'method' => 'none', 'confirmed' => '1', 'fund_id' => (string) $this->building->getKey()]);
        $send('৬০০০')->assertSessionHasErrors('fund_id');
        $send('৪০০০')->assertSessionHasNoErrors();
        $this->assertSame([1000, 0], [$this->has($this->building), $this->has()]);
    }

    public function test_a_thing_bought_on_instalments_from_a_fund(): void
    {
        $shop = $this->person('জেনারেটরের দোকান', null, ['supplier']);
        $data = ['asset_mode' => 'new', 'asset_type' => 'equipment', 'asset_name' => 'জেনারেটর', 'party_id' => (string) $shop->getKey(), 'bought_on' => '2026-12-20', 'price' => '৫০০০', 'down' => '১০০০', 'pay_account_id' => $this->account('1010'), 'instalment' => '১০০০', 'count' => '৪', 'freq' => 'monthly', 'every' => '1', 'first_due_on' => '2027-01-20', 'remind_before_days' => '5', 'key' => (string) Str::uuid7(), 'fund_id' => (string) $this->building->getKey()];
        $send = fn (array $more) => $this->from(route('panel.instalments.create'))->post(route('panel.instalments.store'), $more + $data);
        $seen = $send(['step' => 'look'])->assertSessionHasNoErrors()->getSession()->get('quote');
        $send(['step' => 'save', 'seen' => $seen['sign']])->assertSessionHasNoErrors();
        $this->assertSame([4000, 0], [$this->has($this->building), $this->has()]);

        $plan = InstalmentPlan::query()->sole();
        $url = route('panel.instalments.show', $plan);
        // The next one is proposed out of the same fund.
        $this->get($url)->assertOk()->assertSee('selected>নির্মাণ', false);
        $this->from($url)->post(route('panel.instalments.pay', $plan), ['amount' => '১০০০', 'account_id' => $this->account('1010'), 'voucher_date' => '2026-12-22', 'key' => (string) Str::uuid7(), 'fund_id' => (string) $this->building->getKey()])->assertSessionHasNoErrors();
        $this->assertSame([3000, 0], [$this->has($this->building), $this->has()]);
    }

    public function test_a_business_without_funds_sees_nothing_new(): void
    {
        $this->signInOwner('grocery');

        foreach (['panel.expenses.create', 'panel.incomes.create', 'panel.transfers.create', 'panel.staff_cash.advance', 'panel.purchases.create'] as $page) {
            $this->get(route($page))->assertOk()->assertDontSee('fund_id', false);
        }

        // A mosque that keeps nothing apart: neither.
        $this->signInOwner('mosque');
        $this->get(route('panel.expenses.create'))->assertOk()->assertDontSee('fund_id', false);
    }
}
