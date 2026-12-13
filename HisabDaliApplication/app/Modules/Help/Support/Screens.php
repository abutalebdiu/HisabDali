<?php

namespace App\Modules\Help\Support;

/**
 * M01.07 Page IDs that help articles and feedback point at (SRS Part 1
 * §4.3: app pages PG-A01–A70, web panel pages PG-W01–W26). Added by hand.
 *
 *  - names(): [bn, en] per page, for the admin select and the panel lists;
 *  - screensFor('PG-W13'): a web page with the app pages it stands for
 *    (§4.3 web table), so "?" on the web sales page also finds the
 *    articles written for PG-A39–A42;
 *  - valid(): a page ID help may be written for. PG-D (admin) pages are
 *    refused: admins get no in-app help in R1.
 */
final class Screens
{
    public const PATTERN = '/^PG-[AW]\d{2}$/';

    /** Public pages whose help is readable before sign-in (FR-M01.07-01, workflow 6). */
    public const PUBLIC = ['PG-A01', 'PG-A02', 'PG-A03', 'PG-A04', 'PG-A05', 'PG-A06', 'PG-A07', 'PG-A08', 'PG-A09'];

    /** @var array<string, array{0: string, 1: string}> */
    public const APP = [
        'PG-A01' => ['শুরু', 'Splash and version check'],
        'PG-A02' => ['ভাষা বাছাই', 'Language'],
        'PG-A03' => ['মোবাইল নম্বর', 'Mobile number'],
        'PG-A04' => ['OTP যাচাই', 'Verify OTP'],
        'PG-A05' => ['সম্মতি', 'Consent'],
        'PG-A06' => ['পাসওয়ার্ড ও PIN', 'Password and PIN'],
        'PG-A07' => ['লগইন', 'Login'],
        'PG-A08' => ['PIN দিয়ে খুলুন', 'Unlock with PIN'],
        'PG-A09' => ['অ্যাকাউন্ট উদ্ধার', 'Account recovery'],
        'PG-A10' => ['ব্যবসার ধরন', 'Business type'],
        'PG-A11' => ['ব্যবসার তথ্য ও মডিউল', 'Business setup'],
        'PG-A12' => ['এলাকা বাছাই', 'Location picker'],
        'PG-A13' => ['হোম', 'Dashboard'],
        'PG-A14' => ['ব্যবসা বদল ও সার্বিক', 'Business switcher and combined view'],
        'PG-A15' => ['নতুন এন্ট্রি', 'Quick entry sheet'],
        'PG-A16' => ['খামারের তথ্য', 'Farm profile'],
        'PG-A17' => ['জমির তালিকা', 'Plot list'],
        'PG-A18' => ['জমি যোগ/বদল', 'Plot form'],
        'PG-A19' => ['জমির বিস্তারিত', 'Plot detail'],
        'PG-A20' => ['ফসলের চক্র', 'Crop cycle list'],
        'PG-A21' => ['চক্র যোগ/বদল', 'Crop cycle form'],
        'PG-A22' => ['চক্রের বিস্তারিত', 'Crop cycle detail'],
        'PG-A23' => ['কাজের এন্ট্রি', 'Activity form'],
        'PG-A24' => ['কাজের ক্যালেন্ডার', 'Crop calendar'],
        'PG-A25' => ['শ্রমিক', 'Workers'],
        'PG-A26' => ['হাজিরা ও মজুরি', 'Attendance and wages'],
        'PG-A27' => ['অগ্রিম ও বাকি মজুরি', 'Wage advance and dues'],
        'PG-A28' => ['যন্ত্র', 'Machinery'],
        'PG-A29' => ['ফসল তোলা', 'Harvest entry'],
        'PG-A30' => ['ফসলের অন্য ব্যবহার', 'Other use of crop'],
        'PG-A31' => ['মজুদ', 'Stock list'],
        'PG-A32' => ['পণ্য যোগ/বদল', 'Item form'],
        'PG-A33' => ['মজুদ সমন্বয়', 'Stock movement form'],
        'PG-A34' => ['লট', 'Lots'],
        'PG-A35' => ['গুদাম', 'Stores'],
        'PG-A36' => ['পক্ষের তালিকা', 'Parties'],
        'PG-A37' => ['পক্ষ যোগ/বদল', 'Party form'],
        'PG-A38' => ['বাকি খাতা', 'Party ledger'],
        'PG-A39' => ['বিক্রি', 'Sale form'],
        'PG-A40' => ['টাকা পেলাম', 'Collection form'],
        'PG-A41' => ['বিক্রি ফেরত', 'Sales return'],
        'PG-A42' => ['মেমো', 'Memo preview and share'],
        'PG-A43' => ['কেনা', 'Purchase form'],
        'PG-A44' => ['টাকা দিলাম', 'Supplier payment'],
        'PG-A45' => ['কেনা ফেরত', 'Purchase return'],
        'PG-A46' => ['খরচ ও আয়', 'Expense and income form'],
        'PG-A47' => ['লেনদেনের তালিকা ও বিস্তারিত', 'Voucher list and detail'],
        'PG-A48' => ['ক্যাশবুক', 'Accounts and cashbook'],
        'PG-A49' => ['টাকা স্থানান্তর', 'Transfer'],
        'PG-A50' => ['শুরুর হিসাব', 'Opening balances'],
        'PG-A51' => ['ঋণ ও দাদন', 'Loans and দাদন'],
        'PG-A52' => ['মালিকের টাকা ও নিজের ব্যবসার লেনদেন', 'Owner money and inter-business'],
        'PG-A53' => ['পাওনা-দেনা', 'Receivables and payables'],
        'PG-A54' => ['রিপোর্টের তালিকা', 'Reports hub'],
        'PG-A55' => ['লাভ-ক্ষতি', 'Profit and loss'],
        'PG-A56' => ['ফসলের খরচ ও ফলন', 'Crop cost and yield'],
        'PG-A57' => ['মজুদ, বিক্রি, খরচ, বাকি রিপোর্ট', 'Stock, sales, expense, dues reports'],
        'PG-A58' => ['বলে এন্ট্রি', 'AI entry and confirm'],
        'PG-A59' => ['প্রোফাইল', 'Profile and address'],
        'PG-A60' => ['নিরাপত্তা', 'Security: PIN, devices, change mobile'],
        'PG-A61' => ['ব্যবসার সেটিংস', 'Business settings and lock date'],
        'PG-A62' => ['কর্মী ও ভূমিকা', 'Staff and roles'],
        'PG-A63' => ['মডিউল', 'Modules'],
        'PG-A64' => ['কাগজপত্র', 'Documents and photos'],
        'PG-A65' => ['নোটিফিকেশন', 'Notifications and preferences'],
        'PG-A66' => ['সিঙ্ক অবস্থা', 'Sync status and Not sent'],
        'PG-A67' => ['সাহায্য ও মতামত', 'Help, tutorial, feedback'],
        'PG-A68' => ['ডাটা ও অ্যাকাউন্ট', 'Data export and delete account'],
        'PG-A69' => ['নীতিমালা', 'Terms and privacy'],
        'PG-A70' => ['আমন্ত্রণ গ্রহণ', 'Accept staff invite'],
    ];

    /** Web panel pages: [bn, en, app pages they stand for]. */
    public const WEB = [
        'PG-W01' => ['লগইন ও OTP', 'Login and OTP', ['PG-A03', 'PG-A04', 'PG-A07']],
        'PG-W02' => ['ব্যবসা বাছাই ও নতুন ব্যবসা', 'Business picker and setup', ['PG-A14', 'PG-A10', 'PG-A11']],
        'PG-W03' => ['হোম', 'Dashboard', ['PG-A13']],
        'PG-W04' => ['জমি', 'Plots', ['PG-A17', 'PG-A18', 'PG-A19']],
        'PG-W05' => ['ফসলের চক্র', 'Crop cycles', ['PG-A20', 'PG-A21', 'PG-A22']],
        'PG-W06' => ['মাঠের কাজ', 'Activities', ['PG-A23']],
        'PG-W07' => ['ক্যালেন্ডার', 'Calendar', ['PG-A24']],
        'PG-W08' => ['শ্রমিক ও মজুরি', 'Workers and wages', ['PG-A25', 'PG-A26', 'PG-A27']],
        'PG-W09' => ['যন্ত্র', 'Machinery', ['PG-A28']],
        'PG-W10' => ['ফসল তোলা ও লট', 'Harvest and lots', ['PG-A29', 'PG-A30', 'PG-A34']],
        'PG-W11' => ['পণ্য ও মজুদ', 'Items and stock', ['PG-A31', 'PG-A32', 'PG-A33', 'PG-A35']],
        'PG-W12' => ['পার্টি ও বাকি', 'Parties and dues', ['PG-A36', 'PG-A37', 'PG-A38']],
        'PG-W13' => ['বিক্রি', 'Sales', ['PG-A39', 'PG-A40', 'PG-A41', 'PG-A42']],
        'PG-W14' => ['কেনা', 'Purchases', ['PG-A43', 'PG-A44', 'PG-A45']],
        'PG-W15' => ['খরচ ও আয়', 'Expenses and income', ['PG-A46']],
        'PG-W16' => ['সব লেনদেন', 'All vouchers', ['PG-A47']],
        'PG-W17' => ['হিসাব, ক্যাশবুক ও স্থানান্তর', 'Accounts, cashbook, transfers', ['PG-A48', 'PG-A49', 'PG-A53']],
        'PG-W18' => ['ঋণ, দাদন ও মালিকের টাকা', 'Loans and owner money', ['PG-A51', 'PG-A52']],
        'PG-W19' => ['রিপোর্ট', 'Reports', ['PG-A54', 'PG-A55', 'PG-A56', 'PG-A57']],
        'PG-W20' => ['কাগজপত্র', 'Documents', ['PG-A64']],
        'PG-W21' => ['সেটিংস', 'Settings', ['PG-A50', 'PG-A61', 'PG-A62', 'PG-A63', 'PG-A68']],
        'PG-W22' => ['প্রোফাইল', 'Profile', ['PG-A59']],
        'PG-W23' => ['পাসওয়ার্ড ও নিরাপত্তা', 'Password and security', ['PG-A06', 'PG-A60']],
        'PG-W24' => ['পাসওয়ার্ড ভুলে গেলে', 'Forgot password', ['PG-A09']],
        'PG-W25' => ['ভাষা ও রং', 'Language and theme', ['PG-A02']],
        'PG-W26' => ['নোটিফিকেশন', 'Notifications', ['PG-A65']],
    ];

    public static function valid(?string $screen): bool
    {
        return is_string($screen) && preg_match(self::PATTERN, $screen) === 1;
    }

    /** Name of a page in the page language, "PG-A39 · বিক্রি"; the bare ID when unknown. */
    public static function label(?string $screen, ?string $locale = null): string
    {
        if ($screen === null || $screen === '') {
            return '';
        }

        $name = self::name($screen, $locale);

        return $name === null ? $screen : $screen.' · '.$name;
    }

    /** Name alone, or null when the ID is not in the list. */
    public static function name(string $screen, ?string $locale = null): ?string
    {
        $i = ($locale ?? app()->getLocale()) === 'en' ? 1 : 0;
        $row = self::APP[$screen] ?? self::WEB[$screen] ?? null;

        return $row[$i] ?? null;
    }

    /**
     * The page and the pages it stands for: a web page brings its app pages,
     * an app page brings the web page that shows it.
     *
     * @return list<string>
     */
    public static function screensFor(string $screen): array
    {
        $screens = [$screen];

        if (isset(self::WEB[$screen])) {
            $screens = [...$screens, ...self::WEB[$screen][2]];
        } else {
            foreach (self::WEB as $web => $row) {
                if (in_array($screen, $row[2], true)) {
                    $screens[] = $web;
                }
            }
        }

        return array_values(array_unique($screens));
    }

    /** id => "PG-A39 · বিক্রি" for a select, app pages first. @return array<string, string> */
    public static function options(?string $locale = null): array
    {
        $options = [];

        foreach ([...array_keys(self::APP), ...array_keys(self::WEB)] as $id) {
            $options[$id] = self::label($id, $locale);
        }

        return $options;
    }
}
