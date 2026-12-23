<?php

namespace App\Modules\DailyDeposits\Tests;

use App\Models\Asset;
use App\Models\Business;
use App\Models\User;
use App\Modules\DailyDeposits\Models\DailyDay;
use App\Modules\DailyDeposits\Models\DailyDeposit;
use App\Modules\DailyDeposits\Support\DailySettings;
use App\Modules\DailyDeposits\Support\DayBook;
use App\Modules\DailyDeposits\Support\DriverMoney;
use App\Modules\DailyDeposits\Support\Targets;
use App\Modules\Drivers\Models\Driver;
use App\Modules\Drivers\Models\VehicleDuty;
use App\Modules\Drivers\Support\Drivers;
use App\Modules\Drivers\Support\Duties;
use App\Modules\Vehicles\Support\Vehicles;
use App\Support\Access\CurrentBusiness;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/** M38 A transport business with vehicles, drivers and duties for the tests. Added by hand (batch 21). */
trait DailyTestSetup
{
    protected const DAY = '2026-12-23';

    /** @return array{0: User, 1: Business} */
    protected function owner(string $type = 'transport'): array
    {
        $this->withoutVite();
        Http::preventStrayRequests();
        ['user' => $user, 'business' => $business] = $this->signInOwner($type);

        return [$user, $business];
    }

    protected function clockAt(string $dhaka): void
    {
        Carbon::setTestNow(Carbon::parse($dhaka, 'Asia/Dhaka')->utc());
    }

    /** Back to somebody who is in the business already. */
    protected function asMember(User $user, Business $business): void
    {
        $this->actingAs($user)->withSession([CurrentBusiness::SESSION_KEY => $business->getKey()]);
        $this->freshAccess();
        $this->openBusinessAs($user, $business);
    }

    protected function vehicle(Business $business, string $reg = 'ঢাকা থ ১১-১১১১', string $kind = 'cng'): Asset
    {
        return Vehicles::save($business, null, ['name' => $reg, 'ownership' => 'own', 'vehicle_kind' => $kind, 'reg_no' => $reg]);
    }

    protected function driver(Business $business, string $name = 'রহিম', ?string $mobile = null): Driver
    {
        return Drivers::create($business, ['name' => $name, 'mobile' => $mobile, 'joined_on' => '2026-01-01'], [], (string) $business->owner_id)->load('party');
    }

    /** @param array<string, mixed> $more */
    protected function duty(Business $business, Asset $vehicle, Driver $driver, array $more = []): VehicleDuty
    {
        return Duties::give($business, $more + ['asset_id' => (string) $vehicle->getKey(), 'driver_id' => (string) $driver->getKey(), 'shift' => 'full', 'starts_at' => null, 'ends_at' => null, 'weekdays' => null, 'from_on' => '2026-12-01', 'to_on' => null, 'note' => null], (string) $business->owner_id);
    }

    /** @param array<string, mixed> $more */
    protected function target(Business $business, VehicleDuty $duty, ?int $taka = 700, string $from = self::DAY, array $more = []): void
    {
        $driver = $duty->driver()->with('party')->first();
        Targets::set($business, [$more + ['asset_id' => (string) $duty->asset_id, 'party_id' => (string) $driver->party_id, 'shift' => $duty->shift, 'mode' => 'fixed', 'amount' => $taka === null ? null : $taka * 100,
            'duty_id' => (string) $duty->getKey(), 'driver_id' => (string) $driver->getKey(), 'title' => $driver->party->name]], $from, (string) $business->owner_id);
    }

    /** One CNG, its driver, the duty and 700 taka a day from today. @return array{0: User, 1: Business, 2: Driver, 3: VehicleDuty} */
    protected function ready(int $taka = 700, ?string $mobile = null): array
    {
        $this->clockAt(self::DAY.' 09:00');
        [$user, $business] = $this->owner();
        $driver = $this->driver($business, 'রহিম', $mobile);
        $duty = $this->duty($business, $this->vehicle($business), $driver);
        $this->target($business, $duty, $taka);

        return [$user, $business->fresh(), $driver, $duty];
    }

    protected function row(Business $business, string $day = self::DAY, ?Driver $driver = null): DailyDay
    {
        return DailyDay::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('day', $day)->when($driver, fn ($q) => $q->where('driver_id', $driver->getKey()))->where('state', '!=', DailyDay::DROPPED)->sole();
    }

    protected function owes(Business $business, Driver $driver): int
    {
        return DriverMoney::due((string) $business->getKey(), (string) $driver->party_id);
    }

    /** Debit less credit of an account in paisa. */
    protected function book(Business $business, string $code, ?Asset $asset = null): int
    {
        return (int) DB::table('ledger_lines')->join('accounts', 'accounts.id', '=', 'ledger_lines.account_id')->where('ledger_lines.business_id', $business->getKey())->where('accounts.code', $code)
            ->when($asset, fn ($q) => $q->where('ledger_lines.asset_id', $asset->getKey()))->selectRaw('coalesce(sum(debit), 0) - coalesce(sum(credit), 0) as n')->value('n');
    }

    /** Dues posted for a day and still standing. */
    protected function dues(Business $business, string $day = self::DAY): int
    {
        return DB::table('vouchers')->where('business_id', $business->getKey())->where('voucher_type', 'daily_due')->where('voucher_date', $day)->where('status', 'posted')->count();
    }

    /** @param array<string, mixed> $more @return array<string, mixed> */
    protected function typed(DailyDay $row, string $amount, array $more = []): array
    {
        // Batch 22 (M38.05): a day that is over asks why.
        $late = $row->day->toDateString() < DailySettings::today() ? ['late_reason' => 'রাতে লিখতে পারিনি'] : [];

        return $late + ['day' => $row->day->toDateString(), 'rows' => [(string) $row->getKey() => $more + ['amount' => $amount, 'key' => (string) Str::uuid(), 'seen' => (string) $row->paid()]]];
    }

    protected function pay(DailyDay $row, string $amount): DailyDeposit
    {
        $this->post(route('panel.daily_deposits.store'), $this->typed($row->fresh(), $amount))->assertSessionHasNoErrors();

        return DailyDeposit::query()->withoutGlobalScope('business')->where('party_id', $row->party_id)->orderByDesc('id')->firstOrFail();
    }

    /** @param array<string, mixed> $more @return array<string, mixed> the form that lets off or gives up */
    protected function letForm(string $kind, string $amount, array $more = []): array
    {
        return $more + ['kind' => $kind, 'let_amount' => $amount, 'let_day' => DailySettings::today(), 'why' => 'গাড়ি নষ্ট ছিল', 'let_key' => (string) Str::uuid()];
    }

    protected function openDay(Business $business, string $day = self::DAY): int
    {
        return DayBook::open($business->fresh(), $day);
    }

    protected function rules(Business $business, array $values): void
    {
        DailySettings::save($business, $values);
    }
}
