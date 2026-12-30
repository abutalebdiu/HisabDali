<?php

namespace App\Modules\GarageBills\Tests;

use App\Models\Business;
use App\Models\BusinessModule;
use App\Models\ProductCategory;
use App\Models\Role;
use App\Models\Unit;
use App\Models\User;
use App\Modules\Categories\Database\Seeders\ProductCategorySeeder;
use App\Modules\EntityTypes\Database\Seeders\EntityTypeSeeder;
use App\Modules\GarageBills\Models\GarageBill;
use App\Modules\GarageBills\Models\GarageOutsidePart;
use App\Modules\GarageBills\Support\GarageBillException;
use App\Modules\GarageBills\Support\JobMoney;
use App\Modules\GarageBills\Support\OutsideParts;
use App\Modules\GarageJobs\Models\GarageJob;
use App\Modules\GarageJobs\Models\GarageJobLine;
use App\Modules\GarageJobs\Support\Consents;
use App\Modules\GarageJobs\Support\Jobs;
use App\Modules\GarageJobs\Support\Lines;
use App\Modules\GarageJobs\Support\Steps;
use App\Modules\Items\Models\Item;
use App\Modules\Items\Support\ItemBook;
use App\Modules\Ledger\Support\BusinessBooks;
use App\Modules\ModuleRegistry\Database\Seeders\PlatformModuleSeeder;
use App\Modules\ModuleRegistry\Support\ModuleCatalog;
use App\Modules\Sales\Support\SalesBook;
use App\Modules\UnitConversions\Database\Seeders\UnitConversionSeeder;
use App\Support\Access\CurrentBusiness;
use Database\Seeders\UnitSeeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

/**
 * M84 A garage for the tests: call setUpGarage() in setUp(). It is Saturday
 * 26 December 2026, 11:00 in Dhaka. Ten brake shoes in the store, bought at
 * ৳200, sold at ৳350. Names, mobiles and numbers are invented. Added by hand
 * (batch 47).
 */
trait BillSetup
{
    protected Business $garage;

    protected User $owner;

    protected string $by;

    protected string $cash;

    protected Item $shoe;

    protected function setUpGarage(): void
    {
        $this->withoutVite();
        Http::preventStrayRequests();
        $this->clock('2026-12-26 11:00');
        $this->seed([PlatformModuleSeeder::class, EntityTypeSeeder::class, UnitSeeder::class, UnitConversionSeeder::class, ProductCategorySeeder::class]);
        ModuleCatalog::flush();
        ['user' => $this->owner, 'business' => $this->garage] = $this->signInOwner('garage');
        BusinessBooks::setUp($this->garage);

        foreach (['M84', 'M09', 'M12', 'M34', 'M41'] as $module) {
            BusinessModule::query()->updateOrCreate(['business_id' => $this->garage->getKey(), 'module' => $module], ['enabled' => true]);
        }

        $this->garage->unsetRelations();
        $this->by = (string) $this->owner->getKey();
        $this->cash = (string) SalesBook::cashAccountId($this->garage);
        $this->shoe = ItemBook::create(['item_type' => 'goods', 'name' => 'ব্রেক শু', 'name_en' => 'Brake shoe', 'category_id' => ProductCategory::query()->where('key', 'other')->value('id'), 'base_unit_id' => (string) Unit::query()->where('key', 'piece')->value('id'), 'track_stock' => true, 'buy_price' => '200', 'sell_price' => '350', 'opening_qty' => '10', 'opening_rate' => '200']);
    }

    protected function clock(string $dhaka): void
    {
        Carbon::setTestNow(Carbon::parse($dhaka, 'Asia/Dhaka')->utc());
    }

    /** A motorcycle is taken in. */
    protected function job(array $more = []): GarageJob
    {
        static $n = 10;

        return Jobs::open($this->garage, $more + ['reg_no' => 'ঢাকা মেট্রো-ল ১১-২২'.++$n, 'kind' => 'motorcycle', 'model' => 'নমুনা ১২৫', 'owner_name' => 'রহিম উদ্দিন', 'mobile' => '+88017115566'.$n, 'km' => 12000, 'problems' => ['ব্রেক ধরে না'], 'form_key' => (string) Str::uuid()], $this->by);
    }

    protected function labour(GarageJob $job, int $taka, string $name = 'ব্রেক ঠিক করা'): GarageJobLine
    {
        return Lines::add($job, ['kind' => 'labour', 'name' => $name, 'price_paisa' => $taka * 100], $this->by);
    }

    protected function part(GarageJob $job, string $qty = '2', ?int $paisa = null): GarageJobLine
    {
        return Lines::add($job, ['kind' => 'part', 'item_id' => (string) $this->shoe->getKey(), 'qty' => $qty] + ($paisa === null ? [] : ['price_paisa' => $paisa]), $this->by);
    }

    /** The customer agrees to what stands on the card, and the work is done. */
    protected function ready(GarageJob $job): GarageJob
    {
        Consents::give($job, ['how' => 'here', 'start' => true], $this->by);
        $job->refresh();

        return Steps::step($job, $job->step, $this->by)->refresh();
    }

    /** ৳300 labour and two brake shoes at ৳350: ৳1,000. */
    protected function readyJob(array $more = []): GarageJob
    {
        $job = $this->job($more);
        $this->labour($job, 300);
        $this->part($job);

        return $this->ready($job);
    }

    protected function bill(GarageJob $job, array $data = []): GarageBill
    {
        return JobMoney::bill($job, $data + ['form_key' => (string) Str::uuid()], $this->by);
    }

    /** @return Collection<int, GarageOutsidePart> */
    protected function buy(array $rows, array $more = []): Collection
    {
        return OutsideParts::buy($this->garage, $more + ['form_key' => (string) Str::uuid(), 'rows' => $rows], $this->by);
    }

    /** @return array{0: int, 1: int, 2: int} all, paid, left in taka */
    protected function sums(GarageJob $job): array
    {
        $m = JobMoney::figures($job->refresh());

        return [intdiv($m['total'], 100), intdiv($m['paid'], 100), intdiv($m['due'], 100)];
    }

    /** Debits less credits of an account in paisa, of one job when given. */
    protected function balance(string $code, ?string $operationId = null): int
    {
        return (int) DB::table('ledger_lines')->join('accounts', 'accounts.id', '=', 'ledger_lines.account_id')->where('accounts.business_id', $this->garage->getKey())->where('accounts.code', $code)->when($operationId, fn ($q) => $q->where('ledger_lines.operation_id', $operationId))->sum(DB::raw('ledger_lines.debit - ledger_lines.credit'));
    }

    protected function inStock(): int
    {
        return (int) DB::table('stock_balances')->where('item_id', $this->shoe->getKey())->sum('qty_base');
    }

    protected function refused(string $reason, \Closure $do): void
    {
        try {
            $do();
        } catch (GarageBillException $e) {
            $this->assertSame($reason, $e->reason);
            $this->assertStringNotContainsString('errors.', $e->userMessage());

            return;
        }

        $this->fail('Not refused: '.$reason);
    }

    protected function asOwner(): void
    {
        $this->actingAs($this->owner)->withSession([CurrentBusiness::SESSION_KEY => $this->garage->getKey()]);
        $this->freshAccess();
        $this->openBusinessAs($this->owner, $this->garage);
    }

    /** A helper of this garage with just these rights signs in. @param list<string> $keys */
    protected function only(array $keys): User
    {
        $user = $this->signInStaff($this->garage, 'data_entry');
        $role = Role::query()->withoutGlobalScopes()->where('business_id', $this->garage->getKey())->where('key', 'data_entry')->firstOrFail();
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
        $this->assertSame(0, preg_match('/(?<![\w.\/])(garage_bills|garage_report|garage_jobs|garage_warranties|garage_reminders|garage_mechanics|ui)\.[a-z_]+(\.[a-z_0-9]+)*(?![\w(\/])/', (string) preg_replace('/(href|action|src|for|id|name|formaction)="[^"]*"/', '', (string) $page->getContent()), $m), $m[0] ?? '');

        return $page;
    }
}
