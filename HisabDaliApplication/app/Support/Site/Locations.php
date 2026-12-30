<?php

namespace App\Support\Site;

use App\Modules\Settings\ShopRules;

/**
 * Bangladesh's 8 divisions and 64 districts (M03 location hierarchy, first
 * two levels) for the shop's delivery rules: listing sale area (M15.13),
 * buyer location (M16.06) and delivery charge tiers (M19.08). Upazila and
 * union come from the M03 table once it is loaded; until then the buyer
 * types the upazila.
 */
class Locations
{
    /** Listing sale areas from narrowest to widest (M15.13). */
    public const SCOPES = ShopRules::SCOPES;

    /** @return array<string, array{bn: string, en: string}> */
    public static function divisions(): array
    {
        return [
            'dhaka' => ['bn' => 'ঢাকা', 'en' => 'Dhaka'],
            'chattogram' => ['bn' => 'চট্টগ্রাম', 'en' => 'Chattogram'],
            'rajshahi' => ['bn' => 'রাজশাহী', 'en' => 'Rajshahi'],
            'khulna' => ['bn' => 'খুলনা', 'en' => 'Khulna'],
            'barishal' => ['bn' => 'বরিশাল', 'en' => 'Barishal'],
            'sylhet' => ['bn' => 'সিলেট', 'en' => 'Sylhet'],
            'rangpur' => ['bn' => 'রংপুর', 'en' => 'Rangpur'],
            'mymensingh' => ['bn' => 'ময়মনসিংহ', 'en' => 'Mymensingh'],
        ];
    }

    /** @return array<string, array{bn: string, en: string, division: string}> */
    public static function districts(): array
    {
        // The list never changes while the page is made, and the shop asks it once per seller.
        static $districts = [];

        if ($districts !== []) {
            return $districts;
        }

        $rows = [
            'dhaka' => [
                'dhaka' => ['ঢাকা', 'Dhaka'], 'faridpur' => ['ফরিদপুর', 'Faridpur'], 'gazipur' => ['গাজীপুর', 'Gazipur'],
                'gopalganj' => ['গোপালগঞ্জ', 'Gopalganj'], 'kishoreganj' => ['কিশোরগঞ্জ', 'Kishoreganj'], 'madaripur' => ['মাদারীপুর', 'Madaripur'],
                'manikganj' => ['মানিকগঞ্জ', 'Manikganj'], 'munshiganj' => ['মুন্সীগঞ্জ', 'Munshiganj'], 'narayanganj' => ['নারায়ণগঞ্জ', 'Narayanganj'],
                'narsingdi' => ['নরসিংদী', 'Narsingdi'], 'rajbari' => ['রাজবাড়ী', 'Rajbari'], 'shariatpur' => ['শরীয়তপুর', 'Shariatpur'],
                'tangail' => ['টাঙ্গাইল', 'Tangail'],
            ],
            'chattogram' => [
                'bandarban' => ['বান্দরবান', 'Bandarban'], 'brahmanbaria' => ['ব্রাহ্মণবাড়িয়া', 'Brahmanbaria'], 'chandpur' => ['চাঁদপুর', 'Chandpur'],
                'chattogram' => ['চট্টগ্রাম', 'Chattogram'], 'coxsbazar' => ['কক্সবাজার', "Cox's Bazar"], 'cumilla' => ['কুমিল্লা', 'Cumilla'],
                'feni' => ['ফেনী', 'Feni'], 'khagrachhari' => ['খাগড়াছড়ি', 'Khagrachhari'], 'lakshmipur' => ['লক্ষ্মীপুর', 'Lakshmipur'],
                'noakhali' => ['নোয়াখালী', 'Noakhali'], 'rangamati' => ['রাঙ্গামাটি', 'Rangamati'],
            ],
            'rajshahi' => [
                'bogura' => ['বগুড়া', 'Bogura'], 'joypurhat' => ['জয়পুরহাট', 'Joypurhat'], 'naogaon' => ['নওগাঁ', 'Naogaon'],
                'natore' => ['নাটোর', 'Natore'], 'chapainawabganj' => ['চাঁপাইনবাবগঞ্জ', 'Chapainawabganj'], 'pabna' => ['পাবনা', 'Pabna'],
                'rajshahi' => ['রাজশাহী', 'Rajshahi'], 'sirajganj' => ['সিরাজগঞ্জ', 'Sirajganj'],
            ],
            'khulna' => [
                'bagerhat' => ['বাগেরহাট', 'Bagerhat'], 'chuadanga' => ['চুয়াডাঙ্গা', 'Chuadanga'], 'jashore' => ['যশোর', 'Jashore'],
                'jhenaidah' => ['ঝিনাইদহ', 'Jhenaidah'], 'khulna' => ['খুলনা', 'Khulna'], 'kushtia' => ['কুষ্টিয়া', 'Kushtia'],
                'magura' => ['মাগুরা', 'Magura'], 'meherpur' => ['মেহেরপুর', 'Meherpur'], 'narail' => ['নড়াইল', 'Narail'],
                'satkhira' => ['সাতক্ষীরা', 'Satkhira'],
            ],
            'barishal' => [
                'barguna' => ['বরগুনা', 'Barguna'], 'barishal' => ['বরিশাল', 'Barishal'], 'bhola' => ['ভোলা', 'Bhola'],
                'jhalokati' => ['ঝালকাঠি', 'Jhalokati'], 'patuakhali' => ['পটুয়াখালী', 'Patuakhali'], 'pirojpur' => ['পিরোজপুর', 'Pirojpur'],
            ],
            'sylhet' => [
                'habiganj' => ['হবিগঞ্জ', 'Habiganj'], 'moulvibazar' => ['মৌলভীবাজার', 'Moulvibazar'], 'sunamganj' => ['সুনামগঞ্জ', 'Sunamganj'],
                'sylhet' => ['সিলেট', 'Sylhet'],
            ],
            'rangpur' => [
                'dinajpur' => ['দিনাজপুর', 'Dinajpur'], 'gaibandha' => ['গাইবান্ধা', 'Gaibandha'], 'kurigram' => ['কুড়িগ্রাম', 'Kurigram'],
                'lalmonirhat' => ['লালমনিরহাট', 'Lalmonirhat'], 'nilphamari' => ['নীলফামারী', 'Nilphamari'], 'panchagarh' => ['পঞ্চগড়', 'Panchagarh'],
                'rangpur' => ['রংপুর', 'Rangpur'], 'thakurgaon' => ['ঠাকুরগাঁও', 'Thakurgaon'],
            ],
            'mymensingh' => [
                'jamalpur' => ['জামালপুর', 'Jamalpur'], 'mymensingh' => ['ময়মনসিংহ', 'Mymensingh'], 'netrokona' => ['নেত্রকোনা', 'Netrokona'],
                'sherpur' => ['শেরপুর', 'Sherpur'],
            ],
        ];

        foreach ($rows as $division => $list) {
            foreach ($list as $key => [$bn, $en]) {
                $districts[$key] = ['bn' => $bn, 'en' => $en, 'division' => $division];
            }
        }

        return $districts;
    }

    public static function district(?string $key): ?array
    {
        return $key === null ? null : (self::districts()[$key] ?? null);
    }

    /** District key => name in the page language, grouped by division name, for a select. */
    public static function grouped(): array
    {
        $groups = [];
        foreach (self::districts() as $key => $d) {
            $groups[SampleCatalog::t(self::divisions()[$d['division']])][$key] = SampleCatalog::t($d);
        }

        return $groups;
    }

    /** District key => name in the page language, A to Z by key. */
    public static function options(): array
    {
        return array_map(fn (array $d) => SampleCatalog::t($d), self::districts());
    }

    /**
     * Charge tier from the seller to the buyer: same upazila (only when the
     * admin switched that rate on and both upazilas are known), same
     * district, same division, or anywhere else in the country.
     *
     * @param  array<string>|null  $sellerUpazila  the seller's upazila names, Bangla and English
     */
    public static function tier(string $from, string $to, ?array $sellerUpazila = null, ?string $buyerUpazila = null): string
    {
        $districts = self::districts();
        // Two records may hold a former and the present name of one upazila (batch 50).
        $same = fn () => self::sameUpazila($sellerUpazila, $buyerUpazila)
            || ($sellerUpazila && filled($buyerUpazila) && Upazilas::valid($to, $buyerUpazila) && Upazilas::current($from, (string) reset($sellerUpazila)) === Upazilas::current($to, $buyerUpazila));

        return match (true) {
            $from === $to && ShopRules::get('upazila_enabled') && $same() => 'upazila',
            $from === $to => 'district',
            ($districts[$from]['division'] ?? null) === ($districts[$to]['division'] ?? '') => 'division',
            default => 'country',
        };
    }

    /** "Savar", "সাভার" and "সাভার উপজেলা" are the same upazila. */
    public static function sameUpazila(?array $names, ?string $typed): bool
    {
        $clean = fn (?string $v) => trim(mb_strtolower(preg_replace('/\s*(উপজেলা|থানা|upazila|thana)\s*$/iu', '', (string) $v)));
        $typed = $clean($typed);

        return $typed !== '' && in_array($typed, array_map($clean, array_values($names ?? [])), true);
    }

    /** Whether a listing with this sale area can be delivered from one district to another. */
    public static function reaches(string $scope, string $from, string $to): bool
    {
        if ($scope === 'pickup') {
            return false;
        }

        $tier = self::tier($from, $to);

        return array_search($tier, self::SCOPES, true) <= array_search($scope, self::SCOPES, true);
    }
}
