<?php

namespace App\Modules\IncomeExpense\Database\Seeders;

use App\Models\Account;
use App\Models\Asset;
use App\Models\Business;
use App\Models\Operation;
use App\Models\Voucher;
use App\Modules\Cashbook\Database\Seeders\CashbookDemoSeeder;
use App\Modules\IncomeExpense\Support\CategoryVouchers;
use App\Modules\Operations\Support\OperationSettings;
use App\Modules\Parties\Models\Party;
use App\Support\Access\CurrentBusiness;
use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Schema;

/**
 * Local demo for M13.03 on the demo farm "রহিম খামার" (SRS R1 Part 4b M13.03
 * samples): irrigation water (5130 সেচ) ৳1,500 from the pump owner মজিদ on
 * the open crop cycle, ৳500 paid in cash and ৳1,000 owed; diesel (5180)
 * ৳550 in cash on the same cycle; old sacks sold (4090) ৳300 in cash; grass
 * sold to মতিন (4090) ৳400 on credit, on the farm's first plot. Every
 * voucher is made through the voucher engine (CategoryVouchers::record).
 *
 * Guarded: it does nothing unless the vouchers table exists and the farm
 * has 1010, 5130, 5180 and 4090. Safe to run again: it stops when the farm
 * already has an expense or income voucher.
 */
class IncomeExpenseDemoSeeder extends Seeder
{
    public function run(): void
    {
        $business = CashbookDemoSeeder::farm();

        if ($business === null || ! Schema::hasTable('vouchers')) {
            $this->command?->warn('IncomeExpenseDemoSeeder: no demo farm or no vouchers table; nothing seeded.');

            return;
        }

        $id = (string) $business->getKey();

        if (Voucher::withoutGlobalScope('business')->where('business_id', $id)->whereIn('voucher_type', CategoryVouchers::TYPES)->exists()) {
            return;
        }

        $codes = Account::withoutGlobalScope('business')->where('business_id', $id)->whereIn('code', ['1010', '5130', '5180', '4090'])
            ->pluck('id', 'code')->mapWithKeys(fn ($a, $c) => [(string) $c => (string) $a])->all();

        if (count($codes) < 4) {
            $this->command?->warn('IncomeExpenseDemoSeeder: the farm lacks 1010, 5130, 5180 or 4090; run LedgerDemoSeeder first.');

            return;
        }

        CashbookDemoSeeder::open($business);

        try {
            \Illuminate\Support\Facades\DB::transaction(fn () => $this->seed($business, $codes));
        } catch (\Throwable $e) {
            $this->command?->warn('IncomeExpenseDemoSeeder: skipped, '.$e->getMessage());
        } finally {
            Auth::forgetUser();
            CurrentBusiness::clear();
        }
    }

    private function seed(Business $business, array $codes): void
    {
        $user = (string) $business->owner_id;
        $day = fn (int $ago) => Carbon::now('Asia/Dhaka')->subDays($ago)->toDateString();
        $cycle = Schema::hasTable('operations')
            ? Operation::query()->where('operation_type', 'crop_cycle')->whereNotIn('status', OperationSettings::finalStatuses())->orderBy('starts_on')->first()
            : null;
        $plot = Asset::query()->where('asset_type', 'land')->orderBy('code')->first();
        $majid = $this->party('মজিদ', 'supplier');
        $matin = $this->party('মতিন', 'customer');

        CategoryVouchers::record($business, 'expense', [
            'voucher_date' => $day(4),
            'party_id' => (string) $majid->getKey(),
            'operation_id' => $cycle?->getKey(),
            'notes' => 'সেচের পানি, পাম্প থেকে',
            'lines' => [['account_id' => $codes['5130'], 'amount_paisa' => 150000, 'description' => 'সেচের পানি']],
            'payments' => [['account_id' => $codes['1010'], 'amount_paisa' => 50000]],
        ], $user);

        CategoryVouchers::record($business, 'expense', [
            'voucher_date' => $day(2),
            'operation_id' => $cycle?->getKey(),
            'lines' => [['account_id' => $codes['5180'], 'amount_paisa' => 55000, 'description' => 'চাষের ডিজেল']],
            'payments' => [['account_id' => $codes['1010'], 'amount_paisa' => 55000]],
        ], $user);

        CategoryVouchers::record($business, 'income', [
            'voucher_date' => $day(3),
            'lines' => [['account_id' => $codes['4090'], 'amount_paisa' => 30000, 'description' => 'পুরনো বস্তা বিক্রি']],
            'payments' => [['account_id' => $codes['1010'], 'amount_paisa' => 30000]],
        ], $user);

        CategoryVouchers::record($business, 'income', [
            'voucher_date' => $day(1),
            'party_id' => (string) $matin->getKey(),
            'asset_id' => $plot?->getKey(),
            'lines' => [['account_id' => $codes['4090'], 'amount_paisa' => 40000, 'description' => 'ঘাস বিক্রি']],
            'payments' => [],
        ], $user);
    }

    /** A party of the farm by name, made when missing (roles are added by the voucher when a due is posted). */
    private function party(string $name, string $role): Party
    {
        $party = Party::query()->where('name', $name)->first() ?? Party::query()->create(['name' => $name, 'village' => 'রামপুর']);

        if (! $party->roles()->where('role_key', $role)->exists()) {
            $party->roles()->create(['role_key' => $role]);
        }

        return $party;
    }
}
