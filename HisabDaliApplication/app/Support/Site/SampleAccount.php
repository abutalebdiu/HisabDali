<?php

namespace App\Support\Site;

/**
 * Sample account data for the MS1a website screens that are not real yet:
 * the name and place on the ads and sign-up pages. Saved addresses
 * (App\Modules\Addresses) and orders (App\Modules\ShopOrders) are real
 * since batch 13. Nothing here is stored.
 */
class SampleAccount
{
    /** Name and place shown on the account pages: from sign-up if it was just filled in, else a sample. */
    public static function person(array $signup = []): array
    {
        return [
            'name' => $signup['name'] ?? 'রহিম উদ্দিন',
            'mobile' => $signup['mobile'] ?? '01712-345678',
            'district' => $signup['district'] ?? 'dhaka',
            'upazila' => $signup['upazila'] ?? 'ঢাকা উত্তর সিটি কর্পোরেশন',
        ];
    }

    /** Businesses this person owns or works in (PG-W02 business picker). */
    public static function businesses(?array $setup = null): array
    {
        $list = [
            ['name' => ['bn' => 'রহিম ট্রেডার্স', 'en' => 'Rahim Traders'], 'type' => 'retail', 'role' => 'owner', 'plan' => ['bn' => 'ছোট ব্যবসা', 'en' => 'Small business'], 'trial_days' => 21],
            ['name' => ['bn' => 'বাড়ির হিসাব', 'en' => 'Home accounts'], 'type' => 'personal', 'role' => 'owner', 'plan' => ['bn' => 'ফ্রি', 'en' => 'Free'], 'trial_days' => null],
        ];
        if ($setup !== null && ($setup['choice'] ?? null) === 'business') {
            array_unshift($list, ['name' => ['bn' => $setup['business_name'], 'en' => $setup['business_name']], 'type' => $setup['type'], 'role' => 'owner', 'plan' => ['bn' => 'ফ্রি ট্রায়াল', 'en' => 'Free trial'], 'trial_days' => 30]);
        }

        return $list;
    }
}
