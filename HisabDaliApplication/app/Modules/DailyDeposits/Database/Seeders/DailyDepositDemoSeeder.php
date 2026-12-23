<?php

namespace App\Modules\DailyDeposits\Database\Seeders;

use App\Models\Business;
use App\Modules\DailyDeposits\Models\DailyDay;
use App\Modules\DailyDeposits\Models\DailyDeposit;
use App\Modules\DailyDeposits\Support\Arrears;
use App\Modules\DailyDeposits\Support\DailySettings;
use App\Modules\DailyDeposits\Support\DayBook;
use App\Modules\DailyDeposits\Support\Deposits;
use App\Modules\DailyDeposits\Support\LetOffs;
use App\Modules\DailyDeposits\Support\Roster;
use App\Modules\DailyDeposits\Support\Targets;
use App\Modules\Drivers\Models\VehicleDuty;
use App\Modules\Parties\Models\Party;
use App\Modules\Vehicles\Support\Vehicles;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M38 Local only: targets and a week of deposits for the vehicles and
 * drivers that TransportDemoSeeder made; it calls fill(). Everything goes
 * the way the pages go. Running it again adds nothing. Added by hand
 * (batch 21).
 */
class DailyDepositDemoSeeder extends Seeder
{
    /** Taka a day by kind of vehicle; one kind not named here hands in what it brings. */
    private const TAKA = ['cng' => 900, 'auto' => 500, 'easybike' => 450, 'motorcycle' => 300, 'micro' => 1800, 'pickup' => 1500];

    public function run(): void
    {
        if (! app()->environment('local', 'testing')) {
            return;
        }

        Business::query()->where('type', 'transport')->whereIn('id', DB::table('vehicle_duties')->select('business_id'))->get()->each(fn (Business $b) => self::fill($b));
    }

    /** Batch 22 (M38.04): one driver let off a part, one due given up. */
    private static function letOff(Business $business, string $userId): void
    {
        $id = (string) $business->getKey();
        $people = Party::query()->withoutGlobalScope('business')->where('business_id', $id)->whereIn('id', DB::table('daily_deposit_days')->where('business_id', $id)->select('party_id'))->get()->keyBy(fn (Party $p) => (string) $p->getKey());
        $n = 0;

        foreach (Arrears::of($id, $people->keys()->all()) as $party => $parts) {
            $first = collect($parts)->firstWhere('row', '!=', null);

            if ($first === null || $n > 1) {
                continue;
            }

            LetOffs::give($business, $people[$party], ['kind' => $n === 0 ? 'waiver' : 'write_off', 'amount' => max(100, intdiv($first['left'], 2)), 'day' => DailySettings::today(), 'reason' => $n === 0 ? 'বৃষ্টিতে আধা দিন চলেছে' : 'অনেক দিন ধরে দিচ্ছেন না', 'row' => $first['row'], 'key' => (string) Str::uuid()], $userId, true);
            $n++;
        }
    }

    public static function fill(Business $business): void
    {
        $id = (string) $business->getKey();
        $userId = (string) $business->owner_id;

        if (DailyDeposit::query()->withoutGlobalScope('business')->where('business_id', $id)->exists() || Targets::query($id)->exists()) {
            return;
        }

        $from = DailySettings::firstOpenDay($business);
        $rows = Roster::current($id, DailySettings::today())->map(function (VehicleDuty $d) {
            $taka = self::TAKA[Roster::kind($d->vehicle)] ?? null;

            return ['asset_id' => (string) $d->asset_id, 'party_id' => (string) $d->driver->party_id, 'shift' => $d->shift, 'mode' => $taka === null ? DailyDay::VARIABLE : DailyDay::FIXED, 'amount' => $taka === null ? null : ($d->shift === 'full' ? $taka : intdiv($taka * 2, 3)) * 100,
                'duty_id' => (string) $d->getKey(), 'driver_id' => (string) $d->driver_id, 'title' => $d->driver->displayName().', '.Vehicles::label($d->vehicle)];
        })->unique(fn (array $r) => $r['asset_id'].$r['party_id'].$r['shift'])->values()->all();

        if ($rows === []) {
            return;
        }

        Targets::set($business, $rows, $from, $userId);
        $accounts = Deposits::accounts($id)->map(fn ($a) => (string) $a->getKey())->values();
        $n = 0;

        for ($day = CarbonImmutable::parse($from); $day->toDateString() <= DailySettings::today(); $day = $day->addDay()) {
            $send = [];

            foreach (DailyDay::query()->withoutGlobalScope('business')->where('business_id', $id)->where('day', $day->toDateString())->where('state', DailyDay::RAN)->with('dueVoucher')->orderBy('id')->get() as $row) {
                $n++;

                // Now and then a vehicle stands, somebody brings less, or nothing yet.
                if ($n % 11 === 0) {
                    DayBook::stood($business, $row, 'repair', null, $userId, 'নমুনা তথ্য');

                    continue;
                }

                $due = $row->mode === DailyDay::VARIABLE ? 100000 + ($n % 5) * 20000 : $row->due();
                $amount = match (true) {
                    $n % 7 === 0 => 0,
                    $n % 4 === 0 => intdiv($due, 20000) * 10000,
                    default => $due,
                };

                if ($amount > 0) {
                    $send[(string) $row->getKey()] = ['amount' => $amount, 'account_id' => $accounts[$n % 3 === 0 ? $accounts->count() - 1 : 0], 'key' => (string) Str::uuid(), 'seen' => null];
                }
            }

            Deposits::many($business, $day->toDateString(), $send, $userId, 'নমুনা তথ্য');
        }

        self::letOff($business, $userId);
    }
}
