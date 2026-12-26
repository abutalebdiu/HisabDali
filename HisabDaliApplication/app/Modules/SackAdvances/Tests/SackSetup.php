<?php

namespace App\Modules\SackAdvances\Tests;

use App\Models\Business;
use App\Models\BusinessModule;
use App\Models\User;
use App\Modules\Categories\Database\Seeders\ProductCategorySeeder;
use App\Modules\ColdLots\Models\ColdLot;
use App\Modules\ColdLots\Support\LotDesk;
use App\Modules\ColdRooms\Models\ColdRoom;
use App\Modules\ColdRooms\Support\Seasons;
use App\Modules\EntityTypes\Database\Seeders\EntityTypeSeeder;
use App\Modules\Ledger\Support\BusinessBooks;
use App\Modules\ModuleRegistry\Database\Seeders\PlatformModuleSeeder;
use App\Modules\ModuleRegistry\Support\ModuleCatalog;
use App\Modules\Purchases\Support\Suppliers;
use App\Modules\SackAdvances\Models\SackAdvance;
use App\Modules\SackAdvances\Models\SackAdvancePermit;
use App\Modules\SackAdvances\Support\AdvancePermits;
use App\Modules\SackAdvances\Support\SackAdvances;
use App\Modules\UnitConversions\Database\Seeders\UnitConversionSeeder;
use App\Modules\Vehicles\Tests\VehicleTestSetup;
use Database\Seeders\UnitSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

/** M61.04 A cold storage with a farmer's lots, for the tests. Papers, names and numbers are invented. The clock stands at 26 December 2026, noon in Dhaka. Added by hand (batch 37). */
trait SackSetup
{
    use VehicleTestSetup;

    protected User $user;

    protected Business $business;

    protected string $farmer;

    protected ?User $papersAdmin = null;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        $this->clockAt('2026-12-26 12:00');
        $this->seed([UnitSeeder::class, UnitConversionSeeder::class, ProductCategorySeeder::class, EntityTypeSeeder::class, PlatformModuleSeeder::class]);
        ModuleCatalog::flush();
        [$this->user, $this->business] = $this->owner('ricemill');
        $this->storageOn($this->business);
        $this->farmer = $this->newPerson('করিম মিয়া');
    }

    protected function storageOn(Business $business): void
    {
        BusinessBooks::setUp($business);

        foreach (['M61', 'M09', 'M34', 'M41'] as $module) {
            BusinessModule::query()->withoutGlobalScopes()->updateOrCreate(['business_id' => $business->id, 'module' => $module], ['enabled' => true]);
        }

        $business->unsetRelation('modules');
    }

    protected function newPerson(string $name): string
    {
        return (string) Suppliers::quickAdd($this->business, $name)->id;
    }

    /** Sacks of the farmer in the first room, brought on 1 December 2026. */
    protected function lot(int $sacks = 100, ?string $farmer = null): ColdLot
    {
        $season = Seasons::current($this->business, '2026-12-01') ?? Seasons::save($this->business, null, ['name' => 'মৌসুম ২০২৭', 'starts_on' => '2026-11-01', 'ends_on' => '2027-11-30'], (string) $this->user->id);
        $room = ColdRoom::query()->withoutGlobalScope('business')->where('business_id', $this->business->id)->first();

        if ($room === null) {
            $room = new ColdRoom;
            $room->forceFill(['business_id' => $this->business->id, 'name' => 'ঘর ১', 'sacks_fit' => 5000, 'is_active' => true])->save();
        }

        return LotDesk::take($this->business, ['form_key' => (string) Str::uuid(), 'season_id' => (string) $season->id, 'party_id' => $farmer ?? $this->farmer, 'goods' => 'আলু', 'sacks' => $sacks, 'sack_kilos' => '50', 'room_id' => (string) $room->id, 'in_on' => '2026-12-01', 'rent_paisa' => 30000], (string) $this->user->id);
    }

    /** What an admin writes down. @return array<string, mixed> */
    protected function paper(array $with = []): array
    {
        return $with + ['lender_name' => 'নমুনা কৃষি ব্যাংক', 'kind' => 'bank', 'given_by' => 'নমুনা কর্তৃপক্ষ', 'number' => 'নমুনা-৭/২০২৬', 'issued_on' => '2026-01-01', 'valid_until' => '2027-12-31', 'checked_by' => 'নমুনা আইনজীবী', 'words' => 'লাইসেন্সের কপি দেখা হয়েছে।'];
    }

    protected function admin(): User
    {
        if ($this->papersAdmin === null) {
            $this->papersAdmin = $this->signInAdmin();
            $this->actingAs($this->user);
        }

        return $this->papersAdmin;
    }

    /** Both papers; the lender's party id. */
    protected function openGate(array $with = []): string
    {
        AdvancePermits::platform() ?? AdvancePermits::open(null, ['no_end' => true] + $this->paper(), $this->admin());

        return (string) AdvancePermits::open($this->business, $this->paper($with), $this->admin())->lender_party_id;
    }

    protected function permit(string $lender): SackAdvancePermit
    {
        return SackAdvancePermit::query()->notShut()->where('lender_party_id', $lender)->firstOrFail();
    }

    /** @return array<string, mixed> */
    protected function wish(string $lender, array $sacks, array $with = []): array
    {
        return $with + ['form_key' => (string) Str::uuid(), 'lender_party_id' => $lender, 'party_id' => $this->farmer, 'paisa' => 20000_00, 'given_on' => '2026-12-20', 'due_on' => '2027-05-20', 'way' => 'direct', 'agreed' => true, 'agreed_on' => '2026-12-19', 'sacks' => $sacks];
    }

    protected function advance(string $lender, array $sacks, array $with = []): SackAdvance
    {
        return SackAdvances::record($this->business, $this->wish($lender, $sacks, $with), (string) $this->user->id);
    }

    /** @return array<string, mixed> */
    protected function event(array $with = []): array
    {
        return $with + ['form_key' => (string) Str::uuid(), 'on_day' => '2026-12-25', 'account_id' => $this->cash(), 'who' => 'শাখা ম্যানেজার'];
    }

    protected function cash(): string
    {
        return (string) Suppliers::accountId($this->business, '1010');
    }

    protected function net(string $code): int
    {
        return (int) DB::table('ledger_lines as l')->join('accounts as a', 'a.id', '=', 'l.account_id')->where('l.business_id', $this->business->id)->where('a.code', $code)->selectRaw('coalesce(sum(l.debit), 0) - coalesce(sum(l.credit), 0) as net')->value('net');
    }

    protected function clean(TestResponse $page): TestResponse
    {
        $page->assertOk();
        $this->assertSame(0, preg_match('/(?<![\w.\/])(sack_advances|sack_advance_permits|cold_lots|reports|ui)\.[a-z_]+(\.[a-z_0-9]+)*(?![\w(\/])/', (string) preg_replace('/<script\b.*?<\/script>/su', '', (string) $page->getContent()), $m), $m[0] ?? '');

        return $page;
    }

    /** The English page has no Bangla word left in what it says (names given in English in the test). */
    protected function english(string $url): void
    {
        $html = strstr((string) $this->clean($this->withSession(['locale' => 'en'])->get($url))->getContent(), '<h1') ?: '';
        $html = str_replace($this->business->name, '', (string) preg_replace('/<(script|style|nav|header|aside|footer)\b.*?<\/\1>/su', '', $html));
        $this->assertSame(0, preg_match('/.{0,60}[ক-হ]+.{0,40}/u', $html, $m), $url.': '.($m[0] ?? ''));
    }
}
