<?php

namespace App\Modules\ChargingGarage\Tests;

use App\Models\Asset;
use App\Models\Business;
use App\Models\BusinessModule;
use App\Models\User;
use App\Modules\ChargingGarage\Models\ChargingLog;
use App\Modules\ChargingGarage\Models\ChargingRate;
use App\Modules\ChargingGarage\Models\ChargingVehicle;
use App\Modules\ChargingGarage\Support\GarageVehicles;
use App\Modules\ChargingGarage\Support\Logs;
use App\Modules\ChargingGarage\Support\Rates;
use App\Modules\Vehicles\Tests\VehicleTestSetup;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/** M40.04 A transport business with a charging garage. It is 22 December 2026, 20:00. Added by hand (batch 26). */
trait ChargingSetup
{
    use VehicleTestSetup;

    protected const NIGHT = '2026-12-22';

    protected User $user;

    protected Business $business;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        $this->clockAt('2026-12-22 20:00');
        [$this->user, $this->business] = $this->owner();
        $this->garageOn($this->business);
    }

    protected function garageOn(Business $business): void
    {
        foreach (['M37', 'M40'] as $module) {
            BusinessModule::query()->updateOrCreate(['business_id' => $business->id, 'module' => $module], ['enabled' => true]);
        }

        $business->refresh();
        $this->freshAccess();
        $this->openBusinessAs($this->user, $business);
    }

    /** ৳120 a charge, ৳15 a unit, ৳3,000 a month. */
    protected function prices(string $from = '2026-12-01'): void
    {
        foreach ([ChargingRate::CHARGE => 12000, ChargingRate::UNIT => 1500, ChargingRate::MONTH => 300000] as $what => $paisa) {
            Rates::set($this->business, $what, null, null, $from, $paisa, (string) $this->user->id);
        }
    }

    /** @param array<string, mixed> $more */
    protected function garageVehicle(string $name = 'লাল ইজিবাইক', string $billBy = 'charge', string $customer = 'করিম', array $more = []): ChargingVehicle
    {
        return GarageVehicles::save($this->business, null, $more + ['whose' => 'customer', 'customer_name' => $customer, 'mobile' => null, 'name' => $name, 'kind' => 'easybike', 'bill_by' => $billBy, 'regular' => true, 'since_on' => '2026-12-01'], (string) $this->user->id);
    }

    protected function ownVehicle(?Asset $asset = null): ChargingVehicle
    {
        return GarageVehicles::save($this->business, null, ['whose' => 'own', 'asset_id' => (string) ($asset ?? $this->vehicle($this->business, 'ঢাকা থ ৯৯-০০০১', 'easybike'))->id, 'kind' => 'easybike', 'regular' => true, 'since_on' => '2026-12-01'], (string) $this->user->id);
    }

    /** @param array<string, mixed> $more */
    protected function write(?ChargingVehicle $vehicle, array $more = [], string $night = self::NIGHT): ChargingLog
    {
        return Logs::write($this->business, $vehicle, $night, $more + ['form_key' => (string) Str::uuid(), 'state' => ChargingLog::CHARGED, 'paid_by' => 'now', 'account_id' => $this->account('1010')], (string) $this->user->id);
    }

    protected function account(string $code): string
    {
        return (string) DB::table('accounts')->where('business_id', $this->business->id)->where('code', $code)->value('id');
    }

    /** Debit less credit of an account in paisa. */
    protected function book(string $code, ?string $party = null): int
    {
        return (int) DB::table('ledger_lines as l')->join('accounts as a', 'a.id', '=', 'l.account_id')->where('l.business_id', $this->business->id)->where('a.code', $code)->when($party, fn ($q) => $q->where('l.party_id', $party))->selectRaw('coalesce(sum(debit), 0) - coalesce(sum(credit), 0) as n')->value('n');
    }

    /** What the page of one night sends. @param array<string, mixed> $more @return array<string, mixed> */
    protected function logForm(?ChargingVehicle $vehicle, array $more = []): array
    {
        return $more + ['form_key' => (string) Str::uuid(), 'night' => self::NIGHT, 'vehicle_id' => $vehicle?->id, 'state' => 'charged', 'paid_by' => 'now', 'account_id' => $this->account('1010')];
    }

    protected function reason(): string
    {
        return 'ভুল গাড়িতে লেখা হয়েছিল';
    }
}
