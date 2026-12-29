<?php

namespace App\Modules\EventBookings\Tests;

use App\Models\Business;
use App\Models\BusinessModule;
use App\Models\Role;
use App\Models\User;
use App\Modules\Categories\Database\Seeders\ProductCategorySeeder;
use App\Modules\EntityTypes\Database\Seeders\EntityTypeSeeder;
use App\Modules\EventBookings\Models\EventBooking;
use App\Modules\EventBookings\Support\Bookings;
use App\Modules\EventBookings\Support\EventException;
use App\Modules\EventHalls\Models\EventHall;
use App\Modules\EventHalls\Models\EventShift;
use App\Modules\EventHalls\Support\Halls;
use App\Modules\EventHalls\Support\Shifts;
use App\Modules\EventPackages\Models\EventPackage;
use App\Modules\EventPackages\Support\Packages;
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
 * M68 A community centre with a caterer for the tests: call setUpEvents() in
 * setUp(). It is Tuesday 29 December 2026, 11:00 in Dhaka. Two halls: নিচতলা
 * (300 guests, day ৳20,000, night ৳30,000) and দোতলা (no size, no rent);
 * shifts দুপুর (12 to 17), রাত (18 to 1) and সারাদিন. A menu for ৳500 a guest,
 * at least 100; a decoration for ৳15,000. The sales module is off. Names and
 * mobiles are invented. Added by hand (batch 40).
 */
trait EventSetup
{
    protected Business $centre;

    protected User $owner;

    protected string $by;

    protected string $cash;

    protected EventHall $ground;

    protected EventHall $upper;

    protected EventShift $noon;

    protected EventShift $night;

    protected EventShift $whole;

    protected EventPackage $menu;

    protected EventPackage $decor;

    protected Party $hasan;

    protected function setUpEvents(): void
    {
        $this->withoutVite();
        Http::preventStrayRequests();
        $this->clock('2026-12-29 11:00');
        $this->seed([PlatformModuleSeeder::class, EntityTypeSeeder::class, UnitSeeder::class, ProductCategorySeeder::class]);
        ModuleCatalog::flush();
        ['user' => $this->owner, 'business' => $this->centre] = $this->signInOwner('catering');
        BusinessBooks::setUp($this->centre);

        foreach (['M68', 'M09', 'M33', 'M41'] as $module) {
            BusinessModule::query()->updateOrCreate(['business_id' => $this->centre->getKey(), 'module' => $module], ['enabled' => true]);
        }

        BusinessModule::query()->where('business_id', $this->centre->getKey())->whereIn('module', ['M12', 'M14'])->update(['enabled' => false]);
        $this->centre->unsetRelations();
        $this->by = (string) $this->owner->getKey();
        $this->cash = (string) SalesBook::cashAccountId($this->centre);
        $this->noon = Shifts::save($this->centre, null, ['name' => 'দুপুর', 'from_time' => '12:00', 'to_time' => '17:00', 'whole_day' => false, 'sort' => 1, 'is_active' => true], $this->by);
        $this->night = Shifts::save($this->centre, null, ['name' => 'রাত', 'from_time' => '18:00', 'to_time' => '01:00', 'whole_day' => false, 'sort' => 2, 'is_active' => true], $this->by);
        $this->whole = Shifts::save($this->centre, null, ['name' => 'সারাদিন', 'from_time' => null, 'to_time' => null, 'whole_day' => true, 'sort' => 3, 'is_active' => true], $this->by);
        $this->ground = Halls::save($this->centre, null, ['name' => 'নিচতলা', 'guests_fit' => 300, 'note' => null, 'sort' => 1, 'is_active' => true, 'rents' => [(string) $this->noon->id => 2000000, (string) $this->night->id => 3000000]], $this->by);
        $this->upper = Halls::save($this->centre, null, ['name' => 'দোতলা', 'guests_fit' => null, 'note' => null, 'sort' => 2, 'is_active' => true, 'rents' => []], $this->by);
        $this->menu = Packages::save($this->centre, null, ['kind' => 'menu', 'name' => 'কাচ্চি মেনু', 'price_by' => 'per_guest', 'price_paisa' => 50000, 'least_guests' => 100, 'note' => null, 'is_active' => true, 'items' => ['কাচ্চি বিরিয়ানি', 'বোরহানি']], $this->by);
        $this->decor = Packages::save($this->centre, null, ['kind' => 'decor', 'name' => 'ফুলের সাজ', 'price_by' => 'fixed', 'price_paisa' => 1500000, 'least_guests' => null, 'note' => null, 'is_active' => true, 'items' => ['গেট', 'মঞ্চ']], $this->by);
        $this->hasan = new Party(['name' => 'হাসান সাহেব', 'mobile' => '+8801711555111']);
        $this->hasan->forceFill(['business_id' => $this->centre->getKey()])->save();
    }

    protected function clock(string $dhaka): void
    {
        Carbon::setTestNow(Carbon::parse($dhaka, 'Asia/Dhaka'));
    }

    /** As Bookings::create() takes it: the wedding of 12 February 2027, night, ground floor, 200 guests with the menu. @param array<string, mixed> $more @return array<string, mixed> */
    protected function typed(array $more = []): array
    {
        return $more + ['form_key' => (string) Str::uuid(), 'party_id' => (string) $this->hasan->id, 'title' => 'মেয়ের বিয়ে', 'occasion' => 'wedding', 'wants' => ['hall', 'food'], 'hall_id' => (string) $this->ground->id, 'shift_id' => (string) $this->night->id, 'event_on' => '2027-02-12', 'guests' => 200,
            'packages' => [['package_id' => (string) $this->menu->id]], 'extras' => [], 'own_price' => true, 'sees' => true];
    }

    /** @param array<string, mixed> $more */
    protected function booking(array $more = []): EventBooking
    {
        return Bookings::create($this->centre, $this->typed($more), $this->by);
    }

    /** What the person owes by the books, in paisa; below zero = an advance. */
    protected function owed(?Party $party = null): int
    {
        return SalesBook::receivable((string) $this->centre->getKey(), (string) ($party ?? $this->hasan)->getKey());
    }

    /** Balance of an account, debit less credit, in paisa. */
    protected function balance(string $code): int
    {
        return (int) DB::table('ledger_lines')->join('accounts', 'accounts.id', '=', 'ledger_lines.account_id')->where('accounts.business_id', $this->centre->getKey())->where('accounts.code', $code)->sum(DB::raw('ledger_lines.debit - ledger_lines.credit'));
    }

    /** A helper of this shop with just these rights signs in. @param list<string> $keys */
    protected function only(array $keys): User
    {
        $user = $this->signInStaff($this->centre, 'data_entry');
        $role = Role::query()->withoutGlobalScopes()->where('business_id', $this->centre->getKey())->where('key', 'data_entry')->firstOrFail();
        DB::table('role_permissions')->where('role_id', $role->getKey())->delete();

        foreach ($keys as $key) {
            DB::table('role_permissions')->insert(['id' => (string) Str::uuid(), 'role_id' => $role->getKey(), 'permission' => $key]);
        }

        $this->freshAccess();

        return $user;
    }

    protected function refused(string $key, \Closure $do): void
    {
        try {
            $do();
        } catch (EventException $e) {
            $this->assertSame($key, $e->key);
            $this->assertStringNotContainsString('.errors.', $e->userMessage());

            return;
        }

        $this->fail('Not refused: '.$key);
    }
}
