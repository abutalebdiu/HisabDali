<?php

namespace App\Modules\Ledger\Support;

use App\Models\Account;
use App\Modules\BusinessTypes\Support\BusinessTypeCatalog;
use App\Support\Site\BusinessGuide;

/**
 * M04.06 Chart of accounts templates by business type (SRS R1 Part 2a
 * M04.06, Part 1 §5.6 "Chart of accounts template for farm").
 *
 *     ChartTemplates::keys();                 // ['farm', 'shop', 'service', 'general', 'home']
 *     ChartTemplates::accounts('farm');       // 46 rows, as in the SRS
 *     ChartTemplates::templateFor('poultry'); // 'farm'
 *
 * Each row: code, name_bn, name_en, type, subtype, parent_code,
 * is_payment_account, is_category, is_system, requires_party,
 * normal_balance, sort.
 *
 * The farm chart is the SRS draft word for word [PROPOSED-G4, waits for
 * the accountant, OI-04]. The shop, service and general charts are this
 * build's own drafts on the same code plan, so posting rules can use the
 * same codes everywhere: 1010 cash, 1100 receivable, 1200 stock, 2010
 * payable, 3010–3040 owner, 4010 sales, 4900 sales returns, 5010 cost of
 * goods sold, 5140 wages, 5220 charges, 5230 loss, 5910 and 5920 count
 * differences. They need the accountant's approval too.
 *
 * Template codes never use the ranges kept for a business's own accounts
 * (BR-M04.06-01, BR-M13.01-03; config hisabdali.ledger.custom_ranges), so
 * later additions never collide. Headings the admin adds later are in the
 * default_heads table (AccountHeads module) and are merged by
 * BusinessBooks, not here. Versioned templates edited by admins
 * (business_type_templates, PG-D11) are not built yet: this class is the
 * active version 1 of every template.
 */
class ChartTemplates
{
    /** Template keys, in list order. */
    public const KEYS = ['farm', 'shop', 'service', 'general', 'home'];

    /** Flags in the compact rows: P payment, Cat heading (খাত), Sys system, Pty party required. */
    private const FLAGS = ['P' => 'is_payment_account', 'Cat' => 'is_category', 'Sys' => 'is_system', 'Pty' => 'requires_party'];

    /** @return list<string> */
    public static function keys(): array
    {
        return self::KEYS;
    }

    public static function exists(string $key): bool
    {
        return in_array($key, self::KEYS, true);
    }

    /**
     * The template of a business type: the config map first
     * (hisabdali.ledger.type_templates), then the type's group on the
     * website (farm group → farm, shop group → shop, services, education
     * and health → service), else hisabdali.ledger.default_template. The group of a
     * type of the code stays the code's, whatever the admin shows on the site: the
     * books of businesses that have the type were made from it. A type an admin made
     * goes by the group of its row, which stays once a business has it (batch 49).
     */
    public static function templateFor(?string $businessType): string
    {
        $map = (array) LedgerSettings::get('type_templates');

        if ($businessType !== null && isset($map[$businessType]) && self::exists($map[$businessType])) {
            return $map[$businessType];
        }

        $group = $businessType !== null ? (BusinessGuide::find($businessType)['group'] ?? BusinessTypeCatalog::find($businessType)?->group) : null;
        $byGroup = ['farm' => 'farm', 'shop' => 'shop', 'service' => 'service', 'edu_health' => 'service'];

        if ($group !== null && isset($byGroup[$group])) {
            return $byGroup[$group];
        }

        $default = (string) LedgerSettings::get('default_template');

        return self::exists($default) ? $default : 'general';
    }

    /**
     * Every account of a template, parents before children.
     *
     * @return list<array{code: string, name_bn: string, name_en: string, type: string, subtype: string, parent_code: ?string, is_payment_account: bool, is_category: bool, is_system: bool, requires_party: bool, normal_balance: string, sort: int}>
     */
    public static function accounts(string $key): array
    {
        $rows = match ($key) {
            'farm' => self::farm(),
            'shop' => self::shop(),
            'service' => self::service(),
            'general' => self::general(),
            'home' => self::home(),
            default => throw new \InvalidArgumentException("Unknown chart template: {$key}"),
        };

        usort($rows, fn (array $a, array $b) => strcmp($a[0], $b[0]));
        $out = [];

        foreach ($rows as $i => [$code, $bn, $en, $type, $subtype, $flags, $parent]) {
            $row = ['code' => $code, 'name_bn' => $bn, 'name_en' => $en, 'type' => $type, 'subtype' => $subtype, 'parent_code' => $parent];

            foreach (self::FLAGS as $flag => $column) {
                $row[$column] = in_array($flag, explode(' ', $flags), true);
            }

            $row['normal_balance'] = Account::normalBalanceFor($type, $subtype);
            $row['sort'] = ($i + 1) * 10;
            $out[] = $row;
        }

        return $out;
    }

    /** Codes of the system accounts of a template (BR-M04.06-02 for farm). @return list<string> */
    public static function systemCodes(string $key): array
    {
        return array_values(array_column(array_filter(self::accounts($key), fn (array $r) => $r['is_system']), 'code'));
    }

    /** Headings (খাত) of a template. @return list<array> */
    public static function headings(string $key, ?string $type = null): array
    {
        return array_values(array_filter(self::accounts($key), fn (array $r) => $r['is_category'] && ($type === null || $r['type'] === $type)));
    }

    /** Is the code inside a range kept for a business's own accounts (BR-M13.01-03)? */
    public static function inCustomRange(string $code): bool
    {
        if (! ctype_digit($code)) {
            return false;
        }

        foreach ((array) LedgerSettings::get('custom_ranges') as [$from, $to]) {
            if ((int) $code >= $from && (int) $code <= $to) {
                return true;
            }
        }

        return false;
    }

    /**
     * Checks of BR-M04.06-01 for a list of template rows: codes unique, 4
     * digits, outside the kept ranges, parent exists, type and subtype
     * valid. Returns the problems, empty when the list is fine.
     *
     * @param  list<array>  $rows
     * @return list<string>
     */
    public static function problems(array $rows): array
    {
        $problems = [];
        $codes = array_column($rows, 'code');

        foreach (array_count_values($codes) as $code => $n) {
            if ($n > 1) {
                $problems[] = "{$code}: used {$n} times";
            }
        }

        foreach ($rows as $row) {
            $code = (string) $row['code'];

            if (! preg_match('/^\d{4}$/', $code)) {
                $problems[] = "{$code}: not 4 digits";
            }
            if (self::inCustomRange($code)) {
                $problems[] = "{$code}: inside a range kept for own accounts";
            }
            if ($row['parent_code'] !== null && ! in_array($row['parent_code'], $codes, true)) {
                $problems[] = "{$code}: parent {$row['parent_code']} missing";
            }
            if (! in_array($row['type'], Account::TYPES, true) || ! in_array($row['subtype'], Account::SUBTYPES, true)) {
                $problems[] = "{$code}: type or subtype not allowed";
            }
            if ($row['is_category'] && ! in_array($row['type'], ['income', 'expense'], true)) {
                $problems[] = "{$code}: a heading must be income or expense";
            }
        }

        return $problems;
    }

    // ---------------------------------------------------------------- templates
    // [code, name_bn, name_en, type, subtype, flags, parent_code]

    /** SRS Part 1 §5.6, all 46 rows [PROPOSED-G4]. */
    private static function farm(): array
    {
        return [
            ['1010', 'নগদ টাকা', 'Cash', 'asset', 'cash', 'P Sys', null],
            ['1020', 'ব্যাংক', 'Bank', 'asset', 'bank', 'P', null],
            ['1030', 'বিকাশ', 'bKash', 'asset', 'mobile_wallet', 'P', null],
            ['1031', 'নগদ (Nagad) ওয়ালেট', 'Nagad wallet', 'asset', 'mobile_wallet', 'P', null],
            ['1100', 'পাওনা (ক্রেতার কাছে)', 'Receivable', 'asset', 'receivable', 'Sys Pty', null],
            ['1110', 'শ্রমিকের অগ্রিম', 'Advance to workers', 'asset', 'advance', 'Sys Pty', null],
            ['1120', 'দেওয়া ঋণ ও দাদন', 'Loans and dadon given', 'asset', 'loan_given', 'Sys Pty', null],
            ['1200', 'উপকরণ মজুদ', 'Input stock', 'asset', 'inventory', 'Sys', null],
            ['1210', 'ফসল মজুদ', 'Produce stock', 'asset', 'inventory', 'Sys', null],
            ['1220', 'অন্যান্য মজুদ', 'Other stock', 'asset', 'inventory', 'Sys', null],
            ['1400', 'যন্ত্রপাতি', 'Machinery', 'asset', 'fixed_asset', '', null],
            ['1410', 'জমি (নিজস্ব)', 'Land (own)', 'asset', 'fixed_asset', '', null],
            ['2010', 'দেনা (বিক্রেতার কাছে)', 'Payable', 'liability', 'payable', 'Sys Pty', null],
            ['2020', 'বাকি মজুরি', 'Wages payable', 'liability', 'payable', 'Sys Pty', null],
            ['2100', 'নেওয়া ঋণ', 'Loans taken', 'liability', 'loan', 'Sys Pty', null],
            ['2110', 'নেওয়া দাদন', 'Dadon received', 'liability', 'loan', 'Sys Pty', null],
            ...self::owner(),
            ['4010', 'ফসল বিক্রি', 'Crop sales', 'income', 'income', 'Cat Sys', null],
            ['4020', 'অন্যান্য বিক্রি', 'Other sales', 'income', 'income', 'Cat', null],
            ['4030', 'যন্ত্র ভাড়া আয়', 'Machine hire income', 'income', 'income', 'Cat', null],
            ['4090', 'অন্যান্য আয়', 'Other income', 'income', 'income', 'Cat', null],
            ['4900', 'বিক্রি ফেরত', 'Sales returns', 'income', 'contra_income', 'Sys', null],
            ['5010', 'বিক্রিত পণ্যের খরচ', 'Cost of goods sold', 'expense', 'cogs', 'Sys', null],
            ['5100', 'বীজ ও চারা', 'Seed and seedlings', 'expense', 'expense', 'Cat', null],
            ['5110', 'সার', 'Fertilizer', 'expense', 'expense', 'Cat', null],
            ['5120', 'বালাইনাশক', 'Pesticide', 'expense', 'expense', 'Cat', null],
            ['5130', 'সেচ', 'Irrigation', 'expense', 'expense', 'Cat', null],
            ['5140', 'মজুরি', 'Wages', 'expense', 'expense', 'Cat Sys', null],
            ['5150', 'যন্ত্র ভাড়া', 'Machine hire', 'expense', 'expense', 'Cat', null],
            ['5160', 'জমি চাষ', 'Land tilling', 'expense', 'expense', 'Cat', null],
            ['5170', 'জমির লিজ', 'Land lease', 'expense', 'expense', 'Cat', null],
            ['5175', 'জমির মালিকের ভাগ', 'Landlord share', 'expense', 'expense', 'Sys', null],
            ['5180', 'জ্বালানি', 'Fuel', 'expense', 'expense', 'Cat', null],
            ['5190', 'মেরামত', 'Repairs', 'expense', 'expense', 'Cat', null],
            ['5200', 'পরিবহন', 'Transport', 'expense', 'expense', 'Cat', null],
            ['5210', 'ঋণের খরচ ও সুদ', 'Loan charges and interest', 'expense', 'expense', 'Cat', null],
            ['5220', 'ব্যাংক ও মোবাইল চার্জ', 'Bank and mobile charges', 'expense', 'expense', 'Cat Sys', null],
            ['5230', 'নষ্ট ও ক্ষতি', 'Spoilage and loss', 'expense', 'expense', 'Sys', null],
            ['5240', 'দান', 'Donation', 'expense', 'expense', 'Sys', null],
            ['5290', 'অন্যান্য খরচ', 'Other expenses', 'expense', 'expense', 'Cat', null],
            ['5900', 'ফসলের খরচ মজুদে গেল', 'Crop cost moved to stock', 'expense', 'contra_expense', 'Sys', null],
            ['5910', 'মজুদ মেলানো', 'Stock count difference', 'expense', 'expense', 'Sys', null],
            ['5920', 'টাকা মেলানোর পার্থক্য', 'Cash count difference', 'expense', 'expense', 'Sys', null],
        ];
    }

    /** Shops, wholesale and trade [build draft]. */
    private static function shop(): array
    {
        return [
            ...self::money(),
            ['1100', 'পাওনা (ক্রেতার কাছে)', 'Receivable', 'asset', 'receivable', 'Sys Pty', null],
            ['1110', 'কর্মীর অগ্রিম', 'Advance to staff', 'asset', 'advance', 'Sys Pty', null],
            ['1120', 'দেওয়া ঋণ', 'Loans given', 'asset', 'loan_given', 'Sys Pty', null],
            ['1130', 'স্টাফের হাতে অগ্রিম', 'Staff cash advance', 'asset', 'advance', 'Sys Pty', null],
            ['1200', 'বিক্রির মালের মজুদ', 'Goods stock', 'asset', 'inventory', 'Sys', null],
            ['1220', 'অন্যান্য মজুদ', 'Other stock', 'asset', 'inventory', 'Sys', null],
            ['1400', 'দোকানের আসবাব ও যন্ত্র', 'Shop fittings and equipment', 'asset', 'fixed_asset', '', null],
            ['1420', 'জামানত (অগ্রিম ভাড়া)', 'Security deposit', 'asset', 'fixed_asset', '', null],
            ...self::liabilities('বাকি বেতন', 'Salaries payable'),
            ...self::owner(),
            ['4010', 'পণ্য বিক্রি', 'Sales', 'income', 'income', 'Cat Sys', null],
            ['4020', 'সেবা ও মেরামত আয়', 'Service income', 'income', 'income', 'Cat', null],
            ['4030', 'ডেলিভারি চার্জ আয়', 'Delivery charges received', 'income', 'income', 'Cat', null],
            ['4090', 'অন্যান্য আয়', 'Other income', 'income', 'income', 'Cat', null],
            ['4900', 'বিক্রি ফেরত', 'Sales returns', 'income', 'contra_income', 'Sys', null],
            ['5010', 'বিক্রিত মালের খরচ', 'Cost of goods sold', 'expense', 'cogs', 'Sys', null],
            ['5100', 'দোকান ভাড়া', 'Shop rent', 'expense', 'expense', 'Cat', null],
            ['5110', 'বিদ্যুৎ বিল', 'Electricity', 'expense', 'expense', 'Cat', null],
            ['5120', 'মাল আনা ও পরিবহন', 'Carriage and transport', 'expense', 'expense', 'Cat', null],
            ['5130', 'ব্যাগ ও প্যাকেট', 'Bags and packing', 'expense', 'expense', 'Cat', null],
            ['5140', 'বেতন ও মজুরি', 'Salaries and wages', 'expense', 'expense', 'Cat Sys', null],
            ['5150', 'মোবাইল ও ইন্টারনেট', 'Mobile and internet', 'expense', 'expense', 'Cat', null],
            ['5160', 'মেরামত', 'Repairs', 'expense', 'expense', 'Cat', null],
            ['5170', 'চা-নাস্তা ও আপ্যায়ন', 'Tea and hospitality', 'expense', 'expense', 'Cat', null],
            ['5180', 'ট্রেড লাইসেন্স ও ফি', 'Trade licence and fees', 'expense', 'expense', 'Cat', null],
            ['5190', 'বিজ্ঞাপন ও প্রচার', 'Advertising', 'expense', 'expense', 'Cat', null],
            ['5210', 'ঋণের সুদ ও খরচ', 'Loan interest and charges', 'expense', 'expense', 'Cat', null],
            ...self::closingExpenses(),
        ];
    }

    /** Services: salon, repair, catering, school, doctor ... [build draft]. */
    private static function service(): array
    {
        return [
            ...self::money(),
            ['1100', 'পাওনা (গ্রাহকের কাছে)', 'Receivable', 'asset', 'receivable', 'Sys Pty', null],
            ['1110', 'কর্মীর অগ্রিম', 'Advance to staff', 'asset', 'advance', 'Sys Pty', null],
            ['1120', 'দেওয়া ঋণ', 'Loans given', 'asset', 'loan_given', 'Sys Pty', null],
            ['1130', 'স্টাফের হাতে অগ্রিম', 'Staff cash advance', 'asset', 'advance', 'Sys Pty', null],
            ['1200', 'মালামাল মজুদ', 'Supplies stock', 'asset', 'inventory', 'Sys', null],
            ['1400', 'যন্ত্রপাতি ও আসবাব', 'Equipment and furniture', 'asset', 'fixed_asset', '', null],
            ...self::liabilities('বাকি বেতন', 'Salaries payable'),
            ...self::owner(),
            ['4010', 'সেবার আয়', 'Service income', 'income', 'income', 'Cat Sys', null],
            ['4020', 'পণ্য বিক্রি', 'Goods sold', 'income', 'income', 'Cat', null],
            ['4090', 'অন্যান্য আয়', 'Other income', 'income', 'income', 'Cat', null],
            ['4900', 'আয় ফেরত ও ছাড়', 'Refunds and returns', 'income', 'contra_income', 'Sys', null],
            ['5010', 'বিক্রিত পণ্যের খরচ', 'Cost of goods sold', 'expense', 'cogs', 'Sys', null],
            ['5100', 'ঘর বা দোকান ভাড়া', 'Rent', 'expense', 'expense', 'Cat', null],
            ['5110', 'বিদ্যুৎ ও গ্যাস', 'Electricity and gas', 'expense', 'expense', 'Cat', null],
            ['5120', 'যাতায়াত', 'Travel', 'expense', 'expense', 'Cat', null],
            ['5130', 'মালামাল ও উপকরণ', 'Supplies used', 'expense', 'expense', 'Cat', null],
            ['5140', 'বেতন ও মজুরি', 'Salaries and wages', 'expense', 'expense', 'Cat Sys', null],
            ['5150', 'মোবাইল ও ইন্টারনেট', 'Mobile and internet', 'expense', 'expense', 'Cat', null],
            ['5160', 'মেরামত', 'Repairs', 'expense', 'expense', 'Cat', null],
            ['5190', 'বিজ্ঞাপন ও প্রচার', 'Advertising', 'expense', 'expense', 'Cat', null],
            ['5210', 'ঋণের সুদ ও খরচ', 'Loan interest and charges', 'expense', 'expense', 'Cat', null],
            ...self::closingExpenses(),
        ];
    }

    /** Everyone else: transport, factories, associations, personal and family [build draft]. */
    private static function general(): array
    {
        return [
            ...self::money(),
            ['1100', 'পাওনা', 'Receivable', 'asset', 'receivable', 'Sys Pty', null],
            ['1110', 'অগ্রিম দেওয়া', 'Advances given', 'asset', 'advance', 'Sys Pty', null],
            ['1120', 'দেওয়া ঋণ', 'Loans given', 'asset', 'loan_given', 'Sys Pty', null],
            ['1130', 'স্টাফের হাতে অগ্রিম', 'Staff cash advance', 'asset', 'advance', 'Sys Pty', null],
            ['1200', 'মজুদ', 'Stock', 'asset', 'inventory', 'Sys', null],
            ['1400', 'যন্ত্রপাতি ও সম্পদ', 'Equipment and assets', 'asset', 'fixed_asset', '', null],
            ...self::liabilities('বাকি বেতন ও মজুরি', 'Wages payable'),
            ...self::owner(),
            ['4010', 'বিক্রি ও আয়', 'Sales and income', 'income', 'income', 'Cat Sys', null],
            ['4020', 'চাঁদা ও অনুদান', 'Contributions and grants', 'income', 'income', 'Cat', null],
            ['4090', 'অন্যান্য আয়', 'Other income', 'income', 'income', 'Cat', null],
            ['4900', 'বিক্রি ফেরত', 'Sales returns', 'income', 'contra_income', 'Sys', null],
            ['5010', 'বিক্রিত পণ্যের খরচ', 'Cost of goods sold', 'expense', 'cogs', 'Sys', null],
            ['5100', 'ভাড়া', 'Rent', 'expense', 'expense', 'Cat', null],
            ['5110', 'বিদ্যুৎ, গ্যাস ও পানি', 'Utilities', 'expense', 'expense', 'Cat', null],
            ['5120', 'যাতায়াত ও পরিবহন', 'Travel and transport', 'expense', 'expense', 'Cat', null],
            ['5130', 'খাবার ও বাজার', 'Food and groceries', 'expense', 'expense', 'Cat', null],
            ['5140', 'বেতন ও মজুরি', 'Salaries and wages', 'expense', 'expense', 'Cat Sys', null],
            ['5150', 'মোবাইল ও ইন্টারনেট', 'Mobile and internet', 'expense', 'expense', 'Cat', null],
            ['5160', 'মেরামত', 'Repairs', 'expense', 'expense', 'Cat', null],
            ['5180', 'জ্বালানি', 'Fuel', 'expense', 'expense', 'Cat', null],
            ['5210', 'ঋণের সুদ ও খরচ', 'Loan interest and charges', 'expense', 'expense', 'Cat', null],
            ...self::closingExpenses(),
        ];
    }

    /**
     * A person's own book and a family's (M52, M53; batch 32) [build draft]. The codes mean the same as in
     * the general chart, so everything that knows that one works here; what a home needs besides has its own.
     */
    private static function home(): array
    {
        return [
            ...self::money(),
            ['1100', 'পাওনা', 'Receivable', 'asset', 'receivable', 'Sys Pty', null],
            ['1110', 'অগ্রিম দেওয়া', 'Advances given', 'asset', 'advance', 'Sys Pty', null],
            ['1120', 'ধার দিয়েছি', 'Money lent', 'asset', 'loan_given', 'Sys Pty', null],
            ['1130', 'কারো হাতে দেওয়া টাকা', 'Money handed to somebody', 'asset', 'advance', 'Sys Pty', null],
            ['1200', 'মজুদ', 'Stock', 'asset', 'inventory', 'Sys', null],
            ['1400', 'জিনিসপত্র ও সম্পদ', 'Things and assets', 'asset', 'fixed_asset', '', null],
            ...self::liabilities('গৃহকর্মীর বাকি বেতন', 'Wages payable'),
            ['3010', 'শুরুর জমা', 'What there was at the start', 'equity', 'equity', 'Sys', null],
            ['3020', 'নিজের জন্য তোলা', 'Taken for oneself', 'equity', 'drawings', 'Sys', null],
            ['3030', 'শুরুর হিসাবের সমন্বয়', 'Opening balance equity', 'equity', 'opening_equity', 'Sys', null],
            ['3040', 'নিজের অন্য হিসাবের সাথে', 'With my other books', 'equity', 'inter_business', 'Sys', null],
            ['4010', 'কাজ ও বিক্রির আয়', 'Income from work and sales', 'income', 'income', 'Cat Sys', null],
            ['4030', 'বেতন ও ভাতা', 'Salary and allowances', 'income', 'income', 'Cat', null],
            ['4040', 'ব্যবসা বা পেশার আয়', 'Income from business or profession', 'income', 'income', 'Cat', null],
            ['4050', 'বাড়িভাড়া পাওয়া', 'Rent received', 'income', 'income', 'Cat', null],
            ['4060', 'কৃষি আয়', 'Income from farming', 'income', 'income', 'Cat', null],
            ['4070', 'বিদেশ থেকে পাঠানো টাকা', 'Money sent from abroad', 'income', 'income', 'Cat', null],
            ['4080', 'উপহার ও সাহায্য পাওয়া', 'Gifts and help received', 'income', 'income', 'Cat', null],
            ['4090', 'অন্যান্য আয়', 'Other income', 'income', 'income', 'Cat', null],
            ['4900', 'বিক্রি ফেরত', 'Sales returns', 'income', 'contra_income', 'Sys', null],
            ['5010', 'বিক্রিত পণ্যের খরচ', 'Cost of goods sold', 'expense', 'cogs', 'Sys', null],
            ['5100', 'বাসাভাড়া', 'House rent', 'expense', 'expense', 'Cat', null],
            ['5110', 'বিদ্যুৎ, গ্যাস ও পানি', 'Utilities', 'expense', 'expense', 'Cat', null],
            ['5120', 'যাতায়াত', 'Transport', 'expense', 'expense', 'Cat', null],
            ['5130', 'বাজার ও খাবার', 'Groceries and food', 'expense', 'expense', 'Cat', null],
            ['5140', 'গৃহকর্মী ও মজুরি', 'Household help and wages', 'expense', 'expense', 'Cat Sys', null],
            ['5150', 'মোবাইল ও ইন্টারনেট', 'Mobile and internet', 'expense', 'expense', 'Cat', null],
            ['5160', 'মেরামত', 'Repairs', 'expense', 'expense', 'Cat', null],
            ['5170', 'চিকিৎসা', 'Medical care', 'expense', 'expense', 'Cat', null],
            ['5180', 'জ্বালানি ও গাড়ি', 'Fuel and vehicle', 'expense', 'expense', 'Cat', null],
            ['5190', 'শিক্ষা', 'Education', 'expense', 'expense', 'Cat', null],
            ['5200', 'কাপড় ও নিজের জিনিস', 'Clothes and personal things', 'expense', 'expense', 'Cat', null],
            ['5210', 'ঋণের সুদ ও খরচ', 'Loan interest and charges', 'expense', 'expense', 'Cat', null],
            ['5250', 'উৎসব ও দাওয়াত', 'Festivals and invitations', 'expense', 'expense', 'Cat', null],
            ['5260', 'বেড়ানো', 'Travel and holidays', 'expense', 'expense', 'Cat', null],
            ['5270', 'দান ও উপহার', 'Charity and gifts', 'expense', 'expense', 'Cat', null],
            ...self::closingExpenses(),
        ];
    }

    /** Where the money is: the same four in every template. */
    private static function money(): array
    {
        return [
            ['1010', 'নগদ টাকা', 'Cash', 'asset', 'cash', 'P Sys', null],
            ['1020', 'ব্যাংক', 'Bank', 'asset', 'bank', 'P', null],
            ['1030', 'বিকাশ', 'bKash', 'asset', 'mobile_wallet', 'P', null],
            ['1031', 'নগদ (Nagad) ওয়ালেট', 'Nagad wallet', 'asset', 'mobile_wallet', 'P', null],
        ];
    }

    private static function liabilities(string $wagesBn, string $wagesEn): array
    {
        return [
            ['2010', 'দেনা (বিক্রেতার কাছে)', 'Payable', 'liability', 'payable', 'Sys Pty', null],
            ['2020', $wagesBn, $wagesEn, 'liability', 'payable', 'Sys Pty', null],
            ['2100', 'নেওয়া ঋণ', 'Loans taken', 'liability', 'loan', 'Sys Pty', null],
        ];
    }

    private static function owner(): array
    {
        return [
            ['3010', 'মালিকের মূলধন', 'Owner capital', 'equity', 'equity', 'Sys', null],
            ['3020', 'মালিকের উত্তোলন', 'Owner drawings', 'equity', 'drawings', 'Sys', null],
            ['3030', 'শুরুর হিসাবের সমন্বয়', 'Opening balance equity', 'equity', 'opening_equity', 'Sys', null],
            ['3040', 'নিজের অন্য ব্যবসার হিসাব', 'Inter-business account', 'equity', 'inter_business', 'Sys', null],
        ];
    }

    private static function closingExpenses(): array
    {
        return [
            ['5220', 'ব্যাংক ও মোবাইল চার্জ', 'Bank and mobile charges', 'expense', 'expense', 'Cat Sys', null],
            ['5230', 'নষ্ট ও ক্ষতি', 'Spoilage and loss', 'expense', 'expense', 'Sys', null],
            ['5240', 'দান', 'Donation', 'expense', 'expense', 'Sys', null],
            ['5290', 'অন্যান্য খরচ', 'Other expenses', 'expense', 'expense', 'Cat', null],
            ['5910', 'মজুদ মেলানো', 'Stock count difference', 'expense', 'expense', 'Sys', null],
            ['5920', 'টাকা মেলানোর পার্থক্য', 'Cash count difference', 'expense', 'expense', 'Sys', null],
        ];
    }
}
