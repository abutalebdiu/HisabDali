<?php

namespace App\Modules\Repairs\Tests;

use App\Models\Business;
use App\Models\BusinessModule;
use App\Models\ProductCategory;
use App\Models\Role;
use App\Models\Unit;
use App\Models\User;
use App\Modules\Categories\Database\Seeders\ProductCategorySeeder;
use App\Modules\EntityTypes\Database\Seeders\EntityTypeSeeder;
use App\Modules\Items\Models\Item;
use App\Modules\Items\Support\ItemBook;
use App\Modules\Ledger\Support\BusinessBooks;
use App\Modules\ModuleRegistry\Database\Seeders\PlatformModuleSeeder;
use App\Modules\ModuleRegistry\Support\ModuleCatalog;
use App\Modules\Parties\Models\Party;
use App\Modules\Repairs\Models\RepairBill;
use App\Modules\Repairs\Models\RepairTicket;
use App\Modules\Repairs\Support\RepairException;
use App\Modules\Repairs\Support\RepairMoney;
use App\Modules\Repairs\Support\Steps;
use App\Modules\Repairs\Support\Tickets;
use App\Modules\Sales\Support\SalesBook;
use App\Modules\UnitConversions\Database\Seeders\UnitConversionSeeder;
use App\Support\Access\CurrentBusiness;
use Database\Seeders\UnitSeeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

/**
 * M63 A phone shop with a repair table for the tests: call setUpRepairs() in
 * setUp(). It is Saturday 26 December 2026, 11:00 in Dhaka. Ten displays in
 * the store, bought at ৳800, sold at ৳1,200. Names, mobiles and numbers are
 * invented. Added by hand (batch 38).
 */
trait RepairSetup
{
    protected Business $shop;

    protected User $owner;

    protected string $by;

    protected string $cash;

    protected Item $display;

    protected Party $rahim;

    protected function setUpRepairs(): void
    {
        $this->withoutVite();
        Http::preventStrayRequests();
        $this->clock('2026-12-26 11:00');
        $this->seed([PlatformModuleSeeder::class, EntityTypeSeeder::class, UnitSeeder::class, UnitConversionSeeder::class, ProductCategorySeeder::class]);
        ModuleCatalog::flush();
        ['user' => $this->owner, 'business' => $this->shop] = $this->signInOwner('electronics');
        BusinessBooks::setUp($this->shop);

        foreach (['M63', 'M09', 'M12', 'M14', 'M34', 'M41'] as $module) {
            BusinessModule::query()->updateOrCreate(['business_id' => $this->shop->getKey(), 'module' => $module], ['enabled' => true]);
        }

        $this->shop->unsetRelations();
        $this->by = (string) $this->owner->getKey();
        $this->cash = (string) SalesBook::cashAccountId($this->shop);
        $party = new Party(['name' => 'রহিম উদ্দিন', 'mobile' => '+8801711556688']);
        $party->forceFill(['business_id' => $this->shop->getKey()])->save();
        $party->roles()->create(['role_key' => 'customer']);
        $this->rahim = $party;
        $this->display = ItemBook::create(['item_type' => 'goods', 'name' => 'ডিসপ্লে A১২', 'name_en' => 'Display A12', 'category_id' => ProductCategory::query()->where('key', 'other')->value('id'), 'base_unit_id' => (string) Unit::query()->where('key', 'piece')->value('id'), 'track_stock' => true, 'buy_price' => '800', 'sell_price' => '1200', 'opening_qty' => '10', 'opening_rate' => '800']);
    }

    protected function clock(string $dhaka): void
    {
        Carbon::setTestNow(Carbon::parse($dhaka, 'Asia/Dhaka')->utc());
    }

    /** A phone of রহিম উদ্দিন; without a price the shop says "after a look". */
    protected function ticket(array $more = []): RepairTicket
    {
        return Tickets::create($this->shop, $more + ['party_id' => (string) $this->rahim->getKey(), 'kind' => 'phone', 'model' => 'Samsung A12', 'fault' => 'ডিসপ্লে ভাঙা', 'form_key' => (string) Str::uuid()], $this->by);
    }

    protected function steps(RepairTicket $ticket, int $times): RepairTicket
    {
        for ($i = 0; $i < $times; $i++) {
            Steps::step($ticket, $ticket->step, $this->by);
        }

        return $ticket;
    }

    /** With a price told at the counter, so three presses make it ready. */
    protected function readyTicket(array $more = []): RepairTicket
    {
        return $this->steps($this->ticket($more + ['price_paisa' => 200000]), 3);
    }

    protected function give(RepairTicket $ticket, array $data = []): RepairBill
    {
        return RepairMoney::handBack($ticket, $data + ['form_key' => (string) Str::uuid()], $this->by);
    }

    /** @return array{0: int, 1: int, 2: int} all, paid, left in taka */
    protected function sums(RepairTicket $ticket): array
    {
        $m = RepairMoney::figures($ticket->refresh());

        return [intdiv($m['total'], 100), intdiv($m['paid'], 100), intdiv($m['due'], 100)];
    }

    /** Debits less credits of an account, of one party when given, in paisa. */
    protected function balance(string $code, ?string $partyId = null): int
    {
        return (int) DB::table('ledger_lines')->join('accounts', 'accounts.id', '=', 'ledger_lines.account_id')->where('accounts.business_id', $this->shop->getKey())->where('accounts.code', $code)->when($partyId, fn ($q) => $q->where('ledger_lines.party_id', $partyId))->sum(DB::raw('ledger_lines.debit - ledger_lines.credit'));
    }

    /** All income accounts together, as a positive number of paisa. */
    protected function income(): int
    {
        return (int) DB::table('ledger_lines')->join('accounts', 'accounts.id', '=', 'ledger_lines.account_id')->where('accounts.business_id', $this->shop->getKey())->where('accounts.code', 'like', '4%')->sum(DB::raw('ledger_lines.credit - ledger_lines.debit'));
    }

    protected function refused(string $reason, \Closure $do): void
    {
        try {
            $do();
        } catch (RepairException $e) {
            $this->assertSame($reason, $e->reason);
            $this->assertStringNotContainsString('errors.', $e->userMessage());

            return;
        }

        $this->fail('Not refused: '.$reason);
    }

    protected function asOwner(): void
    {
        $this->actingAs($this->owner)->withSession([CurrentBusiness::SESSION_KEY => $this->shop->getKey()]);
        $this->freshAccess();
        $this->openBusinessAs($this->owner, $this->shop);
    }

    /** A helper of this shop with just these rights signs in. @param list<string> $keys */
    protected function only(array $keys): User
    {
        $user = $this->signInStaff($this->shop, 'data_entry');
        $role = Role::query()->withoutGlobalScopes()->where('business_id', $this->shop->getKey())->where('key', 'data_entry')->firstOrFail();
        DB::table('role_permissions')->where('role_id', $role->getKey())->delete();

        foreach ($keys as $key) {
            DB::table('role_permissions')->insert(['id' => (string) Str::uuid(), 'role_id' => $role->getKey(), 'permission' => $key]);
        }

        $this->freshAccess();

        return $user;
    }

    /** Opens, and no word of these pages is missing. */
    protected function clean(TestResponse $page): TestResponse
    {
        $page->assertOk();
        $this->assertSame(0, preg_match('/(?<![\w.\/])(repairs|repair_faults|repair_sms|ui)\.[a-z_]+(\.[a-z_0-9]+)*(?![\w(\/])/', (string) preg_replace('/(href|action|src|for|id|name|formaction)="[^"]*"/', '', (string) $page->getContent()), $m), $m[0] ?? '');

        return $page;
    }
}
