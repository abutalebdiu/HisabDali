<?php

namespace App\Modules\Rentals\Tests;

use App\Models\Account;
use App\Models\Asset;
use App\Models\Business;
use App\Models\User;
use App\Models\Voucher;
use App\Modules\EntityTypes\Database\Seeders\EntityTypeSeeder;
use App\Modules\Rentals\Models\Rental;
use App\Modules\Rentals\Support\Bookings;
use App\Modules\Rentals\Support\RentalBooks;
use App\Modules\Rentals\Support\RentalMoney;
use App\Modules\Rentals\Support\Rentals;
use App\Modules\Vehicles\Support\Vehicles;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/** M39 A business with a car to rent out, for the tests; it is 24 December 2026, 8 in the morning. Names and mobiles are invented. Added by hand (batch 24). */
trait RentalTestSetup
{
    protected User $user;

    protected Business $business;

    protected Asset $car;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Http::preventStrayRequests();
        $this->seed(EntityTypeSeeder::class);
        $this->clock('2026-12-24 08:00');
        ['user' => $this->user, 'business' => $this->business] = $this->signInOwner('transport');
        $this->switchOn($this->business);
        $this->car = $this->vehicle('ঢাকা মেট্রো গ ১২-৩৪৫৬');
    }

    protected function clock(string $dhaka): void
    {
        $this->travelTo($this->at($dhaka));
    }

    protected function at(string $dhaka): CarbonImmutable
    {
        return CarbonImmutable::parse($dhaka, 'Asia/Dhaka')->utc();
    }

    /** @param list<string> $modules */
    protected function switchOn(Business $business, array $modules = ['M37', 'M39']): void
    {
        foreach ($modules as $module) {
            DB::table('business_modules')->updateOrInsert(['business_id' => $business->getKey(), 'module' => $module], ['id' => (string) Str::uuid(), 'enabled' => true, 'created_at' => now(), 'updated_at' => now()]);
        }

        $this->freshAccess();
        $this->openBusinessAs(User::query()->findOrFail($business->owner_id), $business);
    }

    protected function vehicle(string $reg, ?Business $business = null): Asset
    {
        return Vehicles::save($business ?? $this->business, null, ['name' => $reg, 'ownership' => 'own', 'vehicle_kind' => 'car', 'reg_no' => $reg]);
    }

    /** One day for 5,000 from 9 in the morning. @param array<string, mixed> $more @return array<string, mixed> */
    protected function data(array $more = []): array
    {
        return $more + ['asset_id' => (string) $this->car->getKey(), 'from_at' => $this->at('2026-12-24 09:00'), 'to_at' => $this->at('2026-12-25 09:00'), 'unit' => 'day', 'units' => null, 'rate_paisa' => 500000,
            'with_driver' => false, 'papers_seen' => true, 'fuel_by' => 'customer', 'name' => 'করিম সাহেব', 'mobile' => '+8801711000009', 'key' => (string) Str::uuid()];
    }

    /** @param array<string, mixed> $more */
    protected function booking(array $more = [], ?Business $business = null): Rental
    {
        return Bookings::make($business ?? $this->business, $this->data($more), (string) $this->user->getKey());
    }

    /** Out at 9, back the next day at 9; the clock stands at 10 then. */
    protected function wentAndCame(Rental $rental): Rental
    {
        $this->clock('2026-12-24 09:00');
        Rentals::out($rental, $this->at('2026-12-24 09:00'), null);
        $this->clock('2026-12-25 10:00');

        return Rentals::back($rental, $this->at('2026-12-25 09:00'), null);
    }

    protected function cash(string $code = '1010', ?Business $business = null): string
    {
        return (string) Account::query()->withoutGlobalScope('business')->where('business_id', ($business ?? $this->business)->getKey())->where('code', $code)->value('id');
    }

    /** What a form of the page of a rental sends. @param array<string, mixed> $boxes without the name of the form @return array<string, mixed> */
    protected function form(string $form, array $boxes): array
    {
        return collect($boxes + ['account' => $this->cash(), 'day' => now('Asia/Dhaka')->toDateString(), 'key' => (string) Str::uuid()])->mapWithKeys(fn ($v, string $k) => [$form.'_'.$k => $v])->all();
    }

    protected function receive(Rental $rental, int $taka): Voucher
    {
        return RentalBooks::receive($rental, $taka * 100, $this->cash(), now('Asia/Dhaka')->toDateString(), (string) Str::uuid(), (string) $this->user->getKey());
    }

    protected function takeDeposit(Rental $rental, int $taka): Voucher
    {
        return RentalBooks::takeDeposit($rental, $taka * 100, $this->cash(), now('Asia/Dhaka')->toDateString(), (string) Str::uuid(), (string) $this->user->getKey());
    }

    protected function bill(Rental $rental): Voucher
    {
        return RentalBooks::bill($rental, now('Asia/Dhaka')->toDateString(), (string) Str::uuid(), (string) $this->user->getKey());
    }

    /** Debit less credit of an account, in paisa. */
    protected function book(string $code, ?Rental $rental = null, ?string $assetId = null): int
    {
        return (int) DB::table('ledger_lines as l')->join('accounts as a', 'a.id', '=', 'l.account_id')->where('l.business_id', $this->business->getKey())->where('a.code', $code)
            ->when($rental, fn ($q) => $q->where('l.operation_id', $rental->getKey()))->when($assetId, fn ($q) => $q->where('l.asset_id', $assetId))
            ->selectRaw('coalesce(sum(l.debit), 0) - coalesce(sum(l.credit), 0) as n')->value('n');
    }

    /** Every account of the rental's money at once: cash, 1100, 2140, 4951, 4960. @param array{0: int, 1: int, 2: int, 3: int, 4: int} $paisa */
    protected function assertBooks(array $paisa, string $when = ''): void
    {
        $this->assertSame($paisa, array_map(fn (string $c) => $this->book($c), ['1010', '1100', '2140', '4951', '4960']), $when);
        $all = DB::table('ledger_lines')->where('business_id', $this->business->getKey())->selectRaw('coalesce(sum(debit), 0) as d, coalesce(sum(credit), 0) as c')->first();
        $this->assertSame((int) $all->d, (int) $all->c);
    }

    /** @param array<string, mixed> $some */
    protected function assertMoney(array $some, Rental $rental): void
    {
        $this->assertSame($some, array_intersect_key(array_replace($some, RentalMoney::of($rental->fresh())), $some));
    }

    protected function stateOf(Rental $rental): string
    {
        $row = $rental->fresh(['operation']);
        // The operation and the rental always say the same.
        $this->assertSame($row->operation->status, $row->state);

        return $row->state;
    }
}
