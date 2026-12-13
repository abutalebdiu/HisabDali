<?php

namespace App\Modules\Parties\Database\Seeders;

use App\Models\Business;
use App\Modules\Parties\Models\Party;
use App\Modules\Parties\Models\PartyReminderLog;
use App\Modules\Parties\Support\PartiesSettings;
use Illuminate\Database\Seeder;

/**
 * Batch 5 demo for the shop "রহিম ট্রেডার্স" (PortalDemoSeeder parties):
 *  - M10.06 credit limits: নাসির পাইকার ৳১০,০০০ in ১৫ days, সোহেল রানা
 *    ৳২,০০০ in ৩০ days, হারুন ট্রেডার্স no credit days set;
 *  - M10.05 SMS: মিনা বেগম has no number (statement off), মতিন মিয়া said
 *    no to SMS; the owner's dues reminder is on (aged, 30 days, ৳১০০,
 *    every 15 days); one reminder to সোহেল রানা did not go for want of
 *    SMS balance, so the in-app list has a row;
 *  - M10.04 roles: জামাল হক is also a guarantor (জামিনদার), a new party
 *    রফিক মিয়া is the shop's van driver (চালক), and হারুন ট্রেডার্স's
 *    customer role was closed (he only sells to the shop now).
 * Safe to run again: it only sets values and adds what is missing.
 */
class PartiesDemoSeeder extends Seeder
{
    public function run(): void
    {
        $shop = Business::query()->where('name', 'রহিম ট্রেডার্স')->where('status', 'active')->first();

        if (! $shop) {
            $this->command?->warn('PartiesDemoSeeder: no business "রহিম ট্রেডার্স"; run PortalDemoSeeder first.');

            return;
        }

        $party = fn (string $name) => Party::withoutGlobalScope('business')->where('business_id', $shop->id)->where('name', $name)->first();

        foreach ([
            // name, credit limit (taka, null = none), days, sms_statement, sms_opt_out
            ['নাসির পাইকার', 10000, 15, true, false],
            ['সোহেল রানা', 2000, 30, true, false],
            ['জামাল হক', 5000, 30, true, false],
            ['মিনা বেগম', 0, null, false, false],
            ['মতিন মিয়া', null, null, false, true],
        ] as [$name, $limit, $days, $statement, $optOut]) {
            $p = $party($name);
            if (! $p) {
                continue;
            }
            $p->forceFill([
                'credit_limit_paisa' => $limit === null ? null : $limit * 100,
                'credit_days' => $days,
                'sms_statement' => $statement && $p->mobile !== null,
                'sms_opt_out' => $optOut,
            ])->save();
        }

        // M10.04 roles.
        $party('জামাল হক')?->roles()->create(['role_key' => 'guarantor']);

        $rafiq = $party('রফিক মিয়া');
        if (! $rafiq) {
            $rafiq = new Party(['name' => 'রফিক মিয়া', 'mobile' => '+8801811000109', 'village' => 'সাভার', 'notes' => 'দোকানের ভ্যান চালায়']);
            $rafiq->business_id = $shop->id;
            $rafiq->save();
        }
        $rafiq->roles()->create(['role_key' => 'driver']);

        $harun = $party('হারুন ট্রেডার্স');
        if ($harun) {
            $harun->roles()->create(['role_key' => 'customer']);
            $harun->allRoles()->where('role_key', 'customer')->update(['archived_at' => now()->subDays(3)]);
        }

        // M10.05 the owner's reminder rules.
        $shop->forceFill(['settings' => [
            ...(array) $shop->settings,
            'dues_reminder' => [...(array) PartiesSettings::get('reminder'), 'enabled' => true, 'mode' => 'aged', 'min_age_days' => 30, 'min_amount' => 100, 'repeat_days' => 15],
            'monthly_statement' => ['enabled' => false, 'channel' => 'sms'],
        ]])->save();

        $sohel = $party('সোহেল রানা');
        if ($sohel && ! PartyReminderLog::withoutGlobalScope('business')->where('business_id', $shop->id)->where('party_id', $sohel->id)->exists()) {
            $log = new PartyReminderLog;
            $log->forceFill([
                'business_id' => $shop->id,
                'party_id' => $sohel->id,
                'kind' => 'dues_reminder',
                'status' => PartyReminderLog::NO_BALANCE,
                'reason' => 'no_balance',
                'due_paisa' => 125050,
                'oldest_on' => '2026-12-01',
                'segments' => 1,
                'run_on' => now('Asia/Dhaka')->toDateString(),
            ])->save();
        }
    }
}
