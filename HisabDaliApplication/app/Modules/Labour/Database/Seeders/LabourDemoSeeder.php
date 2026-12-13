<?php

namespace App\Modules\Labour\Database\Seeders;

use App\Models\Account;
use App\Models\Asset;
use App\Models\Business;
use App\Models\BusinessModule;
use App\Models\Membership;
use App\Models\Operation;
use App\Models\User;
use App\Modules\Labour\Models\Attendance;
use App\Modules\Labour\Models\WagePayment;
use App\Modules\Labour\Models\Worker;
use App\Modules\Labour\Support\LabourSettings;
use App\Modules\Labour\Support\WageOverpaid;
use App\Modules\Labour\Support\WagePosting;
use App\Modules\Ledger\Support\Money;
use App\Modules\Ledger\Support\PostingException;
use App\Modules\Parties\Models\Party;
use App\Support\Access\CurrentBusiness;
use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Local demo for M07.01 / M07.02 on the demo farm (FarmDemoSeeder,
 * "রহিম খামার"): three workers, জলিল মিয়া and কালাম শেখ at ৳600 a day
 * and আমেনা বেগম at ৳500, the last seven days of attendance (full and
 * half days, one contract job, one row paid in cash on the day), and one
 * ৳2,000 cash payment to জলিল. Every amount posts through WagePosting
 * (Dr 5140 / Cr 2020, Dr 2020 / Cr 1010). Rows go on the open crop cycle
 * of the farm when there is one.
 *
 * Guarded: it does nothing unless the assets table exists and some active
 * business has a land asset; it also switches M07 on for that business
 * (the শ্রমিক role shows only when the module is on, BN-09/10). Run after
 * FarmDemoSeeder, LedgerDemoSeeder and the crop cycle demo. Safe to run
 * again: it stops when the farm already has workers.
 */
class LabourDemoSeeder extends Seeder
{
    public function run(): void
    {
        $business = self::farm();

        if ($business === null) {
            $this->command?->warn('LabourDemoSeeder: no active business with a land asset; no demo workers.');

            return;
        }

        if (Worker::withoutGlobalScope('business')->where('business_id', $business->getKey())->exists()) {
            return;
        }

        $cash = Account::withoutGlobalScope('business')->where('business_id', $business->getKey())->where('code', '1010')->value('id');
        if (! $cash) {
            $this->command?->warn('LabourDemoSeeder: the farm has no cash account (1010); run LedgerDemoSeeder first.');

            return;
        }

        self::open($business);

        try {
            DB::transaction(fn () => $this->seed($business, (string) $cash));
        } catch (PostingException|WageOverpaid $e) {
            $this->command?->warn('LabourDemoSeeder: skipped, '.$e->getMessage());
        } finally {
            Auth::forgetUser();
            CurrentBusiness::clear();
        }
    }

    private function seed(Business $business, string $cash): void
    {
        $today = Carbon::now('Asia/Dhaka')->startOfDay();
        $cycle = self::openCycle($business);

        $jalil = $this->worker($business, 'জলিল মিয়া', '01911000401', 'কলমা', 'tilling', '600.00');
        $kalam = $this->worker($business, 'কালাম শেখ', '01911000402', 'কলমা', 'general', '600.00');
        $amena = $this->worker($business, 'আমেনা বেগম', '01911000403', 'দক্ষিণ পাড়া', 'weeding', '500.00');

        // Seven past days: [days ago, work, [party, portion | contract amount, paid now]...]
        $days = [
            [7, 'বীজতলা তৈরি', [[$jalil, 'full'], [$kalam, 'full']]],
            [6, 'জমি চাষ ও মই', [[$jalil, 'full'], [$kalam, 'full'], [$amena, 'half']]],
            [5, 'চারা তোলা', [[$jalil, 'full'], [$kalam, 'half'], [$amena, 'full']]],
            [4, 'চারা রোপণ', [[$jalil, 'full'], [$kalam, 'full', true], [$amena, 'full']]],
            [3, 'চারা রোপণ', [[$jalil, 'full'], [$kalam, 'full'], [$amena, 'full']]],
            [2, 'আইল বাঁধা (চুক্তি)', [[$kalam, ['contract', '1500.00']]]],
            [1, 'আগাছা বাছাই', [[$jalil, 'half'], [$amena, 'full']]],
        ];

        foreach ($days as [$ago, $work, $marks]) {
            foreach ($marks as $mark) {
                [$worker, $how] = $mark;
                $paidNow = (bool) ($mark[2] ?? false);
                $row = new Attendance(['work' => $work]);
                $row->forceFill([
                    'business_id' => $business->getKey(),
                    'party_id' => $worker->party_id,
                    'worked_on' => $today->copy()->subDays($ago)->toDateString(),
                    'operation_id' => $cycle?->getKey(),
                    'asset_id' => $cycle?->asset_id,
                    'headcount' => 1,
                    'created_by' => auth()->id(),
                ]);

                if (is_array($how)) {
                    $row->forceFill(['pay_basis' => 'contract', 'day_portion' => null, 'qty' => null, 'rate_paisa' => null, 'amount_paisa' => Money::toPaisa($how[1])]);
                } else {
                    $qty = Attendance::workerDays(1, $how);
                    $row->forceFill([
                        'pay_basis' => 'day', 'day_portion' => $how, 'qty' => $qty,
                        'rate_paisa' => (int) $worker->daily_rate_paisa,
                        'amount_paisa' => Attendance::dayAmount($qty, (int) $worker->daily_rate_paisa),
                    ]);
                }

                $row->forceFill(['paid_now' => $paidNow, 'paid_account_id' => $paidNow ? $cash : null]);
                WagePosting::create($row);
            }
        }

        // FR-M07.02-08: a part payment to জলিল from the worker's page.
        $payment = new WagePayment(['notes' => 'সপ্তাহের আংশিক মজুরি']);
        $payment->forceFill([
            'business_id' => $business->getKey(),
            'party_id' => $jalil->party_id,
            'paid_on' => $today->copy()->subDay()->toDateString(),
            'amount_paisa' => Money::toPaisa('2000.00'),
            'account_id' => $cash,
            'created_by' => auth()->id(),
        ]);
        WagePosting::pay($payment->setRelation('party', $jalil->party));
    }

    private function worker(Business $business, string $name, string $mobile, string $village, string $skill, string $rate): Worker
    {
        $party = Party::query()->where('mobile', '+88'.$mobile)->first()
            ?? Party::query()->create(['name' => $name, 'mobile' => '+88'.$mobile, 'village' => $village]);

        if (! $party->roles()->where('role_key', 'worker')->exists()) {
            $party->roles()->create(['role_key' => 'worker']);
        }

        $worker = new Worker(['skill' => in_array($skill, (array) LabourSettings::get('skills'), true) ? $skill : 'general']);
        $worker->forceFill([
            'business_id' => $business->getKey(),
            'party_id' => $party->getKey(),
            'daily_rate_paisa' => Money::toPaisa($rate),
            'created_by' => auth()->id(),
        ])->save();

        return $worker->setRelation('party', $party);
    }

    /**
     * The demo farm: the business FarmDemoSeeder makes when it has a land
     * asset, else the oldest active business with one. Null when the
     * assets table is not there yet or no business has land.
     */
    public static function farm(): ?Business
    {
        if (! Schema::hasTable('assets')) {
            return null;
        }

        $withLand = Asset::withoutGlobalScope('business')->where('asset_type', 'land')->distinct()->pluck('business_id')->all();

        if ($withLand === []) {
            return null;
        }

        $query = Business::query()->whereIn('id', $withLand)->where('status', 'active');

        return (clone $query)->where('name', 'রহিম খামার')->orderBy('created_at')->first()
            ?? $query->orderBy('created_at')->first();
    }

    /** Open the business as its owner, with M07 switched on. */
    public static function open(Business $business): void
    {
        BusinessModule::query()->updateOrCreate(
            ['business_id' => $business->getKey(), 'module' => (string) LabourSettings::get('module')],
            ['enabled' => true],
        );

        $owner = User::query()->find($business->owner_id);
        $membership = Membership::withoutGlobalScope('business')
            ->where('business_id', $business->getKey())->where('user_id', $business->owner_id)->first();

        CurrentBusiness::set($business, $membership);
        if ($owner) {
            Auth::setUser($owner);
        }
    }

    /** The farm's oldest open crop cycle that has started, if Agent C's table is there. */
    public static function openCycle(Business $business): ?Operation
    {
        if (! Schema::hasTable('operations')) {
            return null;
        }

        return Operation::withoutGlobalScope('business')
            ->where('business_id', $business->getKey())
            ->where('operation_type', 'crop_cycle')
            ->whereNotIn('status', ['completed', 'abandoned', 'cancelled', 'closed'])
            ->whereDate('starts_on', '<=', Carbon::now('Asia/Dhaka')->subDays(7)->toDateString())
            ->orderBy('starts_on')
            ->first();
    }
}
