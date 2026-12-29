<?php

namespace App\Modules\HotelStays\Tests;

use App\Models\Business;
use App\Models\BusinessModule;
use App\Models\Role;
use App\Models\User;
use App\Modules\Categories\Database\Seeders\ProductCategorySeeder;
use App\Modules\EntityTypes\Database\Seeders\EntityTypeSeeder;
use App\Modules\HotelRooms\Models\HotelRoom;
use App\Modules\HotelRooms\Models\HotelRoomType;
use App\Modules\HotelRooms\Support\HotelException;
use App\Modules\HotelRooms\Support\Rooms;
use App\Modules\HotelRooms\Support\RoomTypes;
use App\Modules\HotelStays\Models\HotelStay;
use App\Modules\HotelStays\Support\Stays;
use App\Modules\Ledger\Support\BusinessBooks;
use App\Modules\ModuleRegistry\Database\Seeders\PlatformModuleSeeder;
use App\Modules\ModuleRegistry\Support\ModuleCatalog;
use App\Modules\Parties\Models\Party;
use App\Modules\Sales\Support\SalesBook;
use Database\Seeders\UnitSeeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * M69 A guest house for the tests: call setUpHotel() in setUp(). It is
 * Tuesday 29 December 2026, 11:00 in Dhaka. Kinds of room: ডাবল এসি ($double,
 * 3 guests, ৳3,000 a night) with the rooms 101 and 102, সিঙ্গেল ($single,
 * 1 guest, ৳1,200) with 201, and ডরমেটরি ($dorm, no size and no price) with
 * 301: $rooms['101'] and so on. stay() books করিম সাহেব ($karim) into 101
 * from today for two nights. Names and mobiles are invented. Added by hand
 * (batch 41).
 */
trait HotelSetup
{
    protected Business $hotel;

    protected User $owner;

    protected string $by;

    protected string $cash;

    protected HotelRoomType $double;

    protected HotelRoomType $single;

    protected HotelRoomType $dorm;

    /** @var array<string, HotelRoom> by number */
    protected array $rooms = [];

    protected Party $karim;

    protected function setUpHotel(): void
    {
        $this->withoutVite();
        Http::preventStrayRequests();
        $this->clock('2026-12-29 11:00');
        $this->seed([PlatformModuleSeeder::class, EntityTypeSeeder::class, UnitSeeder::class, ProductCategorySeeder::class]);
        ModuleCatalog::flush();
        ['user' => $this->owner, 'business' => $this->hotel] = $this->signInOwner('hotel');
        BusinessBooks::setUp($this->hotel);

        foreach (['M69', 'M09', 'M12', 'M14', 'M33', 'M41'] as $module) {
            BusinessModule::query()->updateOrCreate(['business_id' => $this->hotel->getKey(), 'module' => $module], ['enabled' => true]);
        }

        $this->hotel->unsetRelations();
        $this->by = (string) $this->owner->getKey();
        $this->cash = (string) SalesBook::cashAccountId($this->hotel);
        $this->double = RoomTypes::save($this->hotel, null, ['name' => 'ডাবল এসি', 'beds' => 'ডাবল বেড ১টা', 'guests_fit' => 3, 'price_paisa' => 300000, 'has' => 'এসি, টিভি', 'sort' => 1], $this->by);
        $this->single = RoomTypes::save($this->hotel, null, ['name' => 'সিঙ্গেল', 'beds' => 'সিঙ্গেল বেড ১টা', 'guests_fit' => 1, 'price_paisa' => 120000, 'sort' => 2], $this->by);
        $this->dorm = RoomTypes::save($this->hotel, null, ['name' => 'ডরমেটরি', 'guests_fit' => null, 'price_paisa' => null, 'sort' => 3], $this->by);

        foreach (['101' => $this->double, '102' => $this->double, '201' => $this->single, '301' => $this->dorm] as $number => $type) {
            $this->rooms[(string) $number] = Rooms::add($this->hotel, ['number' => (string) $number, 'type_id' => (string) $type->id, 'floor' => null, 'note' => null], $this->by);
        }

        $this->karim = new Party(['name' => 'করিম সাহেব', 'mobile' => '+8801711555222']);
        $this->karim->forceFill(['business_id' => $this->hotel->getKey()])->save();
    }

    protected function clock(string $dhaka): void
    {
        Carbon::setTestNow(Carbon::parse($dhaka, 'Asia/Dhaka'));
    }

    protected function room(string $number): string
    {
        return (string) $this->rooms[$number]->getKey();
    }

    /** As Stays::create() takes it: room 101 from today for two nights, two adults. @param array<string, mixed> $more @return array<string, mixed> */
    protected function typed(array $more = []): array
    {
        return $more + ['form_key' => (string) Str::uuid(), 'party_id' => (string) $this->karim->id, 'arrive_on' => '2026-12-29', 'leave_on' => '2026-12-31', 'rooms' => [$this->room('101')], 'adults' => 2, 'children' => 0, 'asked_by' => 'phone', 'sees' => true, 'own_price' => true];
    }

    /** A booking. @param array<string, mixed> $more */
    protected function stay(array $more = []): HotelStay
    {
        return Stays::create($this->hotel, $this->typed($more), $this->by);
    }

    /** A guest who is in the house. @param array<string, mixed> $more */
    protected function inHouse(array $more = []): HotelStay
    {
        return Stays::checkIn($this->stay($more), $this->by);
    }

    /** A helper of this hotel with just these rights signs in. @param list<string> $keys */
    protected function only(array $keys): User
    {
        $user = $this->signInStaff($this->hotel, 'data_entry');
        $role = Role::query()->withoutGlobalScopes()->where('business_id', $this->hotel->getKey())->where('key', 'data_entry')->firstOrFail();
        DB::table('role_permissions')->where('role_id', $role->getKey())->delete();

        foreach ($keys as $key) {
            DB::table('role_permissions')->insert(['id' => (string) Str::uuid(), 'role_id' => $role->getKey(), 'permission' => $key]);
        }

        $this->freshAccess();

        return $user;
    }

    /** What the person owes by the books, in paisa; below zero = an advance. */
    protected function owed(?Party $party = null): int
    {
        return SalesBook::receivable((string) $this->hotel->getKey(), (string) ($party ?? $this->karim)->getKey());
    }

    /** Balance of an account, debit less credit, in paisa. */
    protected function balance(string $code): int
    {
        return (int) DB::table('ledger_lines')->join('accounts', 'accounts.id', '=', 'ledger_lines.account_id')->where('accounts.business_id', $this->hotel->getKey())->where('accounts.code', $code)->sum(DB::raw('ledger_lines.debit - ledger_lines.credit'));
    }

    protected function refused(string $key, \Closure $do): void
    {
        try {
            $do();
        } catch (HotelException $e) {
            $this->assertSame($key, $e->key);
            $this->assertStringNotContainsString('.errors.', $e->userMessage());

            return;
        }

        $this->fail('Not refused: '.$key);
    }
}
