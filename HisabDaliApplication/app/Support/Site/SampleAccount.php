<?php

namespace App\Support\Site;

/**
 * Sample account data for the MS1a website screens: the signed-in person's
 * businesses, past orders and saved addresses. Nothing here is stored; the
 * real data comes with the auth module (M01), business setup (M31.02) and
 * orders (M17.03) after the screens are approved.
 */
class SampleAccount
{
    public const ORDER_STATUSES = ['taken', 'packed', 'on_the_way', 'delivered', 'cancelled'];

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

    /** Past orders, newest first. The order just placed in this browser comes first. */
    public static function orders(?array $lastOrder = null): array
    {
        $orders = [
            ['number' => 'HD-261210-4821', 'date' => '2026-12-10', 'seller' => ['bn' => 'রহিম ট্রেডার্স', 'en' => 'Rahim Traders'], 'items' => [['🍚', ['bn' => 'মিনিকেট চাল', 'en' => 'Miniket rice'], 5]], 'total' => 490, 'status' => 'on_the_way'],
            ['number' => 'HD-261202-1307', 'date' => '2026-12-02', 'seller' => ['bn' => 'মা স্টোর', 'en' => 'Ma Store'], 'items' => [['🫙', ['bn' => 'ঘানি ভাঙা সরিষার তেল', 'en' => 'Cold-pressed mustard oil'], 2], ['🧂', ['bn' => 'চিনি', 'en' => 'Sugar'], 1]], 'total' => 815, 'status' => 'delivered'],
            ['number' => 'HD-261118-9054', 'date' => '2026-11-18', 'seller' => ['bn' => 'টেক পয়েন্ট', 'en' => 'Tech Point'], 'items' => [['🔋', ['bn' => 'পাওয়ার ব্যাংক (১০০০০ mAh)', 'en' => 'Power bank (10000 mAh)'], 1]], 'total' => 1450, 'status' => 'delivered'],
            ['number' => 'HD-261105-2210', 'date' => '2026-11-05', 'seller' => ['bn' => 'সাভার সবজি ঘর', 'en' => 'Savar Sobji Ghor'], 'items' => [['🥒', ['bn' => 'লাউ', 'en' => 'Bottle gourd'], 2]], 'total' => 170, 'status' => 'cancelled'],
        ];

        if (is_array($lastOrder) && isset($lastOrder['number'], $lastOrder['cart'])) {
            $items = array_map(fn (array $l) => [$l['product']['icon'], $l['product']['name'], $l['qty']], $lastOrder['cart']['lines']);
            $sellers = array_map(fn (array $g) => $g['seller']['name'], $lastOrder['cart']['groups']);
            array_unshift($orders, [
                'number' => $lastOrder['number'],
                'date' => now()->toDateString(),
                'seller' => count($sellers) === 1 ? reset($sellers) : ['bn' => count($sellers).' জন বিক্রেতা', 'en' => count($sellers).' sellers'],
                'items' => $items,
                'total' => $lastOrder['cart']['total'],
                'status' => 'taken',
            ]);
        }

        return $orders;
    }

    /** Saved delivery addresses (filled into checkout once accounts are live). */
    public static function addresses(): array
    {
        return [
            ['label' => ['bn' => 'বাসা', 'en' => 'Home'], 'line' => 'বাড়ি ১২, রোড ৪, মিরপুর ১০', 'upazila' => 'ঢাকা উত্তর সিটি কর্পোরেশন', 'district' => 'dhaka', 'default' => true],
            ['label' => ['bn' => 'দোকান', 'en' => 'Shop'], 'line' => 'বাজার রোড, পুরাতন বাসস্ট্যান্ড', 'upazila' => 'নওগাঁ সদর', 'district' => 'naogaon', 'default' => false],
        ];
    }
}
