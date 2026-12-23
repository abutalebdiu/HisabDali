<?php

namespace App\Modules\VehicleCosts\Tests;

use App\Models\Account;
use App\Models\Asset;
use App\Models\Business;
use App\Models\BusinessModule;
use App\Models\ProductCategory;
use App\Models\Unit;
use App\Models\User;
use App\Models\Voucher;
use App\Modules\Categories\Database\Seeders\ProductCategorySeeder;
use App\Modules\IncomeExpense\Support\CategoryVouchers;
use App\Modules\Items\Models\Item;
use App\Modules\Ledger\Support\BusinessBooks;
use App\Modules\Ledger\Support\Posting;
use App\Modules\Ledger\Support\SystemAccounts;
use App\Modules\Parties\Models\Party;
use App\Modules\Stock\Support\Adjustments;
use App\Modules\Stock\Support\Stores;
use App\Modules\VehicleCosts\Models\VehicleJob;
use App\Modules\VehicleCosts\Support\VehicleJobs;
use App\Modules\VehicleCosts\Support\VehicleMoney;
use App\Modules\Vehicles\Tests\VehicleTestSetup;
use App\Modules\Vouchers\Support\Vouchers;
use Database\Seeders\UnitSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/** M37.05 A transport business with a CNG, books and a store for the tests. Added by hand (batch 24). */
trait VehicleCostSetup
{
    use VehicleTestSetup;

    protected User $user;

    protected Business $business;

    protected Asset $cng;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        $this->clockAt('2026-12-22 12:00');
        $this->seed([UnitSeeder::class, ProductCategorySeeder::class]);
        [$this->user, $this->business] = $this->owner();
        BusinessBooks::setUp($this->business);
        $this->withStock($this->business);
        $this->cng = $this->vehicle($this->business);
    }

    /** The own stock (M09) is not on by itself for a transport business. */
    protected function withStock(Business $business): void
    {
        BusinessModule::query()->updateOrCreate(['business_id' => $business->id, 'module' => 'M09'], ['enabled' => true]);
    }

    /** @param array<string, mixed> $data */
    protected function repair(array $data = [], ?Asset $vehicle = null): VehicleJob
    {
        return VehicleJobs::write($vehicle ?? $this->cng, $data + ['form_key' => (string) Str::uuid(), 'done_on' => '2026-12-20', 'title' => 'ব্রেক প্যাড বদল', 'labour_paisa' => 30000,
            'bought' => [['name' => 'ব্রেক প্যাড', 'qty' => '2', 'amount_paisa' => 80000]], 'stock' => [], 'pay' => 'now', 'payment_account_id' => $this->account('1010')], (string) $this->user->id);
    }

    /** Something in the store: ten at ৳30. */
    protected function item(string $name = 'মবিল', string $qty = '10', string $rate = '30'): Item
    {
        $unit = Unit::query()->where('key', 'pcs')->value('id') ?? Unit::query()->where('is_base', true)->value('id');
        $item = new Item;
        $item->forceFill(['business_id' => $this->business->id, 'item_type' => 'goods', 'name' => $name, 'category_id' => ProductCategory::query()->where('key', 'spare_parts')->value('id'), 'base_unit_id' => $unit, 'track_stock' => true, 'track_lots' => false])->save();
        Adjustments::create($this->business, 'adjust_in', ['item_id' => $item->id, 'store_id' => $this->store(), 'qty' => $qty, 'unit_id' => $unit, 'rate' => $rate, 'date' => '2026-12-01', 'reason' => 'পরীক্ষার পার্টস এলো'], Posting::ONLINE, $this->user->id);

        return $item->refresh();
    }

    protected function store(): string
    {
        return (string) Stores::ensureDefault($this->business)->id;
    }

    protected function party(string $name = 'মজিদ ওয়ার্কশপ', ?Business $business = null): Party
    {
        $party = new Party(['name' => $name]);
        $party->forceFill(['business_id' => ($business ?? $this->business)->id])->save();

        return $party;
    }

    protected function account(string $code): string
    {
        return (string) Account::withoutGlobalScope('business')->where('business_id', $this->business->id)->where('code', $code)->value('id');
    }

    protected function balance(string $code, ?string $party = null, ?string $asset = null): int
    {
        return (int) DB::table('ledger_lines as l')->join('accounts as a', 'a.id', '=', 'l.account_id')->where('l.business_id', $this->business->id)->where('a.code', $code)
            ->when($party, fn ($q) => $q->where('l.party_id', $party))->when($asset, fn ($q) => $q->where('l.asset_id', $asset))->selectRaw('coalesce(sum(debit), 0) - coalesce(sum(credit), 0) as net')->value('net');
    }

    protected function spend(string $code, int $paisa, string $day = '2026-12-10', ?Asset $vehicle = null, string $note = ''): Voucher
    {
        return CategoryVouchers::record($this->business, 'expense', ['voucher_date' => $day, 'asset_id' => (string) ($vehicle ?? $this->cng)->id, 'notes' => $note, 'lines' => [['account_id' => $this->account($code), 'amount_paisa' => $paisa]],
            'payments' => [['account_id' => $this->account('1010'), 'amount_paisa' => $paisa]]], (string) $this->user->id);
    }

    /** What a driver has to hand in for a day of the vehicle. */
    protected function due(int $paisa, string $day = '2026-12-10', ?Asset $vehicle = null): Voucher
    {
        $income = SystemAccounts::ensure($this->business, '4950');

        return Vouchers::create($this->business, 'daily_due', ['voucher_date' => $day, 'party_id' => $this->party('রহিম')->id, 'asset_id' => ($vehicle ?? $this->cng)->id], [['line_kind' => 'account', 'account_id' => $income->id, 'amount_paisa' => $paisa]], (string) $this->user->id);
    }

    /** @return array{income: int, cost: int, by: list<array<string, mixed>>} */
    protected function money(?Asset $vehicle = null, string $from = '2026-12-01', string $to = '2026-12-31'): array
    {
        $id = (string) ($vehicle ?? $this->cng)->id;

        return VehicleMoney::of($this->business, [$id], $from, $to)[$id];
    }

    /** @param array<string, mixed> $data @return array<string, mixed> */
    protected function form(array $data = []): array
    {
        return $data + ['form_key' => (string) Str::uuid(), 'asset_id' => $this->cng->id, 'done_on' => '2026-12-22', 'title' => 'ব্রেক ধরছিল না', 'pay' => 'now', 'payment_account_id' => $this->account('1010')];
    }
}
