<?php

namespace App\Modules\Trips\Tests;

use App\Models\Account;
use App\Models\Asset;
use App\Models\Business;
use App\Models\BusinessModule;
use App\Models\User;
use App\Models\Voucher;
use App\Modules\Drivers\Models\Driver;
use App\Modules\Drivers\Support\Drivers;
use App\Modules\Parties\Models\Party;
use App\Modules\Trips\Models\Trip;
use App\Modules\Trips\Models\TripLoad;
use App\Modules\Trips\Support\TripMoney;
use App\Modules\Vehicles\Support\Vehicles;
use App\Support\Access\CurrentBusiness;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/** M39.04 A transport business with a truck and a driver for the tests, and what the forms of a trip send. Added by hand (batch 24). */
trait TripTestSetup
{
    protected const DAY = '2026-12-23';

    protected User $user;

    protected Business $business;

    protected Asset $truck;

    protected Driver $driver;

    protected function ready(string $type = 'transport'): void
    {
        Carbon::setTestNow(Carbon::parse(self::DAY.' 10:00', 'Asia/Dhaka')->utc());
        $this->withoutVite();
        Http::preventStrayRequests();
        ['user' => $this->user, 'business' => $this->business] = $this->signInOwner($type);
        BusinessModule::query()->updateOrCreate(['business_id' => $this->business->getKey(), 'module' => 'M39'], ['enabled' => true]);
        BusinessModule::query()->updateOrCreate(['business_id' => $this->business->getKey(), 'module' => 'M37'], ['enabled' => true]);
        $this->business->refresh();
        $this->asOwner();
        $this->truck = $this->vehicle('ঢাকা মেট্রো-ট ১১-১১১১');
        $this->driver = $this->makeDriver('রহিম');
    }

    protected function asOwner(): void
    {
        $this->actingAs($this->user)->withSession([CurrentBusiness::SESSION_KEY => $this->business->getKey()]);
        $this->freshAccess();
        $this->openBusinessAs($this->user, $this->business);
    }

    protected function vehicle(string $reg, string $kind = 'truck'): Asset
    {
        return Vehicles::save($this->business, null, ['name' => $reg, 'ownership' => 'own', 'vehicle_kind' => $kind, 'reg_no' => $reg]);
    }

    protected function makeDriver(string $name): Driver
    {
        return Drivers::create($this->business, ['name' => $name, 'mobile' => null, 'joined_on' => '2026-01-01'], [], (string) $this->user->getKey())->load('party');
    }

    protected function customer(string $name): Party
    {
        $party = new Party(['name' => $name]);
        $party->forceFill(['business_id' => $this->business->getKey()])->save();
        $party->roles()->create(['role_key' => 'customer']);

        return $party;
    }

    protected function account(string $code): string
    {
        return (string) Account::query()->withoutGlobalScope('business')->where('business_id', $this->business->getKey())->where('code', $code)->value('id');
    }

    /** @param array<string, mixed> $more @return array<string, mixed> */
    protected function tripForm(array $more = []): array
    {
        return $more + ['key' => (string) Str::uuid(), 'kind' => 'load', 'asset_id' => (string) $this->truck->getKey(), 'driver_id' => (string) $this->driver->getKey(), 'route_from' => 'ঢাকা', 'route_to' => 'চট্টগ্রাম', 'from_on' => self::DAY];
    }

    /** @param array<string, mixed> $more */
    protected function trip(array $more = []): Trip
    {
        $this->post(route('panel.trips.store'), $this->tripForm($more))->assertSessionHasNoErrors();

        return Trip::query()->with('operation')->orderByDesc('created_at')->orderByDesc('operation_id')->firstOrFail();
    }

    /** @param array<string, mixed> $more @return array<string, mixed> */
    protected function loadForm(array $more = []): array
    {
        return $more + ['key' => (string) Str::uuid(), 'name' => 'করিম ট্রেডার্স', 'goods' => 'চাল', 'rate' => '45000', 'rate_unit' => 'trip', 'weight_unit' => 'ton', 'weigh_by' => 'loaded'];
    }

    /** @param array<string, mixed> $more */
    protected function addLoad(Trip $trip, array $more = []): TripLoad
    {
        $this->post(route('panel.trips.loads.store', $trip), $this->loadForm($more))->assertSessionHasNoErrors();

        return $trip->loads()->with('party')->get()->last();
    }

    /** @param array<string, mixed> $more @return array<string, mixed> */
    protected function moneyForm(string $amount, array $more = []): array
    {
        return $more + ['amount' => $amount, 'day' => self::DAY, 'account_id' => $this->account('1010'), 'key' => (string) Str::uuid()];
    }

    /** @param array<string, string> $costs cost => taka @param array<string, mixed> $more @return array<string, mixed> */
    protected function costForm(array $costs, array $more = []): array
    {
        return $more + ['costs' => array_map(fn ($a) => ['amount' => $a], $costs), 'day' => self::DAY, 'cost_account_id' => $this->account('1010'), 'key' => (string) Str::uuid()];
    }

    protected function finish(Trip $trip, array $more = []): void
    {
        $this->post(route('panel.trips.finish', $trip), $more + ['day' => self::DAY])->assertSessionHasNoErrors();
    }

    /** @return array{freight: int, reduced: int, other: int, income: int, cost: int, profit: int, owed: int} */
    protected function money(Trip $trip): array
    {
        return TripMoney::of((string) $this->business->getKey(), (string) $trip->getKey());
    }

    /** Debit less credit of an account in paisa, of the whole business or of one trip, party or vehicle. */
    protected function book(string $code, ?Trip $trip = null, ?string $party = null, ?Asset $asset = null): int
    {
        return (int) DB::table('ledger_lines')->join('accounts', 'accounts.id', '=', 'ledger_lines.account_id')->where('ledger_lines.business_id', $this->business->getKey())->where('accounts.code', $code)
            ->when($trip, fn ($q) => $q->where('ledger_lines.operation_id', $trip->getKey()))->when($party, fn ($q) => $q->where('ledger_lines.party_id', $party))->when($asset, fn ($q) => $q->where('ledger_lines.asset_id', $asset->getKey()))
            ->selectRaw('coalesce(sum(debit), 0) - coalesce(sum(credit), 0) as n')->value('n');
    }

    protected function lastVoucher(string $type): Voucher
    {
        return Voucher::query()->where('voucher_type', $type)->orderByDesc('created_at')->orderByDesc('number')->firstOrFail();
    }

    protected function takeBack(Trip $trip, Voucher $voucher): void
    {
        $this->post(route('panel.trips.reverse', [$trip, $voucher]), ['reason' => 'ভুল লেখা হয়েছিল'])->assertSessionHasNoErrors();
    }

    /** Nothing is left anywhere and every entry balances. */
    protected function assertBalanced(): void
    {
        $this->assertSame(0, (int) DB::table('ledger_lines')->where('business_id', $this->business->getKey())->selectRaw('coalesce(sum(debit), 0) - coalesce(sum(credit), 0) as n')->value('n'));
    }
}
