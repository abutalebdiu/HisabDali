<?php

namespace App\Modules\RecurringBills\Database\Seeders;

use App\Models\Account;
use App\Models\Business;
use App\Models\Membership;
use App\Models\User;
use App\Modules\Parties\Models\Party;
use App\Modules\RecurringBills\Models\RecurringBill;
use App\Modules\RecurringBills\Models\RecurringBillRun;
use App\Modules\RecurringBills\Support\Bills;
use App\Modules\RecurringBills\Support\BillScheduler;
use App\Modules\RecurringBills\Support\BillSettings;
use App\Support\Access\CurrentBusiness;
use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Schema;

/**
 * Local demo for M13.13 on the demo shop "রহিম ট্রেডার্স" (SRS AC-M13.13-01):
 *
 *  - "দোকান ভাড়া": ৳15,000 every month on the 5th, due within 7 days,
 *    reminded 3 days before, kept as a payable to the landlord
 *    "মালিক রফিক" (each run posts an EX voucher due to him on 2010);
 *  - "পল্লী বিদ্যুৎ বিল": changes each month (about ৳2,500), on the 10th,
 *    as an expense draft;
 *  - "ইন্টারনেট বিল": ৳1,000 on the 1st, as an expense draft.
 *
 * The bills start three months ago, so the job makes their latest runs at
 * once; the oldest rent and internet runs are then marked paid from cash
 * (1010). Added by hand. Guarded: nothing happens without the tables,
 * the shop, its owner or a cash account, and it stops when the shop
 * already has recurring bills, so it is safe to run again.
 */
class RecurringBillDemoSeeder extends Seeder
{
    public function run(): void
    {
        if (! Schema::hasTable('recurring_bills') || ! Schema::hasTable('vouchers')) {
            return;
        }

        $shop = Business::query()->where('name', 'রহিম ট্রেডার্স')->first();
        $owner = $shop ? User::query()->find($shop->owner_id) : null;

        if (! $shop || $shop->status !== 'active' || ! $owner) {
            $this->command?->warn('RecurringBillDemoSeeder: রহিম ট্রেডার্স or its owner is missing or not active; no demo bills.');

            return;
        }

        if (RecurringBill::withoutGlobalScope('business')->where('business_id', $shop->getKey())->exists()) {
            return;
        }

        $membership = Membership::withoutGlobalScopes()->where('business_id', $shop->getKey())->where('user_id', $owner->getKey())->first();
        $cash = Account::withoutGlobalScope('business')->where('business_id', $shop->getKey())->where('code', '1010')->value('id');

        if (! $membership || ! $cash) {
            $this->command?->warn('RecurringBillDemoSeeder: no owner membership or cash account (1010); run LedgerDemoSeeder first.');

            return;
        }

        CurrentBusiness::set($shop, $membership);
        Auth::setUser($owner);

        try {
            $this->seed($shop, (string) $cash, (string) $owner->getKey());
        } catch (\Throwable $e) {
            $this->command?->warn('RecurringBillDemoSeeder: skipped, '.$e->getMessage());
        } finally {
            Auth::forgetUser();
            CurrentBusiness::clear();
        }
    }

    private function seed(Business $shop, string $cash, string $userId): void
    {
        $start = Carbon::now('Asia/Dhaka')->subMonths(3)->startOfMonth()->toDateString();
        $landlord = $this->party('মালিক রফিক', '01711000401', 'landlord');
        $pdb = $this->party('পল্লী বিদ্যুৎ সমিতি', '01711000402', 'supplier');
        $isp = $this->party('দ্রুতনেট ইন্টারনেট', '01711000403', 'supplier');

        $common = ['frequency' => 'monthly', 'starts_on' => $start, 'ends_on' => null, 'interval_days' => null, 'month_of_year' => null,
            'due_after_days' => 7, 'remind_before_days' => 3, 'active' => true, 'payment_account_id' => $cash, 'estimated_paisa' => null];

        $bills = [
            Bills::save($shop, null, $common + [
                'name' => 'দোকান ভাড়া', 'bill_kind' => 'rent', 'expense_account_id' => $this->heading($shop, 'rent'),
                'party_id' => $landlord->getKey(), 'day_of_month' => 5, 'amount_kind' => 'fixed', 'amount_paisa' => 1500000, 'auto_create' => 'payable',
            ], $userId),
            Bills::save($shop, null, array_replace($common, [
                'name' => 'পল্লী বিদ্যুৎ বিল', 'bill_kind' => 'electricity', 'expense_account_id' => $this->heading($shop, 'electricity'),
                'party_id' => $pdb->getKey(), 'day_of_month' => 10, 'amount_kind' => 'variable', 'amount_paisa' => null, 'estimated_paisa' => 250000,
                'auto_create' => 'draft', 'due_after_days' => 10,
            ]), $userId),
            Bills::save($shop, null, $common + [
                'name' => 'ইন্টারনেট বিল', 'bill_kind' => 'internet', 'expense_account_id' => $this->heading($shop, 'internet'),
                'party_id' => $isp->getKey(), 'day_of_month' => 1, 'amount_kind' => 'fixed', 'amount_paisa' => 100000, 'auto_create' => 'draft',
            ], $userId),
        ];

        foreach ($bills as $bill) {
            BillScheduler::makeRuns($bill);
        }

        // The oldest run of the rent and the internet bill: paid from cash a few days after the bill date.
        foreach ([$bills[0], $bills[2]] as $bill) {
            $run = RecurringBillRun::withoutGlobalScope('business')->where('recurring_bill_id', $bill->getKey())->orderBy('bill_date')->first();

            if ($run && $run->amount_paisa) {
                $paidOn = Carbon::parse($run->bill_date)->addDays(3);
                $paidOn = $paidOn->gt(Carbon::now('Asia/Dhaka')) ? Carbon::now('Asia/Dhaka') : $paidOn;

                Bills::pay($run, ['amount_paisa' => (int) $run->amount_paisa, 'paid_on' => $paidOn->toDateString(),
                    'payment_account_id' => $cash, 'note' => null], $userId);
            }
        }

        BillScheduler::remind(BillSettings::today());
    }

    private function party(string $name, string $mobile, string $role): Party
    {
        $party = Party::query()->where('name', $name)->first()
            ?? Party::query()->create(['name' => $name, 'mobile' => '+88'.$mobile]);
        $party->roles()->firstOrCreate(['role_key' => $role]);

        return $party;
    }

    private function heading(Business $shop, string $kind): string
    {
        return Bills::defaultAccountId($shop, $kind)
            ?? (string) Account::withoutGlobalScope('business')->where('business_id', $shop->getKey())->where('code', '5290')->value('id');
    }
}
