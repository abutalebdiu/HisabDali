<?php

namespace App\Modules\Machinery\Database\Seeders;

use App\Models\Account;
use App\Models\Asset;
use App\Models\Business;
use App\Modules\Labour\Database\Seeders\LabourDemoSeeder;
use App\Modules\Ledger\Support\Money;
use App\Modules\Ledger\Support\PostingException;
use App\Modules\Machinery\Models\MachineCost;
use App\Modules\Machinery\Models\MachineUse;
use App\Modules\Machinery\Support\MachinePosting;
use App\Modules\Machinery\Support\MachinerySettings;
use App\Modules\Parties\Models\Party;
use App\Support\Access\CurrentBusiness;
use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Local demo for M07.04 on the demo farm (see LabourDemoSeeder for how the
 * farm is picked; the same guard applies):
 *
 *   - hire in of বাবুল মিয়া's tractor for tilling, 3 ঘণ্টা × ৳800 =
 *     ৳2,400, ৳1,000 paid in cash and ৳1,400 owed to বাবুল (Dr 5160 /
 *     Cr 1010, Cr 2010), on the open crop cycle when there is one;
 *   - own use of the farm's power tiller (4 hours) and pump (5 hours),
 *     which post nothing;
 *   - a ৳450 diesel cost for the power tiller paid in cash (Dr 5180 with
 *     the machine / Cr 1010).
 *
 * Run after LabourDemoSeeder. Safe to run again: it stops when the farm
 * already has machine entries.
 */
class MachineryDemoSeeder extends Seeder
{
    public function run(): void
    {
        $business = LabourDemoSeeder::farm();

        if ($business === null) {
            $this->command?->warn('MachineryDemoSeeder: no active business with a land asset; no demo machine entries.');

            return;
        }

        if (MachineUse::withoutGlobalScope('business')->where('business_id', $business->getKey())->exists()) {
            return;
        }

        $cash = Account::withoutGlobalScope('business')->where('business_id', $business->getKey())->where('code', '1010')->value('id');
        if (! $cash) {
            $this->command?->warn('MachineryDemoSeeder: the farm has no cash account (1010); run LedgerDemoSeeder first.');

            return;
        }

        LabourDemoSeeder::open($business);

        try {
            DB::transaction(fn () => $this->seed($business, (string) $cash));
        } catch (PostingException $e) {
            $this->command?->warn('MachineryDemoSeeder: skipped, '.$e->getMessage());
        } finally {
            Auth::forgetUser();
            CurrentBusiness::clear();
        }
    }

    private function seed(Business $business, string $cash): void
    {
        $today = Carbon::now('Asia/Dhaka')->startOfDay();
        $cycle = LabourDemoSeeder::openCycle($business);

        $babul = Party::query()->where('mobile', '+8801811000301')->first()
            ?? Party::query()->create(['name' => 'বাবুল মিয়া', 'mobile' => '+8801811000301', 'village' => 'কলমা']);

        // Hire in: 3 hours × ৳800, ৳1,000 paid now (MSG-M07.04-02 case).
        $hire = new MachineUse(['work' => 'ট্রাক্টরে জমি চাষ', 'notes' => 'বাবুলের ট্রাক্টর']);
        $hire->forceFill([
            'business_id' => $business->getKey(),
            'use_kind' => MachineUse::HIRE_IN,
            'used_on' => $today->copy()->subDays(6)->toDateString(),
            'party_id' => $babul->getKey(),
            'operation_id' => $cycle?->getKey(),
            'plot_id' => $cycle?->asset_id,
            'work_kind' => 'tilling',
            'hours' => '3.000',
            'charge_basis' => 'hour',
            'charge_qty' => '3.000',
            'rate' => '800.0000',
            'amount_paisa' => MachineUse::charge('3.000', '800.0000'),
            'paid_paisa' => Money::toPaisa('1000.00'),
            'payment_account_id' => $cash,
            'charge_account_code' => MachinePosting::chargeAccount(MachineUse::HIRE_IN, 'tilling', $business->getKey()),
            'created_by' => auth()->id(),
        ]);
        MachinePosting::createUse($hire);

        // Own machines (FarmDemoSeeder: সেচ পাম্প and পাওয়ার টিলার), if there.
        $machines = Asset::withoutGlobalScope('business')
            ->where('business_id', $business->getKey())
            ->where('asset_type', 'machine')
            ->where('ownership', 'own')
            ->where('status', Asset::ACTIVE)
            ->orderBy('code')
            ->get();

        $byKind = fn (string $kind) => $machines->first(fn (Asset $m) => $m->typeAttribute('machine_kind') === $kind);
        $workKinds = (array) MachinerySettings::get('work_kind_from_machine');

        foreach ([[$byKind('power_tiller'), 4, '4.000', 'নিজের টিলারে চাষ'], [$byKind('pump'), 3, '5.000', 'বোরো জমিতে সেচ']] as [$machine, $ago, $hours, $work]) {
            if (! $machine) {
                continue;
            }

            $use = new MachineUse(['work' => $work]);
            $use->forceFill([
                'business_id' => $business->getKey(),
                'use_kind' => MachineUse::OWN_USE,
                'used_on' => $today->copy()->subDays($ago)->toDateString(),
                'asset_id' => $machine->getKey(),
                'operation_id' => $cycle?->getKey(),
                'plot_id' => $cycle?->asset_id,
                'work_kind' => $workKinds[$machine->typeAttribute('machine_kind')] ?? 'other',
                'hours' => $hours,
                'created_by' => auth()->id(),
            ]);
            MachinePosting::createUse($use);
        }

        if ($tiller = $byKind('power_tiller')) {
            $fuel = new MachineCost(['work' => 'ডিজেল ৫ লিটার']);
            $fuel->forceFill([
                'business_id' => $business->getKey(),
                'asset_id' => $tiller->getKey(),
                'cost_kind' => 'fuel',
                'spent_on' => $today->copy()->subDays(4)->toDateString(),
                'qty' => '5.000',
                'amount_paisa' => Money::toPaisa('450.00'),
                'paid_paisa' => Money::toPaisa('450.00'),
                'payment_account_id' => $cash,
                'operation_id' => $cycle?->getKey(),
                'account_code' => MachinerySettings::costAccount('fuel'),
                'created_by' => auth()->id(),
            ]);
            MachinePosting::createCost($fuel);
        }
    }
}
