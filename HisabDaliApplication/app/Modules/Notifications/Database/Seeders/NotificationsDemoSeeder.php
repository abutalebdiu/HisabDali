<?php

namespace App\Modules\Notifications\Database\Seeders;

use App\Models\Business;
use App\Models\User;
use App\Modules\Notifications\Models\Notification;
use App\Modules\Notifications\Models\NotificationPreference;
use App\Modules\Notifications\Support\Notify;
use Illuminate\Database\Seeder;

/**
 * Batch 7 demo for the shop "রহিম ট্রেডার্স" (PortalDemoSeeder), sent the
 * real way through Notify so the inbox and the bell have rows:
 *  - the owner রহিম উদ্দিন: SMS balance down to 40 (read), "ইউরিয়া সার" 2
 *    bags short (unread, also to the manager করিম মিয়া, who holds the
 *    stock key), the shop rent bill due (unread);
 *  - সালমা বেগম (data entry) switched stock news off on her phone for this
 *    shop, so she gets the in-app item but no push.
 * The dedupe keys are fixed, so running it again adds nothing. Run after
 * NotificationTemplatesSeeder. Added by hand.
 */
class NotificationsDemoSeeder extends Seeder
{
    public function run(): void
    {
        $shop = Business::query()->where('name', 'রহিম ট্রেডার্স')->where('status', 'active')->first();

        if (! $shop) {
            $this->command?->warn('NotificationsDemoSeeder: no business "রহিম ট্রেডার্স"; run PortalDemoSeeder first.');

            return;
        }

        $salma = User::query()->where('mobile', '+8801711000003')->first();
        if ($salma) {
            $pref = NotificationPreference::query()->where('user_id', $salma->id)->where('business_id', $shop->id)->where('group_key', 'stock')->first()
                ?? new NotificationPreference(['group_key' => 'stock', 'channel' => 'push']);
            $pref->forceFill(['user_id' => $salma->id, 'business_id' => $shop->id, 'enabled' => false])->save();
        }

        Notify::send($shop, null, 'sms.balance_low', ['count' => 40, '_dedupe' => 'demo-sms-low'], '/panel/sms/balance');
        Notify::send($shop, null, 'stock.shortage', ['item' => 'ইউরিয়া সার', 'qty' => '২ বস্তা', '_dedupe' => 'demo-urea-short'], '/panel/stock');
        Notify::send($shop, null, 'recurring_bills.due_soon', [
            'title' => ['bn' => 'বিলের দিন', 'en' => 'Bill due'], 'body_key' => 'recurring_bills.msg.due_soon',
            'name' => 'দোকান ভাড়া', 'date' => '২০-১২-২০২৬', '_dedupe' => 'demo-rent-2026-12',
        ], '/panel/recurring_bills');

        // The SMS balance note was opened already.
        Notification::query()->where('dedupe_key', 'like', '%:demo-sms-low:%:in_app')->whereNull('read_at')
            ->update(['read_at' => now(), 'status' => Notification::READ]);
    }
}
