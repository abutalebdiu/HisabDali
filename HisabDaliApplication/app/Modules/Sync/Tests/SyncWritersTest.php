<?php

namespace App\Modules\Sync\Tests;

use App\Models\Account;
use App\Models\Business;
use App\Models\BusinessModule;
use App\Models\ProductCategory;
use App\Models\Unit;
use App\Models\Voucher;
use App\Modules\Categories\Database\Seeders\ProductCategorySeeder;
use App\Modules\Items\Models\Item;
use App\Modules\Ledger\Support\BusinessBooks;
use App\Modules\Meters\Models\MeterReading;
use App\Modules\Meters\Support\Meters;
use App\Modules\ModuleRegistry\Database\Seeders\PlatformModuleSeeder;
use App\Modules\ModuleRegistry\Support\ModuleCatalog;
use App\Modules\Parties\Models\Party;
use App\Modules\Stock\Models\StockLocation;
use App\Modules\Stock\Support\OpeningStock;
use App\Modules\Stock\Support\Stores;
use App\Modules\Sync\Models\SyncFailure;
use App\Modules\Sync\Support\SyncEntities;
use App\Modules\Sync\Support\SyncGate;
use App\Modules\Sync\Support\Writers\SyncWriter;
use App\Modules\UnitConversions\Database\Seeders\UnitConversionSeeder;
use Database\Seeders\UnitSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * M25.05 POST /panel/api/sync/push through SyncInbox to the built-in
 * writers and into the tables: product, store, meter reading and every
 * voucher type a phone may push, with the web form's body, the phone's id
 * kept, a repeat answered as a duplicate, and a reverse by the phone's id.
 * Written by hand (22 Dec 2026, sync fix); not run in the build box (no
 * vendor/). Parties are in SyncPushTest and SyncInboxTest, POS bills in
 * Pos\Tests\PosOfflineTest.
 */
class SyncWritersTest extends TestCase
{
    use RefreshDatabase;

    private Business $business;

    private string $ownerId;

    private string $store;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->seed([PlatformModuleSeeder::class, UnitSeeder::class, UnitConversionSeeder::class, ProductCategorySeeder::class]);
        ModuleCatalog::flush();
        SyncEntities::flush();
        SyncGate::flush();

        ['user' => $user, 'business' => $this->business] = $this->signInOwner('retail');
        $this->ownerId = (string) $user->getKey();
        BusinessBooks::setUp($this->business);
        foreach (['M09', 'M10', 'M11', 'M12', 'M13'] as $module) {
            BusinessModule::updateOrCreate(['business_id' => $this->business->getKey(), 'module' => $module], ['enabled' => true]);
        }
        $this->store = (string) Stores::ensureDefault($this->business)->id;
    }

    // ---------------------------------------------------------------- helpers

    private function change(string $entity, array $data, string $op = 'create', array $extra = []): array
    {
        return $extra + ['entity' => $entity, 'op' => $op, 'client_uuid' => (string) Str::uuid7(), 'client_time' => now()->toIso8601String(), 'data' => $data];
    }

    private function push(array ...$changes): TestResponse
    {
        return $this->postJson(route('panel.api_sync_push'), ['changes' => $changes])->assertOk();
    }

    /** Push a voucher, check it is saved once with the phone's id, and return it. */
    private function voucher(string $type, array $data): Voucher
    {
        $change = $this->change('voucher', ['voucher_type' => $type] + $data + ['voucher_date' => $this->today()]);

        $this->push($change)->assertJsonPath('results.0.error', null)->assertJsonPath('results.0.status', 'applied');
        $this->push($change)->assertJsonPath('results.0.status', 'duplicate')->assertJsonPath('results.0.replayed', true);

        $saved = Voucher::withoutGlobalScopes()->where('business_id', $this->business->getKey())->where('client_uuid', $change['client_uuid'])->get();
        $this->assertCount(1, $saved);
        $this->assertSame($type, $saved[0]->voucher_type);
        $this->assertSame('app', $saved[0]->origin);
        $this->assertSame($this->ownerId, (string) $saved[0]->created_by);

        return $saved[0];
    }

    private function countVouchers(string $type): int
    {
        return Voucher::withoutGlobalScopes()->where('business_id', $this->business->getKey())->where('voucher_type', $type)->count();
    }

    private function today(): string
    {
        return now('Asia/Dhaka')->toDateString();
    }

    private function account(string $code): string
    {
        return (string) Account::withoutGlobalScope('business')->where('business_id', $this->business->getKey())->where('code', $code)->value('id');
    }

    private function kg(): string
    {
        return (string) Unit::where('key', 'kg')->value('id');
    }

    private function party(string $name, string $role): Party
    {
        $party = new Party(['name' => $name]);
        $party->forceFill(['business_id' => $this->business->getKey()])->save();
        $party->roles()->create(['role_key' => $role]);

        return $party;
    }

    /** A product with 100 kg in the main store at ৳80. */
    private function item(): Item
    {
        $item = new Item;
        $item->forceFill([
            'business_id' => $this->business->getKey(), 'item_type' => 'goods', 'name' => 'মসুর ডাল',
            'category_id' => ProductCategory::query()->value('id'), 'base_unit_id' => $this->kg(),
            'buy_price' => 80, 'sell_price' => 110, 'track_stock' => true, 'status' => Item::ACTIVE,
        ])->save();
        OpeningStock::create($this->business, [['item_id' => $item->id, 'store_id' => $this->store, 'qty' => '100', 'unit_id' => $this->kg(), 'rate' => '80']],
            $this->today(), userId: $this->ownerId);

        return $item;
    }

    private function saleLines(Item $item, string $qty = '10'): array
    {
        return [['item_id' => (string) $item->id, 'stock_location_id' => $this->store, 'qty' => $qty, 'unit_id' => $this->kg(), 'rate' => '110']];
    }

    // ---------------------------------------------------------------- the contract

    public function test_every_built_in_writer_answers_the_call_sync_inbox_makes(): void
    {
        $call = array_map(fn (\ReflectionParameter $p) => ltrim((string) $p->getType(), '?'), (new \ReflectionMethod(SyncWriter::class, '__invoke'))->getParameters());
        $this->assertSame(['string', Business::class, \App\Models\User::class, 'array', 'string', \Illuminate\Database\Eloquent\Model::class], $call);

        foreach (['party', 'item', 'location_proposal', 'stock_location', 'asset', 'operation', 'voucher', 'activity', 'harvest', 'meter_reading'] as $entity) {
            $this->assertInstanceOf(SyncWriter::class, SyncEntities::writer($entity), $entity);
        }
    }

    // ---------------------------------------------------------------- masters

    public function test_a_product_is_made_changed_and_archived_from_the_phone(): void
    {
        $create = $this->change('item', [
            'item_type' => 'goods', 'name' => 'মিনিকেট চাল', 'category_id' => ProductCategory::query()->value('id'), 'base_unit_id' => $this->kg(),
            'buy_price' => '৬২', 'sell_price' => '68', 'track_stock' => true, 'opening_qty' => '৫০০', 'low_stock_qty' => '20',
        ]);
        $id = $create['client_uuid'];

        $version = $this->push($create)->assertJsonPath('results.0.error', null)->assertJsonPath('results.0.status', 'applied')
            ->assertJsonPath('results.0.server_id', $id)->json('results.0.version');
        $this->push($create)->assertJsonPath('results.0.status', 'duplicate');

        $item = Item::withoutGlobalScopes()->findOrFail($id);
        $this->assertSame(1, $version);
        $this->assertEquals(62.0, (float) $item->buy_price);
        $this->assertEquals(500.0, $item->stockQty());

        // Only what changed is sent; the rest stays.
        $version = $this->push($this->change('item', ['sell_price' => '৭০'], 'update', ['record_id' => $id, 'base_version' => $version, 'base_values' => ['sell_price' => '68']]))
            ->assertJsonPath('results.0.error', null)->assertJsonPath('results.0.status', 'applied')->json('results.0.version');
        $item = Item::withoutGlobalScopes()->findOrFail($id);
        $this->assertSame(2, $version);
        $this->assertEquals(70.0, (float) $item->sell_price);
        $this->assertEquals(62.0, (float) $item->buy_price);
        $this->assertEquals(20.0, (float) $item->low_stock_qty);

        $this->push($this->change('item', ['status' => 'archived'], 'update', ['record_id' => $id, 'base_version' => $version]))
            ->assertJsonPath('results.0.action', 'archive')->assertJsonPath('results.0.status', 'applied');
        $this->assertSame(Item::ARCHIVED, Item::withoutGlobalScopes()->findOrFail($id)->status);
    }

    public function test_a_store_and_a_meter_reading_keep_the_phones_id(): void
    {
        $store = $this->change('stock_location', ['name' => 'পেছনের গুদাম', 'kind' => 'own_store']);
        $this->push($store)->assertJsonPath('results.0.error', null)->assertJsonPath('results.0.status', 'applied');
        $this->assertSame('পেছনের গুদাম', StockLocation::withoutGlobalScopes()->where('client_uuid', $store['client_uuid'])->sole()->name);

        $meter = Meters::save($this->business, null, [
            'name' => 'দোকানের মিটার', 'utility' => 'electricity', 'meter_no' => null, 'kind' => 'postpaid', 'parent_meter_id' => null, 'unit' => 'kwh',
            'unit_price' => '8.5000', 'fixed_charge_paisa' => 0, 'vat_percent' => '0.00', 'recurring_bill_id' => null, 'active' => true,
        ], $this->ownerId);
        $reading = $this->change('meter_reading', ['meter_id' => (string) $meter->getKey(), 'reading_on' => $this->today(), 'reading_value' => '১২৩৪৫']);
        $this->push($reading)->assertJsonPath('results.0.error', null)->assertJsonPath('results.0.status', 'applied');
        // Nothing but the phone's id is known there: the delete finds the record by it.
        $this->assertSame(1, MeterReading::withoutGlobalScopes()->where('client_uuid', $reading['client_uuid'])->count());
        $this->push($this->change('meter_reading', [], 'delete', ['record_id' => $reading['client_uuid']]))->assertJsonPath('results.0.status', 'applied');
        $this->assertSame(0, MeterReading::withoutGlobalScopes()->where('client_uuid', $reading['client_uuid'])->count());
    }

    // ---------------------------------------------------------------- vouchers

    public function test_an_expense_and_an_income_take_the_web_forms_body(): void
    {
        $supplier = $this->party('মজিদ', 'supplier');

        $expense = $this->voucher('expense', [
            'party_id' => (string) $supplier->id,
            'lines' => [['account_id' => $this->account('5130'), 'amount' => '১৫০০', 'description' => 'ব্যাগ কেনা']],
            'payments' => [['account_id' => $this->account('1010'), 'amount' => '500']],
        ]);
        $this->assertSame(150000, (int) $expense->total_paisa);
        $this->assertSame(50000, (int) $expense->paid_paisa);

        $income = $this->voucher('income', [
            'lines' => [['account_id' => $this->account('4090'), 'amount' => '300.50']], 'paid_in_full' => true, 'full_account_id' => $this->account('1010'),
        ]);
        $this->assertSame(30050, (int) $income->total_paisa);
        $this->assertSame(30050, (int) $income->paid_paisa);
    }

    public function test_a_sale_its_collection_and_its_return(): void
    {
        $item = $this->item();
        $buyer = $this->party('নাসির', 'customer');

        $sale = $this->voucher('sale', ['party_id' => (string) $buyer->id, 'items' => $this->saleLines($item), 'payments' => [['account_id' => $this->account('1010'), 'amount' => '100']]]);
        $this->assertSame(110000, (int) $sale->total_paisa);

        $collection = $this->voucher('collection', ['party_id' => (string) $buyer->id, 'payments' => [['account_id' => $this->account('1010'), 'amount' => '৪০০']]]);
        $this->assertSame(40000, (int) $collection->total_paisa);

        // The phone knows the sale by its own id.
        $line = (string) $sale->lines()->where('line_kind', 'item')->value('id');
        $return = $this->voucher('sale_return', ['sale_id' => $sale->client_uuid, 'return_reason' => 'ভেজা মাল ফেরত', 'lines' => [$line => ['qty' => '২']]]);
        $this->assertSame(22000, (int) $return->total_paisa);
        $this->assertSame((string) $sale->id, (string) $return->ref_voucher_id);
    }

    /** Batch 21 (M13.20): written on a day of a closed period, posted on the first open day like the other types (BR-POST-08). */
    public function test_entries_dated_in_a_closed_period_are_posted_late(): void
    {
        $item = $this->item();
        $buyer = $this->party('নাসির', 'customer');
        $sale = $this->voucher('sale', ['party_id' => (string) $buyer->id, 'items' => $this->saleLines($item)]);
        $this->assertNotContains('posted_late', $sale->flags);
        $old = now('Asia/Dhaka')->subDays(3)->toDateString();
        $first = now('Asia/Dhaka')->subDay()->toDateString();
        $this->business->refresh()->forceFill(['lock_date' => now('Asia/Dhaka')->subDays(2)->toDateString()])->save();
        // The sale returned was made before the return, so it is dated on the same old day.
        \Illuminate\Support\Facades\DB::table('vouchers')->where('id', $sale->id)->update(['voucher_date' => $old]);

        $line = (string) $sale->lines()->where('line_kind', 'item')->value('id');
        $pay = [['account_id' => $this->account('1010'), 'amount' => '100']];
        $late = [
            $this->voucher('sale', ['voucher_date' => $old, 'party_id' => (string) $buyer->id, 'items' => $this->saleLines($item, '5'), 'payments' => $pay]),
            $this->voucher('collection', ['voucher_date' => $old, 'party_id' => (string) $buyer->id, 'payments' => $pay]),
            $this->voucher('sale_return', ['voucher_date' => $old, 'sale_id' => (string) $sale->id, 'return_reason' => 'ভেজা মাল ফেরত', 'lines' => [$line => ['qty' => '1']]]),
            $this->voucher('expense', ['voucher_date' => $old, 'lines' => [['account_id' => $this->account('5130'), 'amount' => '200']], 'payments' => [['account_id' => $this->account('1010'), 'amount' => '200']]]),
            $this->voucher('income', ['voucher_date' => $old, 'lines' => [['account_id' => $this->account('4090'), 'amount' => '300']], 'payments' => [['account_id' => $this->account('1010'), 'amount' => '300']]]),
        ];

        foreach ($late as $voucher) {
            $entry = \App\Models\JournalEntry::withoutGlobalScopes()->findOrFail($voucher->journal_entry_id);
            $this->assertSame([$old, $first, true, $old], [$voucher->voucher_date->toDateString(), $entry->entry_date->toDateString(), $entry->posted_late, $entry->written_on->toDateString()], $voucher->voucher_type);
            $this->assertContains('posted_late', $voucher->flags);
        }

        // Goods really sold on the phone are kept and marked, not refused.
        $short = $this->voucher('sale', ['party_id' => (string) $buyer->id, 'items' => $this->saleLines($item, '500')]);
        $this->assertEquals(500.0, (float) $short->lines()->where('line_kind', 'item')->value('qty'));
    }

    public function test_a_purchase_a_supplier_payment_a_transfer_and_owner_money(): void
    {
        $item = $this->item();
        $supplier = $this->party('জামাল হক', 'supplier');

        $purchase = $this->voucher('purchase', [
            'party_id' => (string) $supplier->id, 'pay_mode' => 'none', 'store_id' => $this->store,
            'lines' => [['item_id' => (string) $item->id, 'qty' => '১০', 'unit_id' => $this->kg(), 'rate' => '80']],
        ]);
        $this->assertSame([80000, 0], [(int) $purchase->total_paisa, (int) $purchase->paid_paisa]);

        $payment = $this->voucher('supplier_payment', ['party_id' => (string) $supplier->id, 'payments' => [['account_id' => $this->account('1010'), 'amount' => '300']]]);
        $this->assertSame(30000, (int) $payment->total_paisa);

        $transfer = $this->voucher('account_transfer', ['from_account_id' => $this->account('1010'), 'to_account_id' => $this->account('1030'), 'amount' => '১০০০', 'charge_amount' => '১৫']);
        $this->assertSame([100000, 1500], [(int) $transfer->total_paisa, $transfer->chargesPaisa()]);

        $in = $this->voucher('owner_money', ['direction' => 'in', 'account_id' => $this->account('1010'), 'amount' => '5000']);
        $this->assertSame(500000, (int) $in->total_paisa);

        // A pair of vouchers in two businesses is made online.
        $this->push($this->change('voucher', ['voucher_type' => 'owner_money', 'voucher_date' => $this->today(), 'direction' => 'other_business', 'account_id' => $this->account('1010'), 'amount' => '1']))
            ->assertJsonPath('results.0.error_code', 'UNSUPPORTED_ACTION');
    }

    public function test_a_voucher_is_reversed_by_the_phones_id_once(): void
    {
        $expense = $this->change('voucher', [
            'voucher_type' => 'expense', 'voucher_date' => $this->today(), 'lines' => [['account_id' => $this->account('5130'), 'amount' => '200']],
            'paid_in_full' => true, 'full_account_id' => $this->account('1010'),
        ]);
        $reverse = $this->change('voucher', ['reason' => 'ভুল দামে লেখা হয়েছিল'], 'delete', ['record_id' => $expense['client_uuid'], 'depends_on' => [$expense['client_uuid']]]);

        $this->push($expense, $reverse)
            ->assertJsonPath('results.0.status', 'applied')
            ->assertJsonPath('results.1.error', null)->assertJsonPath('results.1.action', 'reverse')->assertJsonPath('results.1.status', 'applied');
        $this->assertSame(Voucher::REVERSED, Voucher::withoutGlobalScopes()->where('client_uuid', $expense['client_uuid'])->sole()->status);

        // Another phone reverses it too.
        $this->push($this->change('voucher', ['reason' => 'ভুল দামে লেখা হয়েছিল'], 'delete', ['record_id' => $expense['client_uuid']]))
            ->assertJsonPath('results.0.error_code', 'INVALID_TRANSITION');
    }

    public function test_the_forms_rules_and_keys_hold_for_a_pushed_voucher(): void
    {
        $item = $this->item();

        // A walk-in with a due, no lines, and a type made only online.
        $this->push(
            $this->change('voucher', ['voucher_type' => 'sale', 'voucher_date' => $this->today(), 'items' => $this->saleLines($item)]),
            $this->change('voucher', ['voucher_type' => 'expense', 'voucher_date' => $this->today()]),
            $this->change('voucher', ['voucher_type' => 'opening_balance', 'voucher_date' => $this->today()]),
        )->assertJsonPath('results.0.error_code', 'VALIDATION_FAILED')
            ->assertJsonPath('results.1.error_code', 'VALIDATION_FAILED')
            ->assertJsonPath('results.2.error_code', 'UNSUPPORTED_ACTION');
        $this->assertSame(0, $this->countVouchers('sale') + $this->countVouchers('expense'));
        $this->assertSame(0, SyncFailure::withoutGlobalScopes()->count());

        // Keys only services may give are dropped.
        $sale = $this->voucher('sale', [
            'items' => $this->saleLines($item), 'payments' => [['account_id' => $this->account('1010'), 'amount' => '1100']],
            'extra_meta' => ['outlet_id' => 'x'], 'extra_flags' => ['posted_late'], 'number' => 'X-1',
        ]);
        $this->assertArrayNotHasKey('outlet_id', $sale->meta);
        $this->assertNotContains('posted_late', $sale->flags);
        $this->assertNotSame('X-1', $sale->number);

        // A viewer may not push one.
        $this->signInStaff($this->business, 'viewer');
        $this->push($this->change('voucher', ['voucher_type' => 'sale', 'voucher_date' => $this->today(), 'items' => $this->saleLines($item)]))
            ->assertJsonPath('results.0.error_code', 'FORBIDDEN');
        $this->assertSame(1, $this->countVouchers('sale'));
    }
}
