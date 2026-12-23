<?php

namespace App\Modules\SalonCustomers\Database\Seeders;

use App\Models\Business;
use App\Modules\Parties\Models\Party;
use App\Modules\SalonCustomers\Models\SalonCustomer;
use App\Modules\SalonCustomers\Support\Customers;
use App\Modules\SalonReminders\Models\SalonReminderRule as Rule;
use App\Modules\SalonReminders\Support\ReminderRules;
use App\Modules\SalonServices\Support\Services;
use App\Modules\SalonServices\Support\Staff;

/**
 * Local demo for M42.06: preferences and notes of a few customers of the
 * demo salon and two rules of reminders for the list; SMS stay off. Called by
 * SalonDemoSeeder after visits and bills. Invented; safe to run again. Added
 * by hand (batch 26).
 */
final class SalonCustomerDemo
{
    public static function fill(Business $business): void
    {
        if (SalonCustomer::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->exists()) {
            return;
        }

        $by = (string) $business->owner_id;
        $people = Party::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('status', Party::ACTIVE)->whereNotNull('mobile')->whereHas('roles', fn ($q) => $q->where('role_key', 'customer'))
            ->orderBy('created_at')->orderBy('id')->limit(3)->get();

        // The parts with visits and bills bring their own customers; without them there is one of ours.
        if ($people->isEmpty()) {
            $party = new Party(['name' => 'নাসরিন সুলতানা', 'mobile' => '+8801911000621']);
            $party->forceFill(['business_id' => $business->getKey()])->save();
            $party->roles()->create(['role_key' => 'customer']);
            $people = collect([$party]);
        }

        $service = Services::active($business)->first();
        $staff = Staff::active($business)->first();
        $notes = [['colour', 'নমুনা: গাঢ় বাদামি, রঙের নম্বর ৪'], ['style', 'নমুনা: কাঁধ পর্যন্ত, সামনে ছোট'], ['other', 'নমুনা: বিকালে আসতে পছন্দ করেন']];

        foreach ($people as $i => $party) {
            Customers::note($business, $party, $notes[$i][0], $notes[$i][1], $by);
            Customers::usual($business, $party, $staff?->getKey(), $service?->getKey());
        }

        Customers::agree($business, $people->first(), 'spoken', $by);

        foreach ([ReminderRules::find($business, Rule::DAY_BEFORE), ReminderRules::fresh($business, Rule::AFTER_SERVICE)] as $rule) {
            if (! $rule->exists) {
                ReminderRules::turn($business, $rule, true, $by);
            }
        }
    }
}
