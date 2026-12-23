<?php

namespace App\Modules\Zakat\Tests;

use App\Models\Account;
use App\Models\Business;
use App\Models\ProductCategory;
use App\Models\Role;
use App\Models\Unit;
use App\Models\User;
use App\Modules\Categories\Database\Seeders\ProductCategorySeeder;
use App\Modules\Items\Models\Item;
use App\Modules\Ledger\Support\BusinessBooks;
use App\Modules\Ledger\Support\Posting;
use App\Modules\Parties\Models\Party;
use App\Modules\Stock\Support\OpeningStock;
use App\Modules\Stock\Support\Stores;
use App\Modules\Zakat\Models\ZakatSheet;
use App\Modules\Zakat\Support\Sheets;
use App\Modules\Zakat\Support\ZakatSettings;
use Carbon\Carbon;
use Database\Seeders\UnitSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/** M13.19 A shop on 22 December 2026 with money, goods, dues and debts in its books. Added by hand (batch 26). */
trait ZakatSetup
{
    private Business $business;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Http::preventStrayRequests();
        ZakatSettings::flush();
        Carbon::setTestNow(Carbon::parse('2026-12-22 12:00:00', 'Asia/Dhaka'));
        $this->seed([UnitSeeder::class, ProductCategorySeeder::class]);
        ['user' => $this->user, 'business' => $this->business] = $this->signInOwner('retail');
        BusinessBooks::setUp($this->business);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        ZakatSettings::flush();
        parent::tearDown();
    }

    /** ৳ whole taka, straight into the books. */
    private function book(string $debit, string $credit, int $taka, string $day = '2026-12-01', ?Party $party = null): void
    {
        $line = fn (string $code, string $side) => ['account' => $code, $side => $taka * 100, 'party_id' => in_array($code, ['1100', '1110', '1120', '2010', '2020', '2100'], true) ? (string) $party?->id : null];
        Posting::post($this->business, $day, [$line($debit, 'debit'), $line($credit, 'credit')], ['type' => 'test', 'id' => (string) Str::uuid7()], memo: 'পরীক্ষা');
    }

    private function party(string $name): Party
    {
        $party = new Party(['name' => $name]);
        $party->forceFill(['business_id' => $this->business->getKey()])->save();

        return $party;
    }

    /** Goods: $qty kg that cost $cost taka each and are sold for $sell. */
    private function goods(string $name, int $qty, int $cost, ?int $sell, string $type = 'goods', string $day = '2026-12-01'): Item
    {
        $kg = (string) Unit::query()->where('key', 'kg')->value('id');
        $item = new Item;
        $item->forceFill(['business_id' => $this->business->getKey(), 'item_type' => $type, 'name' => $name, 'category_id' => ProductCategory::query()->value('id'), 'base_unit_id' => $kg, 'sell_price' => $sell, 'track_stock' => true, 'status' => Item::ACTIVE])->save();
        $store = Stores::ensureDefault($this->business);
        OpeningStock::create($this->business, [['item_id' => $item->id, 'store_id' => $store->id, 'qty' => (string) $qty, 'unit_id' => $kg, 'rate' => (string) $cost]], $day, userId: (string) $this->user->getKey());

        return $item;
    }

    /** The owner ticks rights for a role. */
    private function allow(string $roleKey, string ...$permissions): void
    {
        $role = Role::withoutGlobalScope('business')->where('business_id', $this->business->getKey())->where('key', $roleKey)->firstOrFail();
        DB::table('role_permissions')->insert(array_map(fn (string $p) => ['id' => (string) Str::uuid7(), 'role_id' => $role->getKey(), 'permission' => $p], $permissions));
        $this->freshAccess();
    }

    private function account(string $code): string
    {
        return (string) Account::withoutGlobalScope('business')->where('business_id', $this->business->getKey())->where('code', $code)->value('id');
    }

    private function balance(string $code, ?Business $business = null): int
    {
        return (int) DB::table('ledger_lines as l')->join('accounts as a', 'a.id', '=', 'l.account_id')->where('a.business_id', ($business ?? $this->business)->getKey())->where('a.code', $code)->selectRaw('coalesce(sum(l.debit) - sum(l.credit), 0) as n')->value('n');
    }

    private function sheet(string $kind = ZakatSheet::BUSINESS, string $day = '2026-12-22'): ZakatSheet
    {
        return Sheets::start($this->business, $this->user, $kind, $day)['sheet'];
    }

    /** A line of the newest content by its id. @return array<string, mixed>|null */
    private function line(ZakatSheet $sheet, string $id): ?array
    {
        return array_column($sheet->fresh()->content()['lines'], null, 'id')[$id] ?? null;
    }

    /** What the form sends for a sheet as it stands, with changes. @param array<string, mixed> $over */
    private function form(ZakatSheet $sheet, array $over = []): array
    {
        $content = $sheet->fresh()->content();
        $lines = [];

        foreach ($content['lines'] as $l) {
            $lines[$l['id']] = array_filter(['taka' => number_format($l['paisa'] / 100, 2, '.', ''), 'used' => $l['used'] ? '1' : null, 'why' => $l['why'], 'name' => $l['own'] ? $l['name'] : null], fn ($v) => $v !== null);
        }

        return array_replace_recursive(['do' => 'save', 'on_day' => $sheet->on_day->toDateString(), 'choices' => $content['choices'], 'lines' => $lines], $over);
    }

    private function saveForm(ZakatSheet $sheet, array $over = [])
    {
        return $this->put(route('panel.zakat.update', $sheet), $this->form($sheet, $over));
    }
}
