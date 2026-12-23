<?php

namespace App\Modules\CityBus\Tests;

use App\Models\Asset;
use App\Models\Business;
use App\Models\BusinessModule;
use App\Modules\CityBus\Models\BusRoute;
use App\Modules\CityBus\Models\BusShare;
use App\Modules\CityBus\Models\BusSheet;
use App\Modules\CityBus\Models\BusTerms;
use App\Modules\CityBus\Support\Owners;
use App\Modules\CityBus\Support\Sharing;
use App\Modules\CityBus\Support\Sheets;
use App\Modules\Parties\Models\Party;
use App\Modules\VehicleCosts\Tests\VehicleCostSetup;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** M40.03 The transport business of the vehicle costs with a bus, a conductor and a route. It is 22 December 2026, 12:00. Added by hand (batch 26). */
trait BusSetup
{
    use VehicleCostSetup {
        setUp as private costSetUp;
    }

    protected Asset $bus;

    protected Party $conductor;

    protected function setUp(): void
    {
        $this->costSetUp();
        $this->modules($this->business);
        $this->bus = $this->vehicle($this->business, 'ঢাকা মেট্রো-ব ১১-৫৫৫৫', 'bus');
        $this->conductor = $this->worker('সোহেল');
    }

    protected function modules(Business $business): void
    {
        foreach (['M37', 'M38', 'M39', 'M40'] as $module) {
            BusinessModule::query()->updateOrCreate(['business_id' => $business->id, 'module' => $module], ['enabled' => true]);
        }

        $business->refresh();
        $this->freshAccess();
        $this->openBusinessAs($this->user, $business);
    }

    protected function worker(string $name, ?Business $business = null): Party
    {
        $party = $this->party($name, $business);
        $party->roles()->create(['role_key' => 'worker']);

        return $party;
    }

    /** What the form of the sums sends. @param array<string, mixed> $more @return array<string, mixed> */
    protected function sheetForm(array $more = []): array
    {
        return $more + ['form' => 'money', 'key' => (string) Str::uuid(), 'asset_id' => (string) $this->bus->id, 'day' => '2026-12-21', 'shift' => 'full', 'conductor_id' => (string) $this->conductor->id, 'driver_id' => 'auto',
            'sum' => '10000', 'costs' => ['toll' => ['amount' => '500'], 'conductor_pay' => ['amount' => '700']], 'handed' => '8800', 'account_id' => $this->account('1010'), 'short_to' => 'conductor', 'over_to' => 'income', 'action' => 'close'];
    }

    /** @param array<string, mixed> $more */
    protected function sheet(array $more = []): BusSheet
    {
        $form = $this->sheetForm($more);
        $this->post(route('panel.bus_sheets.store'), $form)->assertSessionHasNoErrors()->assertRedirect();

        return BusSheet::query()->where('form_key', $form['key'])->firstOrFail();
    }

    /** A closed day with so much sold and spent, in taka. */
    protected function dayOf(string $day, int $sold, int $spent = 0, ?Asset $bus = null): BusSheet
    {
        return $this->sheet(['day' => $day, 'asset_id' => (string) ($bus ?? $this->bus)->id, 'sum' => (string) $sold, 'costs' => ['toll' => ['amount' => (string) $spent]], 'handed' => (string) ($sold - $spent)]);
    }

    protected function busRoute(array $more = []): BusRoute
    {
        return BusRoute::query()->create($more + ['name' => '৮ নম্বর', 'from_place' => 'গাবতলী', 'to_place' => 'যাত্রাবাড়ী', 'fares' => [['name' => 'পুরো পথ', 'paisa' => 3000], ['name' => 'ছাত্র', 'paisa' => 1500]]]);
    }

    /** @param array<string, int> $others name or id of the party => hundredths of a percent @param array<string, mixed> $more */
    protected function terms(array $others, string $from = '2026-12-01', array $more = [], ?Asset $bus = null): BusTerms
    {
        $owners = [];

        foreach ($others as $who => $bp) {
            $owners[] = ['party_id' => Str::isUuid($who) ? $who : null, 'name' => Str::isUuid($who) ? null : $who, 'mobile' => null, 'bp' => $bp, 'at' => count($owners)];
        }

        return Owners::set($this->business, (string) ($bus ?? $this->bus)->id, $more + ['from_on' => $from, 'owners' => $owners, 'fee_kind' => 'none', 'fee_paisa' => 0, 'fee_bp' => 0, 'note' => null], (string) $this->user->id);
    }

    /** Shared as the page would show it. @param list<string>|null $other */
    protected function shareOut(string $from, string $to, ?array $other = null, ?bool $wear = null, ?Asset $bus = null): BusShare
    {
        $w = Sharing::work($this->business, $bus ?? $this->bus, $from, $to, $other, $wear);

        return Sharing::write($this->business, $bus ?? $this->bus, ['key' => (string) Str::uuid(), 'from' => $from, 'to' => $to, 'other' => $w['other'], 'wear' => $w['wear'], 'seen' => $w['result'], 'day' => $to], (string) $this->user->id);
    }

    protected function reopenSheet(BusSheet $sheet): void
    {
        Sheets::reopen($sheet, 'পরীক্ষার জন্য খোলা', (string) $this->user->id);
        $sheet->refresh();
    }

    protected function assertBalanced(): void
    {
        $this->assertSame(0, (int) DB::table('ledger_lines')->where('business_id', $this->business->id)->selectRaw('coalesce(sum(debit), 0) - coalesce(sum(credit), 0) as n')->value('n'));
    }
}
