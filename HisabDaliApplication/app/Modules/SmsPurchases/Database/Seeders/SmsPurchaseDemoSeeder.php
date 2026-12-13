<?php

namespace App\Modules\SmsPurchases\Database\Seeders;

use App\Models\Business;
use App\Models\User;
use App\Modules\Sms\Support\SmsWallet;
use App\Modules\SmsPacks\Models\SmsPack;
use App\Modules\SmsPurchases\Models\SmsOrder;
use App\Modules\SmsPurchases\Support\SmsOrders;
use Illuminate\Database\Seeder;

/**
 * Local demo for M32.08 / M32.04, written by hand: two SMS orders for
 * "রহিম ট্রেডার্স".
 *
 *  - 500-SMS pack: paid by Nagad and approved by the demo super admin, so
 *    500 SMS go to the balance through SmsWallet::credit (reason purchase)
 *    and the money receipt opens;
 *  - 1000-SMS pack: paid by bKash, the claim waits in /admin/sms_payments.
 *
 * Demo transaction IDs only; no money is moved and no payment API is
 * called. Needs PortalDemoSeeder and SmsPackSeeder first (and the Sms
 * module of Agent G for the approval); does nothing when the shop or the
 * packs are missing. Running it again adds nothing.
 */
class SmsPurchaseDemoSeeder extends Seeder
{
    private const PAID_TXN = 'NG7DEMO1';

    private const WAITING_TXN = 'BK9DEMO0A1';

    public function run(): void
    {
        $shop = Business::query()->where('name', 'রহিম ট্রেডার্স')->where('status', 'active')->first();

        if ($shop === null) {
            $this->command?->warn('SmsPurchaseDemoSeeder: রহিম ট্রেডার্স is missing or not active; no demo orders.');

            return;
        }

        if (SmsOrder::query()->withoutGlobalScope('business')->where('business_id', $shop->id)->exists()) {
            return;
        }

        $small = SmsPack::query()->active()->where('sms_count', 500)->first();
        $large = SmsPack::query()->active()->where('sms_count', 1000)->first();

        if ($small === null || $large === null) {
            $this->command?->warn('SmsPurchaseDemoSeeder: the 500 and 1000 SMS packs are missing; run SmsPackSeeder first.');

            return;
        }

        $owner = $shop->owner_id;
        $admin = User::query()->where('mobile', '+8801711000009')->value('id');
        $mobile = '+8801711000001';

        // 1. Paid order (Nagad), approved by the admin.
        if (! SmsOrders::txnUsed('nagad', self::PAID_TXN)) {
            $paid = SmsOrders::place($shop, $small, 1, $owner);
            $claim = SmsOrders::claim($paid, [
                'method' => 'nagad',
                'sender_account' => $mobile,
                'txn_id' => self::PAID_TXN,
                'amount_paid_paisa' => (int) $paid->total_paisa,
                'paid_on' => now('Asia/Dhaka')->toDateString(),
            ], null, $owner);

            if ($claim && class_exists(SmsWallet::class)) {
                SmsOrders::approve($claim, (int) $paid->total_paisa, false, null, null, $admin);
            } elseif ($claim) {
                $this->command?->warn('SmsPurchaseDemoSeeder: the Sms module is missing; the Nagad claim stays waiting.');
            }
        }

        // 2. Waiting order (bKash): the claim is in the admin's queue.
        if (! SmsOrders::txnUsed('bkash', self::WAITING_TXN)) {
            $waiting = SmsOrders::place($shop, $large, 1, $owner);
            SmsOrders::claim($waiting, [
                'method' => 'bkash',
                'sender_account' => $mobile,
                'txn_id' => self::WAITING_TXN,
                'amount_paid_paisa' => (int) $waiting->total_paisa,
                'paid_on' => now('Asia/Dhaka')->toDateString(),
            ], null, $owner);
        }
    }
}
