<?php

namespace App\Modules\Sms\Database\Seeders;

use App\Models\Business;
use App\Models\Membership;
use App\Models\User;
use App\Modules\Parties\Models\Party;
use App\Modules\Sms\Models\SmsWalletEntry;
use App\Modules\Sms\Support\BusinessSms;
use App\Modules\Sms\Support\SmsWallet;
use App\Support\Access\CurrentBusiness;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Schema;

/**
 * Local demo for M22.06 / M22.07 on "রহিম ট্রেডার্স" (PortalDemoSeeder):
 * 200 free SMS (grant) and a 1,000 SMS pack (purchase), a low-balance
 * limit of 100, and four SMS through BusinessSms (the log gateway: nothing
 * really goes out): a statement to নাসির পাইকার that arrived, a dues
 * reminder to সোহেল রানা still "sent", a receipt to জামাল হক that failed and
 * came back to the balance, and one to a wrong number (logged, not charged).
 *
 * Guarded: does nothing without the shop, its owner or the SMS tables.
 * Safe to run again: skipped when the shop's wallet already has entries.
 * Run after PortalDemoSeeder.
 */
class SmsDemoSeeder extends Seeder
{
    public function run(): void
    {
        $shop = Business::query()->where('name', 'রহিম ট্রেডার্স')->first();
        $owner = User::query()->where('mobile', '+8801711000001')->first();

        if (! $shop || ! $owner || ! Schema::hasTable('sms_wallets') || ! Schema::hasTable('sms_messages')) {
            $this->command?->warn('SmsDemoSeeder: রহিম ট্রেডার্স, its owner or the SMS tables are missing; nothing seeded.');

            return;
        }

        if (SmsWalletEntry::withoutGlobalScope('business')->where('business_id', $shop->getKey())->exists()) {
            $this->command?->info('SmsDemoSeeder: রহিম ট্রেডার্স already has SMS entries; nothing seeded.');

            return;
        }

        $membership = Membership::withoutGlobalScopes()->where('business_id', $shop->getKey())->where('user_id', $owner->getKey())->first();
        if ($membership) {
            CurrentBusiness::set($shop, $membership);
        }

        try {
            $userId = (string) $owner->getKey();

            $shop->forceFill(['settings' => [...(array) ($shop->settings ?? []), 'sms' => ['low_balance_alert' => 100]]])->save();

            SmsWallet::credit($shop, 200, 'grant', null, null, 'শুরুতে ফ্রি SMS');
            SmsWallet::credit($shop, 1000, 'purchase', null, $userId, '১,০০০ SMS-এর প্যাক (ডেমো)');

            $party = fn (string $name) => Party::withoutGlobalScope('business')->where('business_id', $shop->getKey())->where('name', $name)->first();

            $nasir = $party('নাসির পাইকার');
            $statement = BusinessSms::send($shop, $nasir?->mobile ?? '01811000101',
                'রহিম ট্রেডার্স: নাসির পাইকার, আজকের বিক্রির পরে আপনার বাকি ৳৩,০০০.০০। যোগাযোগ: ০১৭১১০০০০০১',
                'statement', $nasir, null, $userId);
            if ($statement->status === 'sent') {
                BusinessSms::report($statement, 'delivered');
            }

            $sohel = $party('সোহেল রানা');
            BusinessSms::send($shop, $sohel?->mobile ?? '01811000102',
                'রহিম ট্রেডার্স: সোহেল রানা, আপনার বাকি ৳১,২৫০.৫০ অনেক দিন ধরে আছে। দয়া করে পরিশোধ করুন। ০১৭১১০০০০০১',
                'dues_reminder', $sohel, null, $userId);

            $jamal = $party('জামাল হক');
            $receipt = BusinessSms::send($shop, $jamal?->mobile ?? '01811000104',
                'Rahim Traders: Tk 600.00 received from Jamal Hoque. Thank you.',
                'receipt', $jamal, null, $userId);
            if ($receipt->status === 'sent') {
                BusinessSms::report($receipt, 'failed', 'নম্বর বন্ধ ছিল');
            }

            BusinessSms::send($shop, '0171100', 'রহিম ট্রেডার্স: পরীক্ষার SMS', 'manual', null, null, $userId);
        } catch (\Throwable $e) {
            $this->command?->warn('SmsDemoSeeder: skipped, '.$e->getMessage());
        } finally {
            CurrentBusiness::clear();
        }
    }
}
