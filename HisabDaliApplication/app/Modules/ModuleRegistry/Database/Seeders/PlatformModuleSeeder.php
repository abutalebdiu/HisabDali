<?php

namespace App\Modules\ModuleRegistry\Database\Seeders;

use App\Modules\ModuleRegistry\Models\PlatformModule;
use Illuminate\Database\Seeder;

/**
 * M31.01 The 85 plan modules M01–M85, from the headings and the summary
 * table of Plan/01_Modules_SubModules.md (version 4, 13 December 2026):
 * code, names, layer, first release, hard dependencies and the "ঐচ্ছিক"
 * (optional) ones. Written here as a PHP array, never read from the
 * markdown at run time.
 *
 * Starting rollout: always-on modules (Plan: M01–M04, M10, M13, M22–M26,
 * M31, M32) and built modules are on for everyone; the rest are off until
 * they are built. Running it again updates names, layer, release,
 * dependencies and "always on" from this list, and never touches the
 * rollout the admin set.
 */
class PlatformModuleSeeder extends Seeder
{
    /** Always on, cannot be switched off (Plan/01 and Plan/06 §1). */
    public const ALWAYS_ON = ['M01', 'M02', 'M03', 'M04', 'M10', 'M13', 'M22', 'M23', 'M24', 'M25', 'M26', 'M31', 'M32'];

    /** Modules with pages in this code base today (batch 1, 13 December 2026). Update as modules are built. */
    public const BUILT = ['M01', 'M02', 'M03', 'M04', 'M05', 'M06', 'M07', 'M08', 'M09', 'M10', 'M11', 'M12', 'M14', 'M15', 'M24', 'M27', 'M28', 'M29', 'M30', 'M31', 'M33', 'M34', 'M35', 'M36', 'M37', 'M38', 'M39', 'M40', 'M41', 'M42', 'M43', 'M44', 'M45', 'M46', 'M47', 'M48', 'M49', 'M50', 'M51', 'M52', 'M53', 'M54', 'M55', 'M56', 'M57', 'M58', 'M59', 'M60', 'M61', 'M62', 'M63', 'M64', 'M65', 'M66', 'M67', 'M68', 'M69', 'M70', 'M71', 'M72', 'M73', 'M74', 'M75', 'M76', 'M77', 'M78', 'M82', 'M83', 'M84', 'M85', 'M79', 'M80', 'M81'];

    /**
     * code => [name bn, name en, layer, first release, depends on, optional (ঐচ্ছিক)]
     *
     * @return array<string, array{0: string, 1: string, 2: string, 3: string, 4: list<string>, 5: list<string>}>
     */
    public static function modules(): array
    {
        return [
            'M01' => ['অ্যাকাউন্ট ও লগইন', 'Account & Authentication', 'core', 'r1', ['M22'], []],
            'M02' => ['ব্যবসা ও অনুমতি', 'Business & Permission', 'core', 'r1', ['M01', 'M31'], []],
            'M03' => ['লোকেশন', 'Location', 'core', 'r1', [], []],
            'M04' => ['মূল তথ্য (মাস্টার ডাটা)', 'Master Data', 'core', 'r1', ['M03'], []],
            'M05' => ['জমি ও খামার', 'Farm & Land', 'agri', 'r1', ['M02', 'M03', 'M04', 'M33'], []],
            'M06' => ['ফসলের মৌসুম ও কাজ', 'Crop Cycle & Activity', 'agri', 'r1', ['M04', 'M05', 'M09', 'M41'], []],
            'M07' => ['মজুর ও যন্ত্র', 'Labor & Machinery', 'agri', 'r1', ['M05', 'M06', 'M13', 'M33'], []],
            'M08' => ['ফসল তোলা', 'Harvest', 'agri', 'r1', ['M06', 'M09', 'M13'], []],
            'M09' => ['স্টক', 'Inventory', 'core', 'r1', ['M02', 'M04'], []],
            'M10' => ['পার্টি: সাপ্লায়ার, কাস্টমার ও অন্যান্য', 'Party: Supplier, Customer & others', 'core', 'r1', ['M02', 'M03', 'M22', 'M32'], []],
            'M11' => ['কেনা ও সাপ্লায়ার', 'Purchase', 'core', 'r1', ['M09', 'M10', 'M13'], []],
            'M12' => ['বিক্রি ও ইনভয়েস', 'Sales', 'core', 'r1', ['M09', 'M10', 'M13'], []],
            'M13' => ['হিসাব ও অর্থ', 'Accounting & Finance', 'core', 'r1', ['M02', 'M04'], ['M09', 'M33']],
            'M14' => ['দোকান / POS', 'Shop / POS', 'commerce', 'r2', ['M09', 'M12', 'M13'], []],
            'M15' => ['অনলাইনে বিক্রি (Seller Center)', 'Seller Center', 'commerce', 'r2', ['M02', 'M03', 'M09', 'M34'], ['M17', 'M18']],
            'M16' => ['অনলাইন দোকান', 'Storefront & Catalog', 'commerce', 'r2', ['M03', 'M04', 'M15'], []],
            'M17' => ['কার্ট ও অর্ডার', 'Cart, Checkout & Order', 'commerce', 'r2', ['M03', 'M09', 'M16'], []],
            'M18' => ['পেমেন্ট', 'Payment & Settlement', 'commerce', 'r2', ['M13', 'M17', 'M19'], []],
            'M19' => ['ডেলিভারি', 'Delivery', 'commerce', 'r2', ['M03', 'M17'], []],
            'M20' => ['রিভিউ, সাপোর্ট ও অভিযোগ', 'Review, Support & Dispute', 'commerce', 'r2', ['M01', 'M17'], []],
            'M21' => ['অফার ও প্রমোশন', 'Promotion', 'commerce', 'r2', ['M16', 'M17'], []],
            'M22' => ['নোটিফিকেশন ও SMS', 'Notification', 'core', 'r1', [], []],
            'M23' => ['রিপোর্ট ও ড্যাশবোর্ড', 'Reports & Dashboard', 'core', 'r1', ['M13', 'M31'], []],
            'M24' => ['অ্যাডমিন প্যানেল', 'Admin Panel', 'core', 'r1', ['M01', 'M02'], []],
            'M25' => ['অফলাইন সিঙ্ক', 'Offline Sync', 'core', 'r1', ['M01', 'M02', 'M31'], []],
            'M26' => ['নিরাপত্তা ও নিয়ম মানা', 'Security & Compliance', 'core', 'r1', ['M01', 'M02'], []],
            'M27' => ['AI কৃষি পরামর্শ', 'AI Farm Advice', 'agri', 'r4', ['M04', 'M06', 'M36'], []],
            'M28' => ['আবহাওয়া ও ফসলের সতর্কতা', 'Weather & Crop Alert', 'agri', 'r4', ['M03', 'M06', 'M22'], []],
            'M29' => ['বাজার দর / হাট দর', 'Market Prices', 'agri', 'r4', ['M03', 'M04'], []],
            'M30' => ['গবাদি পশু ও মাছ চাষ', 'Livestock & Fish', 'agri', 'r4', ['M05'], []],
            'M31' => ['মডিউল, ব্যবসার ধরন ও ফিল্ড', 'Module Registry, Business Type & Field Definition', 'core', 'r1', ['M02'], []],
            'M32' => ['সাবস্ক্রিপশন ও বিল', 'Subscription & Billing', 'core', 'r1', ['M13', 'M22', 'M31'], []],
            'M33' => ['সম্পদের তালিকা', 'Asset Register', 'core', 'r1', ['M02', 'M13', 'M31'], []],
            'M34' => ['কাগজপত্র ও মেয়াদ', 'Documents & Expiry', 'core', 'r1', ['M02', 'M22'], ['M33']],
            'M35' => ['QR ও পাবলিক পাতা', 'QR & Public Page', 'core', 'r2', ['M09', 'M33', 'M34'], []],
            'M36' => ['AI সহকারী', 'AI Assistant', 'ai', 'r1', ['M02', 'M13', 'M31'], []],
            'M37' => ['গাড়ি ও চালক', 'Vehicle & Driver', 'transport', 'r3', ['M10', 'M33', 'M34', 'M41'], []],
            'M38' => ['দৈনিক জমা ও আদায়', 'Daily Collection', 'transport', 'r3', ['M13', 'M22', 'M37', 'M41'], []],
            'M39' => ['ভাড়া ও ট্রিপ', 'Rent & Trip', 'transport', 'r3', ['M10', 'M13', 'M37', 'M41'], []],
            'M40' => ['ফ্লিটের হিসাব', 'Fleet Add-on', 'transport', 'r4', ['M37', 'M38'], []],
            'M41' => ['কাজ ও সময়সূচি', 'Operation, Activity & Schedule', 'core', 'r1', ['M02', 'M13', 'M22', 'M31'], ['M33']],
            'M42' => ['সেলুন ও বিউটি পার্লার', 'Salon & Beauty Parlour', 'service', 'r4', ['M10', 'M13', 'M14', 'M22', 'M41'], []],
            'M43' => ['লন্ড্রি ও ড্রাই ক্লিনিং', 'Laundry & Dry Cleaning', 'service', 'r4', ['M10', 'M13', 'M14', 'M22', 'M41'], []],
            'M44' => ['ট্রাভেল এজেন্সি, হজ্জ ও ওমরাহ', 'Travel Agency, Hajj & Umrah', 'service', 'r4', ['M10', 'M13', 'M22', 'M34', 'M41'], []],
            'M45' => ['নির্মাণ ঠিকাদার', 'Construction Contractor', 'service', 'r4', ['M09', 'M10', 'M13', 'M33', 'M41'], []],
            'M46' => ['প্রিন্টিং প্রেস', 'Printing Press', 'service', 'r4', ['M09', 'M10', 'M13', 'M41'], []],
            'M47' => ['ফ্রিল্যান্সার ও আইটি এজেন্সি', 'Freelancer & IT Agency', 'service', 'r4', ['M10', 'M13', 'M34', 'M41'], []],
            'M48' => ['মসজিদ ব্যবস্থাপনা', 'Mosque Management', 'community', 'r4', ['M10', 'M13', 'M22', 'M33', 'M35', 'M41'], []],
            'M49' => ['সমিতি ও সমবায়', 'Association & Cooperative', 'community', 'r4', ['M10', 'M13', 'M22', 'M41'], []],
            'M50' => ['ফ্ল্যাট মালিক সমিতি', "Apartment Owners' Association", 'community', 'r4', ['M10', 'M13', 'M22', 'M33', 'M41'], []],
            'M51' => ['ক্লাব, এনজিও ও ট্রাস্ট', 'Club, NGO & Trust', 'community', 'r4', ['M10', 'M13', 'M22', 'M41'], []],
            'M52' => ['ব্যক্তিগত হিসাব', 'Personal Finance', 'personal', 'r4', ['M10', 'M13', 'M22', 'M41'], []],
            'M53' => ['পারিবারিক বাজেট', 'Family Budget', 'personal', 'r4', ['M13', 'M22', 'M41', 'M52'], []],
            'M54' => ['মেস ব্যবস্থাপনা', 'Mess Management', 'personal', 'r4', ['M10', 'M13', 'M22', 'M41'], []],
            'M55' => ['বাড়িওয়ালা ও বাড়িভাড়া', 'Landlord & Rent', 'personal', 'r4', ['M10', 'M13', 'M22', 'M33', 'M34', 'M41'], []],
            'M56' => ['ব্যক্তিগত সহকারী', 'Personal Assistant', 'personal', 'r4', ['M22', 'M34', 'M36', 'M41'], []],
            'M57' => ['পোল্ট্রি খামার', 'Poultry Farm', 'agri', 'r4', ['M05', 'M09', 'M13', 'M22', 'M41'], []],
            'M58' => ['ডেইরি খামার', 'Dairy Farm', 'agri', 'r4', ['M05', 'M09', 'M10', 'M13', 'M33', 'M41'], []],
            'M59' => ['গরু মোটাতাজাকরণ', 'Cattle Fattening', 'agri', 'r4', ['M09', 'M10', 'M13', 'M33', 'M41'], []],
            'M60' => ['ফিড ও পশু ওষুধের দোকান', 'Feed & Vet Medicine Shop', 'agri', 'r4', ['M09', 'M10', 'M11', 'M12', 'M14', 'M34'], []],
            'M61' => ['রাইস মিল ও কোল্ড স্টোরেজ', 'Rice Mill & Cold Storage', 'agri', 'r4', ['M09', 'M10', 'M13', 'M34', 'M41'], []],
            'M62' => ['কাপড় ও টেইলারিং', 'Clothing & Tailoring', 'shop', 'r4', ['M09', 'M10', 'M14', 'M22', 'M41'], []],
            'M63' => ['মোবাইল ও ইলেকট্রনিক্সের দোকান', 'Mobile & Electronics Shop', 'shop', 'r4', ['M09', 'M10', 'M14', 'M34', 'M41'], []],
            'M64' => ['হার্ডওয়্যার ও নির্মাণ সামগ্রী', 'Hardware & Building Materials', 'shop', 'r4', ['M09', 'M10', 'M11', 'M12', 'M14'], []],
            'M65' => ['মোবাইল ব্যাংকিং এজেন্ট', 'Mobile Banking Agent', 'shop', 'r4', ['M13', 'M22', 'M41'], []],
            'M66' => ['বই ও স্টেশনারি', 'Books & Stationery', 'shop', 'r4', ['M09', 'M10', 'M14'], []],
            'M67' => ['বেকারি ও মিষ্টির দোকান', 'Bakery & Sweets', 'food', 'r4', ['M09', 'M10', 'M14', 'M41'], []],
            'M68' => ['ক্যাটারিং, ডেকোরেটর ও কমিউনিটি সেন্টার', 'Catering, Decorator & Community Center', 'food', 'r4', ['M09', 'M10', 'M13', 'M33', 'M41'], []],
            'M69' => ['হোটেল, গেস্ট হাউস ও রিসোর্ট', 'Hotel, Guest House & Resort', 'food', 'r4', ['M10', 'M13', 'M14', 'M33', 'M41'], []],
            'M70' => ['ছোট কারখানা', 'Small Factory', 'make', 'r4', ['M09', 'M10', 'M11', 'M12', 'M13', 'M41'], []],
            'M71' => ['ফার্নিচার কারখানা', 'Furniture Workshop', 'make', 'r4', ['M09', 'M10', 'M14', 'M41'], []],
            'M72' => ['ইটভাটা', 'Brick Kiln', 'make', 'r4', ['M09', 'M10', 'M13', 'M34', 'M41'], []],
            'M73' => ['স্কুল ও মাদ্রাসা', 'School & Madrasa', 'education', 'r4', ['M10', 'M13', 'M22', 'M41'], []],
            'M74' => ['কোচিং সেন্টার', 'Coaching Center', 'education', 'r4', ['M10', 'M13', 'M22', 'M41'], []],
            'M75' => ['প্রাইভেট টিউটর', 'Private Tutor', 'education', 'r4', ['M10', 'M13', 'M22', 'M41'], []],
            'M76' => ['ডাক্তারের চেম্বার', 'Doctor Chamber', 'health', 'r4', ['M10', 'M13', 'M22', 'M41'], []],
            'M77' => ['ডায়াগনস্টিক সেন্টার', 'Diagnostic Center', 'health', 'r4', ['M09', 'M10', 'M13', 'M22', 'M41'], []],
            'M78' => ['পশু চিকিৎসা ক্লিনিক', 'Vet Clinic', 'health', 'r4', ['M09', 'M10', 'M14', 'M41'], []],
            'M79' => ['HR ও বেতন', 'HR & Payroll', 'core', 'r2', ['M02', 'M10', 'M13', 'M22'], ['M41']],
            'M80' => ['ব্যক্তিগত বিজ্ঞাপন', 'Classifieds', 'commerce', 'r2', ['M02', 'M03', 'M22', 'M26'], ['M18', 'M32', 'M36']],
            'M81' => ['সেবা বুকিং', 'Service Booking (Home Service)', 'commerce', 'r3', ['M02', 'M03', 'M10', 'M22', 'M41'], ['M09', 'M13', 'M18', 'M32', 'M80']],
            'M82' => ['রেস্টুরেন্ট ও খাবারের হোটেল', 'Restaurant & Food Hotel', 'food', 'r4', ['M09', 'M10', 'M12', 'M14', 'M41'], []],
            'M83' => ['ফার্মেসি (ওষুধের দোকান)', 'Pharmacy', 'shop', 'r4', ['M09', 'M10', 'M11', 'M12', 'M14', 'M34'], []],
            'M84' => ['গ্যারেজ ও ওয়ার্কশপ', 'Garage & Workshop', 'service', 'r4', ['M09', 'M10', 'M12', 'M34', 'M41'], []],
            'M85' => ['মাছ চাষ ও হ্যাচারি', 'Fish Farm & Hatchery', 'agri', 'r4', ['M05', 'M09', 'M10', 'M13', 'M41'], []],
        ];
    }

    public function run(): void
    {
        foreach (self::modules() as $code => [$bn, $en, $layer, $release, $depends, $optional]) {
            // The model takes no mass assignment, so the key is set with forceFill.
            $module = PlatformModule::where('key', $code)->first() ?? new PlatformModule;
            $alwaysOn = in_array($code, self::ALWAYS_ON, true);

            $module->forceFill([
                'key' => $code,
                'name_bn' => $bn,
                'name_en' => $en,
                'layer' => $layer,
                'release' => $release,
                'always_on' => $alwaysOn,
                'depends_on' => $depends,
                'optional_deps' => $optional,
                'sort' => (int) substr($code, 1) * 10,
            ]);

            // "built" only moves forward; the rollout is the admin's once the row exists.
            if (! $module->exists || in_array($code, self::BUILT, true)) {
                $module->status = in_array($code, self::BUILT, true) ? PlatformModule::BUILT : PlatformModule::COMING;
            }

            if (! $module->exists) {
                $module->rollout = $alwaysOn || in_array($code, self::BUILT, true) ? PlatformModule::ROLLOUT_ALL : PlatformModule::ROLLOUT_OFF;
                $module->pilot_districts = [];
            }

            $module->save();
        }
    }
}
