<?php

namespace App\Modules\Livestock\Tests;

use App\Models\Account;
use App\Models\Business;
use App\Models\BusinessModule;
use App\Models\ProductCategory;
use App\Models\Unit;
use App\Models\User;
use App\Modules\Categories\Database\Seeders\ProductCategorySeeder;
use App\Modules\EntityTypes\Database\Seeders\EntityTypeSeeder;
use App\Modules\Items\Models\Item;
use App\Modules\Ledger\Support\BusinessBooks;
use App\Modules\Ledger\Support\Posting;
use App\Modules\Livestock\Models\LivestockBatch;
use App\Modules\Livestock\Models\LivestockRecord;
use App\Modules\Livestock\Models\LivestockUnit;
use App\Modules\Livestock\Support\Batches;
use App\Modules\Livestock\Support\Records;
use App\Modules\Livestock\Support\Units;
use App\Modules\Operations\Support\StatusFlow;
use App\Modules\Parties\Models\Party;
use App\Modules\Stock\Support\Adjustments;
use App\Modules\Stock\Support\Stores;
use App\Modules\Vehicles\Tests\VehicleTestSetup;
use Database\Seeders\UnitSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/** M30.02 A farm with M30 on, books and a store for the tests. Added by hand (batch 25). */
trait LivestockSetup
{
    use VehicleTestSetup;

    protected User $user;

    protected Business $business;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        $this->clockAt('2026-12-22 12:00');
        $this->seed([UnitSeeder::class, ProductCategorySeeder::class, EntityTypeSeeder::class]);
        StatusFlow::flush();
        [$this->user, $this->business] = $this->owner($this->farmType());
        BusinessBooks::setUp($this->business);
        $this->livestockOn($this->business);
    }

    protected function livestockOn(Business $business): void
    {
        BusinessModule::query()->updateOrCreate(['business_id' => $business->id, 'module' => ['poultry' => 'M57', 'dairy' => 'M58', 'cattle' => 'M59'][$business->type] ?? 'M30'], ['enabled' => true]);
    }

    /** 'poultry' (M57), 'dairy' (M58) or 'cattle' (M59, batch 36) in the tests of those farms (batch 35), which have no M30. */
    protected function farmType(): string
    {
        return 'farm';
    }

    /** @param array<string, mixed> $data */
    protected function cow(array $data = [], ?Business $business = null): LivestockUnit
    {
        return Units::create($business ?? $this->business, $data + ['form_key' => (string) Str::uuid(), 'form' => 'animal', 'kind' => 'cow', 'name' => 'লালী', 'sex' => 'female', 'got' => 'had', 'got_on' => '2026-12-01'], (string) $this->user->id);
    }

    /** @param array<string, mixed> $data */
    protected function hens(int $heads = 100, array $data = []): LivestockBatch
    {
        $unit = Units::create($this->business, ['form_key' => (string) Str::uuid(), 'form' => 'group', 'kind' => 'chicken', 'name' => $data['name'] ?? 'দেশি মুরগি', 'got' => 'had', 'got_on' => '2026-12-01'], (string) $this->user->id);

        return Batches::open($unit, $data + ['form_key' => (string) Str::uuid(), 'title' => 'প্রথম ব্যাচ', 'starts_on' => '2026-12-01', 'age_days' => 10, 'why' => 'had', 'rows' => [['heads' => $heads]]], (string) $this->user->id);
    }

    protected function pond(string $name = 'বড় পুকুর'): LivestockUnit
    {
        return Units::create($this->business, ['form_key' => (string) Str::uuid(), 'form' => 'pond', 'kind' => 'fish', 'name' => $name, 'got' => 'had', 'got_on' => '2026-12-01', 'ownership' => 'own', 'water_area' => 33, 'depth_ft' => 5], (string) $this->user->id);
    }

    /** @param array<string, mixed> $data */
    protected function cycle(?LivestockUnit $pond = null, array $data = []): LivestockBatch
    {
        return Batches::open($pond ?? $this->pond(), $data + ['form_key' => (string) Str::uuid(), 'title' => 'শীতের চক্র', 'starts_on' => '2026-12-01', 'why' => 'had', 'rows' => [['name' => 'রুই', 'heads' => 300, 'kg' => 6], ['name' => 'কাতলা', 'heads' => 100, 'kg' => 3]]], (string) $this->user->id);
    }

    /** @param array<string, mixed> $data */
    protected function record(LivestockUnit|LivestockBatch $of, string $kind, array $data = []): LivestockRecord
    {
        $batch = $of instanceof LivestockBatch ? $of : null;

        return Records::write($batch?->unit ?? $of, $batch, $kind, $data + ['form_key' => (string) Str::uuid(), 'done_on' => '2026-12-20'], (string) $this->user->id);
    }

    /** Feed in the store: so many kg at ৳50. */
    protected function feed(string $name = 'গমের ভুসি', string $qty = '100', string $rate = '50'): Item
    {
        $unit = Unit::query()->where('key', 'kg')->value('id');
        $item = new Item;
        $item->forceFill(['business_id' => $this->business->id, 'item_type' => 'goods', 'name' => $name, 'category_id' => ProductCategory::query()->where('status', 'active')->value('id'), 'base_unit_id' => $unit, 'track_stock' => true, 'track_lots' => false])->save();
        Adjustments::create($this->business, 'adjust_in', ['item_id' => $item->id, 'store_id' => $this->store(), 'qty' => $qty, 'unit_id' => $unit, 'rate' => $rate, 'date' => '2026-12-01', 'reason' => 'পরীক্ষার খাবার এলো'], Posting::ONLINE, $this->user->id);

        return $item->refresh();
    }

    protected function store(): string
    {
        return (string) Stores::ensureDefault($this->business)->id;
    }

    protected function party(string $name = 'মনির ফিড'): Party
    {
        $party = new Party(['name' => $name]);
        $party->forceFill(['business_id' => $this->business->id])->save();

        return $party;
    }

    protected function account(string $code): string
    {
        return (string) Account::withoutGlobalScope('business')->where('business_id', $this->business->id)->where('code', $code)->value('id');
    }

    protected function balance(string $code, ?string $asset = null, ?string $operation = null): int
    {
        return (int) DB::table('ledger_lines as l')->join('accounts as a', 'a.id', '=', 'l.account_id')->where('l.business_id', $this->business->id)->where('a.code', $code)
            ->when($asset, fn ($q) => $q->where('l.asset_id', $asset))->when($operation, fn ($q) => $q->where('l.operation_id', $operation))->selectRaw('coalesce(sum(debit), 0) - coalesce(sum(credit), 0) as net')->value('net');
    }

    protected function stock(Item $item): float
    {
        return (float) DB::table('stock_balances')->where('item_id', $item->id)->sum('qty_base');
    }

    /** The code of the refusal, or null. */
    protected function refused(\Closure $do): ?string
    {
        try {
            $do();
        } catch (\App\Modules\Livestock\Support\LivestockException $e) {
            $this->assertStringNotContainsString('livestock.', $e->userMessage());

            return $e->reason;
        }

        return null;
    }
}
