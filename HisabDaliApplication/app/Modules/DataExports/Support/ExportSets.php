<?php

namespace App\Modules\DataExports\Support;

use App\Models\Business;
use App\Models\User;
use App\Modules\Reports\Support\ModuleSwitch;
use App\Support\Security\SensitiveData;
use App\Support\Security\SensitiveFields;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * M26.07 What goes into an export and how each row is written. Added by hand.
 *
 * A set is one sheet (Excel), one CSV file and one JSON file:
 *
 *     ['key' => 'vouchers', 'bn' => 'লেনদেন', 'en' => 'Vouchers', 'table' => 'vouchers',
 *      'module' => null, 'columns' => [...], 'query' => Builder, 'money' => [...], 'drop' => ['free_wallets' => ['form_key'], 'free_withdrawals' => ['form_key'], ...]]
 *
 * business(): the 17 sheets of BR-M26.07-02 (the summary is made by
 * ExportBuilder) plus the extra tables in export settings, each only when
 * its table exists; sets of a module switched off for the business are left
 * out and named (FR-M26.07-09). Ledger sets are always in.
 * personal(): the sets of BR-M26.07-03, only the person's own rows.
 *
 * Every row passes clean() (BR-M26.07-04, FR-M26.07-08): hash, encrypted,
 * password, token and secret columns never leave; a sensitive field is
 * shown whole only where the "reveal" list allows it for this copy (it is
 * decrypted from <field>_enc when the plain column is gone), else masked to
 * its last 4 or left out as config security.sensitive_fields says; money
 * columns in paisa become taka strings with 2 decimals ("27766.00", the
 * "_paisa" ending dropped from the heading, FR-M26.07-07); timestamps ISO
 * 8601 in Asia/Dhaka, dates YYYY-MM-DD; JSON columns stay objects for JSON
 * and become one column per key for Excel and CSV (FR-M26.07-15).
 * Document numbers keep their last 4 only (sheet 16). Nothing read here is
 * ever written to a log.
 */
final class ExportSets
{
    /** @var array<string, array<string, string>> table => column => type name */
    private static array $types = [];

    /**
     * @return array{sets: list<array<string, mixed>>, excluded: list<string>}
     */
    public static function business(Business $b): array
    {
        $id = (string) $b->getKey();
        // Batch 31 (M49.06): committees and meetings are shared by a mosque, an association, a building and a club.
        $community = \App\Modules\CommunityPeople\Support\CommunityAccess::start($b);
        // Batch 43 (M73.04, M73.05): pay without M79 and things that are given are shared by a mosque and a school or madrasa.
        $house = ModuleSwitch::on($b, 'community.mosque') ? 'community.mosque' : (ModuleSwitch::on($b, 'health.chamber') && ! ModuleSwitch::on($b, 'education.school') ? 'health.chamber' : 'education.school'); // batch 44: pay of a chamber
        // Batch 42 (M70.03, M71.03, M72.03): wages are shared by a factory, a furniture workshop and a brick kiln.
        $wages = collect(['commerce.factory', 'commerce.furniture', 'commerce.brick', 'service.garage'])->first(fn (string $m) => ModuleSwitch::on($b, $m)) ?? 'commerce.factory';
        $sets = [];
        $excluded = [];

        $add = function (array $set) use (&$sets, &$excluded, $b) {
            if (! Schema::hasTable($set['table'])) {
                return;
            }

            if ($set['module'] !== null && ! ModuleSwitch::on($b, $set['module'])) {
                $excluded[] = $set['module'];

                return;
            }

            $set['columns'] ??= Schema::getColumnListing($set['table']);
            $set['query'] ??= DB::table($set['table'])->where('business_id', $b->getKey())->orderBy(self::orderColumn($set['table']))->orderBy('id');
            $set['money'] ??= [];
            $set['drop'] ??= [];
            $sets[] = $set;
        };

        $add(['key' => 'business', 'bn' => 'ব্যবসার তথ্য', 'en' => 'Business', 'table' => 'businesses', 'module' => null,
            'query' => DB::table('businesses')->where('id', $id)->orderBy('id')]);

        $add(['key' => 'members', 'bn' => 'কর্মী ও ভূমিকা', 'en' => 'Members and roles', 'table' => 'memberships', 'module' => null,
            'columns' => ['name', 'mobile', 'role_bn', 'role_en', 'status', 'joined_at', 'removed_at', 'removed_reason', 'invite_expires_at', 'created_at'],
            'query' => DB::table('memberships as m')->leftJoin('roles as r', 'r.id', '=', 'm.role_id')
                ->where('m.business_id', $id)->orderBy('m.created_at')->orderBy('m.id')
                ->select(['m.name', 'm.mobile', 'r.name_bn as role_bn', 'r.name_en as role_en', 'm.status', 'm.joined_at', 'm.removed_at', 'm.removed_reason', 'm.invite_expires_at', 'm.created_at', 'm.id'])]);

        $add(['key' => 'accounts', 'bn' => 'হিসাবের খাতা', 'en' => 'Chart of accounts', 'table' => 'accounts', 'module' => null,
            'columns' => ['code', 'name_bn', 'name_en', 'account_type', 'subtype', 'normal_balance', 'is_payment_account', 'status', 'debit_total_paisa', 'credit_total_paisa', 'balance_paisa'],
            'money' => ['debit_total_paisa', 'credit_total_paisa', 'balance_paisa'],
            'query' => DB::table('accounts as a')
                ->leftJoinSub(DB::table('ledger_lines')->where('business_id', $id)->groupBy('account_id')
                    ->selectRaw('account_id, COALESCE(SUM(debit), 0) AS d, COALESCE(SUM(credit), 0) AS c'), 's', 's.account_id', '=', 'a.id')
                ->where('a.business_id', $id)->orderBy('a.code')->orderBy('a.id')
                ->select(['a.code', 'a.name_bn', 'a.name_en', 'a.account_type', 'a.subtype', 'a.normal_balance', 'a.is_payment_account', 'a.status', 'a.id'])
                ->selectRaw('COALESCE(s.d, 0) AS debit_total_paisa, COALESCE(s.c, 0) AS credit_total_paisa')
                ->selectRaw("CASE WHEN a.normal_balance = 'debit' THEN COALESCE(s.d, 0) - COALESCE(s.c, 0) ELSE COALESCE(s.c, 0) - COALESCE(s.d, 0) END AS balance_paisa")]);

        $add(['key' => 'vouchers', 'bn' => 'লেনদেন', 'en' => 'Vouchers', 'table' => 'vouchers', 'module' => null,
            'columns' => [...self::columns('vouchers'), 'party_name'],
            'query' => DB::table('vouchers as v')->leftJoin('parties as p', 'p.id', '=', 'v.party_id')
                ->where('v.business_id', $id)->orderBy('v.voucher_date')->orderBy('v.number')
                ->select(['v.*', 'p.name as party_name'])]);

        $add(['key' => 'voucher_lines', 'bn' => 'লেনদেনের লাইন', 'en' => 'Voucher lines', 'table' => 'voucher_lines', 'module' => null,
            'columns' => ['voucher_number', ...self::columns('voucher_lines')],
            'query' => DB::table('voucher_lines as l')->join('vouchers as v', 'v.id', '=', 'l.voucher_id')
                ->where('l.business_id', $id)->orderBy('v.voucher_date')->orderBy('v.number')->orderBy('l.line_no')
                ->select(['v.number as voucher_number', 'l.*'])]);

        $add(['key' => 'ledger_lines', 'bn' => 'খতিয়ান', 'en' => 'Ledger lines', 'table' => 'ledger_lines', 'module' => null,
            'columns' => ['entry_date', 'entry_kind', 'source_type', 'source_id', 'voucher_id', 'posted_late', 'written_on', 'is_closing', 'line_no', 'account_code', 'debit', 'credit', 'party_id', 'asset_id', 'operation_id', 'branch_id', 'description', 'entry_id'],
            'money' => ['debit', 'credit'],
            'query' => DB::table('ledger_lines as l')->join('ledger_entries as e', 'e.id', '=', 'l.entry_id')->join('accounts as a', 'a.id', '=', 'l.account_id')
                ->where('l.business_id', $id)->orderBy('l.entry_date')->orderBy('e.posted_at')->orderBy('l.entry_id')->orderBy('l.line_no')
                ->select(['l.entry_date', 'e.entry_kind', 'e.source_type', 'e.source_id', 'e.voucher_id', 'e.posted_late', 'e.written_on', 'l.is_closing', 'l.line_no', 'a.code as account_code',
                    'l.debit', 'l.credit', 'l.party_id', 'l.asset_id', 'l.operation_id', 'l.branch_id', 'l.description', 'l.entry_id'])]);

        $partyColumns = self::columns('parties');
        $add(['key' => 'parties', 'bn' => 'পক্ষ', 'en' => 'Parties', 'table' => 'parties', 'module' => 'core.party',
            'columns' => [...$partyColumns, 'roles'],
            'query' => DB::table('parties as p')->where('p.business_id', $id)->orderBy('p.name')->orderBy('p.id')
                ->select('p.*')
                ->selectRaw(Schema::hasTable('party_roles') ? "(SELECT string_agg(pr.role_key, ',' ORDER BY pr.role_key) FROM party_roles pr WHERE pr.party_id = p.id) AS roles" : 'NULL AS roles')]);

        // Batch 23: a provider of services without a shop owes HisabDali in the same tables (M81.09).
        $dues = ! ModuleSwitch::on($b, 'commerce.seller') && ModuleSwitch::on($b, 'commerce.service') ? 'commerce.service' : 'commerce.seller';

        foreach ([
            ['assets', 'জমি ও সম্পদ', 'Assets', 'core.asset'],
            ['operations', 'ফসলের চক্র', 'Operations', 'core.operation'],
            ['activities', 'কাজ', 'Activities', 'core.operation'],
            ['schedules', 'সময়সূচি', 'Schedules', 'core.operation'],
            ['schedule_occurrences', 'সময়সূচির দিন', 'Schedule occurrences', 'core.operation'],
            // Batch 25 (M28.02).
            ['crop_alerts', 'ফসলের সতর্কতা', 'Crop alerts', 'agri.weather'],
            ['crop_alert_people', 'কারা সতর্কতার SMS পায়', 'Who gets alerts by SMS', 'agri.weather'],
            ['items', 'পণ্য', 'Items', 'core.inventory'],
            ['stock_locations', 'গুদাম', 'Stores', 'core.inventory'],
            ['stock_balances', 'মজুদ', 'Stock', 'core.inventory'],
            ['item_costs', 'গড় দাম', 'Item costs', 'core.inventory'],
            ['stock_movements', 'মজুদের চলাচল', 'Stock movements', 'core.inventory'],
            ['lots', 'লট', 'Lots', 'core.inventory'],
            ['online_allotments', 'অনলাইনের মজুদ', 'Online stock', 'core.inventory'],
            ['stock_reservations', 'অর্ডারের জন্য রাখা মজুদ', 'Reserved stock', 'core.inventory'],
            ['stock_on_way', 'পথে থাকা পণ্য', 'Goods on the way', 'core.inventory'],
            ['online_listings', 'অনলাইনের পণ্য', 'Online products', 'commerce.seller'],
            ['big_listings', 'গাড়ি ও বড় যন্ত্র', 'Vehicles and big machines', 'commerce.seller'],
            ['big_listing_fees', 'গাড়ির লিস্টিং ফি', 'Listing fees of vehicles', 'commerce.seller'],
            ['featured_listings', 'সামনে রাখা পণ্য', 'Products in front', 'commerce.seller'],
            // Batch 22 (M80.12): packages of ads.
            ['ad_package_orders', 'বিজ্ঞাপনের প্যাকেজ', 'Packages of ads', null],
            ['ad_shops', 'বিজ্ঞাপনে দোকানের পাতা', 'Page of the shop among the ads', null],
            ['listing_viewings', 'কারা দেখতে এসেছেন', 'Who came to see', 'commerce.seller'],
            ['online_listing_variants', 'অনলাইনের পণ্যের মাপ ও দাম', 'Online product sizes and prices', 'commerce.seller'],
            ['seller_delivery_rules', 'Delivery ও pickup', 'Delivery and pickup', 'commerce.seller'],
            ['seller_orders', 'অনলাইন অর্ডার', 'Online orders', 'commerce.seller'],
            ['seller_order_lines', 'অনলাইন অর্ডারের পণ্য', 'Online order lines', 'commerce.seller'],
            ['seller_order_steps', 'অনলাইন অর্ডারের ধাপ', 'Online order steps', 'commerce.seller'],
            ['order_changes', 'অর্ডারের বদল', 'Changes to orders', 'commerce.seller'],
            ['order_sms', 'অর্ডারের SMS', 'SMS about orders', 'commerce.seller'],
            ['cod_records', 'টাকা কার হাতে', 'Who has the money', 'commerce.seller'],
            ['cod_remits', 'কুরিয়ারের দেওয়া টাকা', 'Money handed over by couriers', 'commerce.seller'],
            ['cod_remit_lines', 'কুরিয়ারের দেওয়া টাকার অর্ডার', 'Orders of money handed over', 'commerce.seller'],
            ['parcels', 'কুরিয়ারের পার্সেল', 'Courier parcels', 'commerce.seller'],
            ['seller_couriers', 'কুরিয়ারের অ্যাকাউন্ট', 'Courier accounts', 'commerce.seller'],
            ['agent_jobs', 'Delivery agent-এর কাজ', 'Jobs of delivery agents', 'commerce.seller'],
            ['agent_settlements', 'Delivery agent-এর টাকা ও ফি', 'Money and fees of delivery agents', 'commerce.seller'],
            ['agent_settlement_lines', 'Delivery agent-এর টাকার অর্ডার', 'Orders of agents\' money', 'commerce.seller'],
            ['delivery_tries', 'ক্রেতাকে না পাওয়া', 'Deliveries not given', 'commerce.seller'],
            ['pickup_plans', 'দোকান থেকে নেওয়ার দিন', 'Pickup days', 'commerce.seller'],
            ['order_returns', 'অনলাইনের ফেরত', 'Online returns', 'commerce.seller'],
            ['order_return_lines', 'অনলাইনের ফেরতের পণ্য', 'Online return lines', 'commerce.seller'],
            ['complaints', 'অনলাইন অর্ডারের অভিযোগ', 'Complaints about online orders', 'commerce.seller'],
            ['disputes', 'অনলাইন অর্ডারের বিরোধ', 'Disputes about online orders', 'commerce.seller'],
            ['seller_ratings', 'বিক্রেতাকে দেওয়া তারা', 'Stars for the seller', 'commerce.seller'],
            ['shop_chats', 'ক্রেতার সাথে মেসেজ', 'Talks with buyers', 'commerce.seller'],
            ['shop_chat_messages', 'ক্রেতার সাথে যা লেখা হয়েছে', 'Messages with buyers', 'commerce.seller'],
            ['shop_offers', 'অফার', 'Offers', 'commerce.seller'],
            ['coupons', 'কুপন', 'Coupons', 'commerce.seller'],
            ['coupon_uses', 'কুপনের ব্যবহার', 'Uses of coupons', 'commerce.seller'],
            ['price_talks', 'কোন পণ্যে দরদাম চলে', 'Prices that can be talked about', 'commerce.seller'],
            ['price_offers', 'দরদাম', 'Price offers', 'commerce.seller'],
            ['price_offer_lines', 'দরদামের পণ্য', 'Price offer lines', 'commerce.seller'],
            ['seller_ledger_entries', 'HisabDali-র সাথে হিসাব', 'Account with HisabDali', $dues],
            ['seller_payments', 'HisabDali-কে দেওয়া টাকা', 'Payments to HisabDali', $dues],
            ['commission_invoices', 'Commission-এর ইনভয়েস', 'Commission invoices', $dues],
            ['payment_holds', 'অনলাইনে পাওয়া টাকা', 'Money paid online', 'commerce.seller'],
            ['seller_payouts', 'পাঠানো টাকা', 'Payouts', 'commerce.seller'],
            ['seller_payout_accounts', 'টাকা নেওয়ার অ্যাকাউন্ট', 'Accounts for payouts', 'commerce.seller'],
            ['year_closes', 'বন্ধ করা অর্থবছর', 'Closed fiscal years', 'core.ledger'],
            // Batch 23 (M23.07).
            ['budgets', 'মাসের বাজেট', 'Monthly budgets', null],
            // Batch 24 (M36.06).
            ['book_warnings', 'হিসাবের সতর্কতা', 'Warnings about the books', null],
            ['bank_recons', 'ব্যাংক মেলানো', 'Bank reconciliations', 'core.ledger'],
            ['bank_recon_lines', 'ব্যাংক স্টেটমেন্টের লাইন', 'Bank statement lines', 'core.ledger'],
            ['dues_promises', 'বাকি দেওয়ার কথা', 'Promises to pay dues', 'core.party'],
            ['employees', 'কর্মচারী', 'Employees', 'hr'],
            ['employee_steps', 'কর্মচারীর যোগ, ছুটি ও ছাড়া', 'Employees joining, away and leaving', 'hr'],
            ['hr_posts', 'পদ ও বিভাগ', 'Posts and sections', 'hr'],
            ['hr_shifts', 'কাজের সময়', 'Working hours', 'hr'],
            ['hr_holidays', 'ছুটির দিন', 'Holidays', 'hr'],
            ['hr_attendances', 'কর্মচারীর হাজিরা', 'Attendance of employees', 'hr'],
            ['hr_attendance_changes', 'হাজিরার বদল', 'Changes of attendance', 'hr'],
            ['hr_months', 'হাজিরার মাস', 'Months of attendance', 'hr'],
            // Batch 19 (M79.04 to M79.08): only the owner can take the copy of a business.
            ['pay_items', 'ভাতা ও পিসের নাম', 'Names of allowances and piece work', 'hr'],
            ['pay_structures', 'কর্মচারীর বেতন', 'Pay of employees', 'hr'],
            ['pay_bonuses', 'বোনাস', 'Bonuses', 'hr'],
            ['pay_runs', 'বেতনের হিসাব', 'Salary sheets', 'hr'],
            ['pay_lines', 'কর্মচারী অনুযায়ী বেতন', 'Salary by employee', 'hr'],
            ['pay_changes', 'বেতনে হাতে যোগ বা কাটা', 'Changes of salary by hand', 'hr'],
            // Batch 19 (M79.03, M79.06, M79.09): never why somebody was away or needed money.
            ['hr_leave_kinds', 'ছুটির ধরন', 'Kinds of leave', 'hr'],
            ['hr_leaves', 'কর্মচারীর ছুটি', 'Leave of employees', 'hr'],
            ['hr_leave_days', 'ছুটির দিন ধরে হিসাব', 'Days of leave', 'hr'],
            ['hr_leave_adjusts', 'ছুটি হাতে ঠিক করা', 'Leave changed by hand', 'hr'],
            ['staff_advances', 'কর্মচারীর অগ্রিম', 'Advances to employees', 'hr'],
            ['staff_advance_entries', 'অগ্রিম শোধ', 'Advances paid back', 'hr'],
            ['staff_advance_changes', 'কিস্তির বদল', 'Changes of instalments', 'hr'],
            ['staff_payments', 'কর্মচারীকে দেওয়া টাকা', 'Payments to employees', 'hr'],
            // Batch 26 (M79.10): never the group somebody belongs to for their tax, nor the TIN.
            ['staff_tax_cards', 'কর্মচারীর করের কার্ড', 'Tax cards of employees', 'hr'],
            ['staff_tax_rows', 'বেতন থেকে কাটা কর', 'Tax kept from salaries', 'hr'],
            ['staff_tax_deposits', 'কাটা কর জমা', 'Salary tax deposited', 'hr'],
            ['staff_pf_members', 'ভবিষ্য তহবিলের সদস্য', 'Members of the provident fund', 'hr'],
            ['staff_pf_rows', 'ভবিষ্য তহবিলের খাতা', 'Register of the provident fund', 'hr'],
            ['staff_payment_runs', 'কোন বেতনের জন্য দেওয়া', 'What payments were for', 'hr'],
            // Batch 28 (M45.03): gangs, rates and payments of a contractor; the attendance itself is in the labour tables.
            // Batch 28 (M45.01).
            ['con_projects', 'ঠিকাদারি প্রকল্প', 'Projects of the contractor', 'service.contractor'],
            ['con_project_changes', 'চুক্তির বাড়তি কাজ', 'Extra work of contracts', 'service.contractor'],
            ['con_progress', 'কাজের অগ্রগতি', 'Progress of work', 'service.contractor'],
            ['con_material_papers', 'সাইটের মালের চালান ও এন্ট্রি', 'Slips and entries of materials on sites', 'service.contractor'],
            ['con_material_lines', 'সাইটের মালের তালিকা', 'Items of these entries', 'service.contractor'],
            // Batch 29 (M47.01): clients, projects and hours of a freelancer.
            ['free_clients', 'ফ্রিল্যান্স ক্লায়েন্টের তথ্য', 'Details of freelance clients', 'service.freelance'],
            ['free_projects', 'ফ্রিল্যান্স প্রকল্প', 'Freelance projects', 'service.freelance'],
            ['free_project_people', 'প্রকল্পের টিম', 'Who works on projects', 'service.freelance'],
            ['free_milestones', 'প্রকল্পের ভাগ ও মাস', 'Milestones and months of projects', 'service.freelance'],
            ['free_price_changes', 'প্রকল্পের দাম বদল', 'Prices of projects agreed anew', 'service.freelance'],
            ['free_times', 'কাজের সময়', 'Hours worked', 'service.freelance'],
            // Batch 29 (M47.02): invoices of a freelancer and the money of the clients.
            ['free_invoices', 'প্রকল্পের ইনভয়েস', 'Invoices of projects', 'service.freelance'],
            ['free_invoice_lines', 'ইনভয়েসের কাজের তালিকা', 'Work on these invoices', 'service.freelance'],
            ['free_receipts', 'ক্লায়েন্টের টাকা ও ডলার', 'Money of clients', 'service.freelance'],
            ['free_receipt_rows', 'কোন ইনভয়েসে কত টাকা গেছে', 'Money by invoice', 'service.freelance'],
            // Batch 29 (M47.04, M47.05): pay of the team, renewals for clients.
            ['free_team_people', 'টিম ও সাব-কন্ট্রাক্টর', 'Team and subcontractors', 'service.freelance'],
            ['free_team_works', 'টিমের সাথে ঠিক করা কাজ', 'Work agreed with the team', 'service.freelance'],
            ['free_team_earnings', 'টিমের পারিশ্রমিক', 'What the team earned', 'service.freelance'],
            ['free_team_runs', 'টিমকে একবারে দেওয়া টাকা', 'Payments to the team', 'service.freelance'],
            ['free_team_payments', 'টিমের কে কত পেলেন', 'What each of the team got', 'service.freelance'],
            ['free_renewals', 'ক্লায়েন্টের ডোমেইন ও হোস্টিং', 'Domains and hosting of clients', 'service.freelance'],
            ['free_renewal_steps', 'রিনিউর ইতিহাস', 'Earlier renewals', 'service.freelance'],
            // Batch 29 (M47.03): marketplaces and wallets.
            ['free_wallets', 'মার্কেটপ্লেস ও ওয়ালেট', 'Marketplaces and wallets', 'service.freelance'],
            ['free_wallet_moves', 'ওয়ালেটে আসা ও যাওয়া টাকা', 'Money in and out of wallets', 'service.freelance'],
            ['free_withdrawals', 'ওয়ালেট থেকে তোলা টাকা', 'Money taken out of wallets', 'service.freelance'],
            ['free_rates', 'লেখা দর', 'Rates written down', 'service.freelance'],
            // M45.05 (batch 28).
            ['con_bills', 'ঠিকাদারির চলতি বিল', 'Running bills', 'service.contractor'],
            ['con_bill_lines', 'চলতি বিলের কাজের তালিকা', 'Work on running bills', 'service.contractor'],
            ['con_money_entries', 'ক্লায়েন্টের টাকা ও জামানতের লেখা', 'Money of clients and settlements', 'service.contractor'],
            ['con_bill_payments', 'কোন বিলে কত টাকা গেছে', 'Money by bill', 'service.contractor'],
            ['con_deductions', 'বিল থেকে কাটা VAT ও আয়কর', 'VAT and income tax taken off bills', 'service.contractor'],
            ['con_securities', 'টেন্ডার ও কাজের জামানত', 'Tender and performance securities', 'service.contractor'],
            ['con_cost_rows', 'সাইটের যন্ত্র ও সময়', 'Machines on sites and their time', 'service.contractor'],
            ['con_gang_jobs', 'সর্দারের ঠিকা কাজ', 'Fixed price work of gangs', 'service.contractor'],
            ['con_gang_works', 'ঠিকা কাজের হওয়া অংশ', 'Work done of fixed prices', 'service.contractor'],
            ['con_attendance_details', 'হাজিরার কাজ ও ওভারটাইম', 'Trade and overtime of attendance', 'service.contractor'],
            ['con_labour_rates', 'দল ও ওভারটাইমের দর', 'Rates of gangs and overtime', 'service.contractor'],
            ['con_wage_runs', 'একসাথে দেওয়া মজুরি', 'Wages paid at one time', 'service.contractor'],
            ['con_wage_run_rows', 'একসাথে মজুরি পাওয়া শ্রমিক', 'Workers paid at one time', 'service.contractor'],
            ['con_labour_advances', 'শ্রমিক ও সর্দারের অগ্রিম', 'Advances of workers and gang leaders', 'service.contractor'],
            // Batch 28 (M46.01, M46.02): a printing press.
            ['press_papers', 'প্রেসের কাগজের দর', 'Papers of the press', 'service.press'],
            ['press_machines', 'প্রেসের মেশিনের দর', 'Machines of the press', 'service.press'],
            ['press_finishes', 'ছাপার পরের কাজের দর', 'Work after the printing', 'service.press'],
            ['press_estimates', 'ছাপার দামের হিসাব', 'Estimates of printing work', 'service.press'],
            ['press_jobs', 'ছাপার কাজের অর্ডার', 'Printing jobs', 'service.press'],
            // Batch 29 (M46.03).
            ['press_steps', 'প্রেসের ধাপের তালিকা', 'Steps of the press', 'service.press'],
            ['press_job_steps', 'ছাপার কাজের ধাপ', 'Steps of printing jobs', 'service.press'],
            ['press_proofs', 'ছাপার প্রুফ ও সম্মতি', 'Proofs of printing jobs', 'service.press'],
            ['press_deliveries', 'ছাপার কাজের ডেলিভারি', 'Deliveries of printing jobs', 'service.press'],
            // Batch 29 (M46.04, M46.05): paper and ink, work done outside.
            ['press_goods', 'প্রেসের কালি ও প্লেটের তালিকা', 'Ink and plates of the press', 'service.press'],
            ['press_uses', 'ছাপায় লাগা কাগজ ও কালির এন্ট্রি', 'Entries of paper and ink used', 'service.press'],
            ['press_use_lines', 'ছাপায় লাগা কাগজ ও কালি', 'Paper and ink used', 'service.press'],
            ['press_outside_works', 'বাইরে দেওয়া কাজের কাগজ', 'Papers of work given outside', 'service.press'],
            ['press_outside_rows', 'বাইরে দেওয়া কাজ', 'Work given outside', 'service.press'],
            ['press_outside_backs', 'বাইরে থেকে ফেরত আসা', 'What came back from outside', 'service.press'],
            ['press_outside_bills', 'বাইরের কাজের বিল', 'Bills of work done outside', 'service.press'],
            ['press_outside_bill_rows', 'বাইরের কাজের বিলের লাইন', 'Lines of those bills', 'service.press'],
            // Batch 32 (M52.01): never the pictures.
            ['home_receipts', 'খরচের কোন রসিদের ছবি রাখা আছে', 'Which pictures of receipts are kept', 'home.personal'],
            // Batch 27 (M43.01, M43.02): never the pictures.
            ['laundry_garments', 'লন্ড্রির কাপড়ের তালিকা', 'Clothes a laundry takes in', 'service.laundry'],
            ['laundry_works', 'লন্ড্রির কাজের ধরন', 'Kinds of work of a laundry', 'service.laundry'],
            ['laundry_prices', 'লন্ড্রির দাম', 'Prices of a laundry', 'service.laundry'],
            ['laundry_orders', 'লন্ড্রির অর্ডার', 'Laundry orders', 'service.laundry'],
            ['laundry_order_lines', 'অর্ডারের কাপড়', 'Clothes of laundry orders', 'service.laundry'],
            ['laundry_pieces', 'কাপড়ের ট্যাগ', 'Tags of clothes', 'service.laundry'],
            ['laundry_photos', 'কাপড়ের কোন ছবি রাখা আছে', 'Which pictures of clothes are kept', 'service.laundry'],
            // Batch 27 (M43.05, M43.06): bills, claims, who agreed to SMS and who was told.
            ['laundry_bills', 'লন্ড্রির বিল', 'Laundry bills', 'service.laundry'],
            ['laundry_bill_lines', 'লন্ড্রির বিলের কাজ', 'Lines of laundry bills', 'service.laundry'],
            ['laundry_claims', 'কাপড়ের দাবি', 'Claims for clothes', 'service.laundry'],
            ['laundry_claim_payments', 'দাবিতে দেওয়া টাকা', 'Payments for claims', 'service.laundry'],
            ['laundry_consents', 'SMS-এর সম্মতি', 'Agreement to SMS', 'service.laundry'],
            ['laundry_messages', 'কাপড় প্রস্তুত জানানো', 'Customers told that clothes are ready', 'service.laundry'],
            // Batch 45 (M78.03): vaccines of a vet clinic, its own list, who agreed to SMS and who was told.
            // Batch 45 (M78.01, M78.02): animals, visits with the vet's own notes, fees and what a bill was for; the sums stand in the sales.
            ['vet_animals', 'পশু ও মালিক', 'Animals and owners', 'health.vet'],
            ['vet_visits', 'পশু চিকিৎসার ভিজিট', 'Visits of animals', 'health.vet'],
            ['vet_visit_animals', 'কোন ভিজিটে কোন পশু', 'Animals of a visit', 'health.vet'],
            ['vet_visit_medicines', 'পরামর্শের ওষুধ', 'Medicines advised', 'health.vet'],
            ['vet_fees', 'পশু চিকিৎসার ফি', 'Fees of the vet clinic', 'health.vet'],
            ['vet_bills', 'ভিজিটের বিল', 'Bills of visits', 'health.vet'],
            ['vet_bill_lines', 'বিলের কোন লাইন কিসের', 'What the lines of a bill were for', 'health.vet'],
            ['vet_vaccines', 'পশুর টিকা ও পরের দিন', 'Vaccines of animals and next days', 'health.vet'],
            ['vet_vaccine_kinds', 'কোন টিকা কত দিন পর', 'Which vaccine after how long', 'health.vet'],
            ['vet_consents', 'টিকার আগে SMS-এর সম্মতি', 'Agreement to SMS before a vaccine day', 'health.vet'],
            ['vet_messages', 'টিকার দিন জানানো', 'Owners told of a vaccine day', 'health.vet'],
            // Batch 47 (M84.05).
            // Batch 47 (M84.04): mechanics, who did what, rules of commission and what each work gave.
            ['garage_mechanics', 'মেকানিক', 'Mechanics', 'service.garage'],
            ['garage_job_mechanics', 'কোন জব কার্ড কার হাতে', 'Who has which job card', 'service.garage'],
            ['garage_line_mechanics', 'কোন কাজ কে করেছেন', 'Who did which work', 'service.garage'],
            ['garage_commission_rules', 'কমিশনের নিয়ম', 'Rules of commission', 'service.garage'],
            ['garage_commissions', 'কোন কাজে কত কমিশন', 'Commission by work', 'service.garage'],
            // Batch 47 (M84.01, M84.02): vehicles of customers and their job cards.
            ['garage_vehicles', 'গ্রাহকের গাড়ি', 'Vehicles of customers', 'service.garage'],
            ['garage_vehicle_owners', 'গাড়ি কবে কার ছিল', 'Whose a vehicle was, by day', 'service.garage'],
            ['garage_vehicle_readings', 'গাড়ির মিটার', 'Meters of vehicles', 'service.garage'],
            ['garage_works', 'গ্যারেজের সাধারণ কাজ', 'Usual work of the garage', 'service.garage'],
            ['garage_jobs', 'গ্যারেজের জব কার্ড', 'Job cards of the garage', 'service.garage'],
            ['garage_job_problems', 'জব কার্ডের সমস্যা', 'Problems on job cards', 'service.garage'],
            ['garage_job_lines', 'জব কার্ডের কাজ ও পার্টস', 'Work and parts on job cards', 'service.garage'],
            ['garage_job_consents', 'গ্রাহকের সম্মতি', 'Consent of customers', 'service.garage'],
            ['garage_job_moves', 'জব কার্ড কবে কোন ধাপে', 'Steps of job cards', 'service.garage'],
            // Batch 47 (M84.03).
            ['garage_bills', 'গ্যারেজের বিল', 'Bills of the garage', 'service.garage'],
            ['garage_bill_lines', 'বিলের কাজ ও পার্টস', 'Work and parts on the bills', 'service.garage'],
            ['garage_outside_parts', 'বাইরে থেকে আনা পার্টস', 'Parts brought from other shops', 'service.garage'],
            ['garage_warranties', 'কাজের ওয়ারেন্টি', 'Warranties of work', 'service.garage'],
            ['garage_warranty_terms', 'নিয়মিত ওয়ারেন্টি', 'Usual warranties', 'service.garage'],
            ['garage_free_lines', 'ওয়ারেন্টিতে করা কাজ', 'Work done under warranty', 'service.garage'],
            ['garage_reminders', 'গাড়ির পরের সার্ভিস', 'Next services of vehicles', 'service.garage'],
            ['garage_consents', 'গ্যারেজের SMS-এর সম্মতি', 'Agreement to SMS of the garage', 'service.garage'],
            ['garage_messages', 'গ্যারেজের গ্রাহককে জানানো', 'Customers told by the garage', 'service.garage'],
            // Batch 37 (M62.02, M62.03): never the figures of a measuring: whoever exports may not have the right to see them.
            ['tailor_garments', 'কী কী সেলাই হয়', 'What the tailor sews', 'commerce.tailoring'],
            ['tailor_measures', 'কার কবে মাপ নেওয়া হয়েছে', 'Who was measured when', 'commerce.tailoring'],
            ['tailor_orders', 'দর্জির অর্ডার', 'Tailoring orders', 'commerce.tailoring'],
            ['tailor_order_lines', 'অর্ডারের পোশাক', 'Clothes of tailoring orders', 'commerce.tailoring'],
            ['tailor_pieces', 'কোন কাপড় কোন ধাপে', 'Steps of each piece', 'commerce.tailoring'],
            ['tailor_bills', 'কাপড় ডেলিভারি', 'Deliveries of clothes', 'commerce.tailoring'],
            ['tailor_consents', 'কাপড় তৈরির SMS-এর সম্মতি', 'Agreement to SMS of the tailor', 'commerce.tailoring'],
            ['tailor_messages', 'কাপড় তৈরি জানানো', 'Customers told that sewn clothes are ready', 'commerce.tailoring'],
            // Batch 38 (M62.04, M62.05): wages of tailors by the piece, and seasons with their discounts.
            ['tailor_wage_rates', 'দর্জির মজুরির হার', 'Wage rates of tailors', 'commerce.tailoring'],
            ['tailor_wage_parts', 'কোন কাপড়ে কে কোন কাজ করেছেন', 'Who did which part of a piece', 'commerce.tailoring'],
            ['tailor_wage_runs', 'দর্জির মজুরির হিসাব', 'Wages of tailors reckoned', 'commerce.tailoring'],
            ['tailor_wage_lines', 'কোন কাপড়ে কত মজুরি', 'Wages piece by piece', 'commerce.tailoring'],
            ['tailor_wage_payments', 'দর্জিকে দেওয়া টাকা', 'Money given to tailors', 'commerce.tailoring'],
            // Batch 39 (M65.03, M65.04): commission of an agent and recharge balance that was bought. Nothing of a customer is kept.
            ['mfs_floats', 'এজেন্টের ফ্লোট ও রিচার্জের ব্যালেন্স', 'Floats and recharge balances of an agent', 'commerce.mfs_agent'],
            ['mfs_drawers', 'কাউন্টারের ক্যাশ', 'Cash drawer of the counter', 'commerce.mfs_agent'],
            ['mfs_entries', 'ক্যাশ ইন, ক্যাশ আউট ও রিচার্জ', 'Cash in, cash out and recharge', 'commerce.mfs_agent'],
            ['mfs_days', 'মিলানো দিন', 'Matched days', 'commerce.mfs_agent'],
            ['mfs_day_lines', 'মিলানো দিনের ফ্লোট ও ক্যাশ', 'Floats and cash of matched days', 'commerce.mfs_agent'],
            ['mfs_commission_rates', 'এজেন্টের কমিশনের হার', 'Commission rates of an agent', 'commerce.mfs_agent'],
            ['mfs_float_rules', 'কোন কোম্পানির কমিশন কীভাবে আসে', 'How the commission of each company comes', 'commerce.mfs_agent'],
            ['mfs_commissions', 'পরে পাওয়া কমিশন', 'Commission that came later', 'commerce.mfs_agent'],
            ['recharge_loads', 'রিচার্জের ব্যালেন্স কেনা', 'Recharge balance bought', 'commerce.mfs_agent'],
            ['eid_seasons', 'ঈদ ও অন্য মৌসুম', 'Eid and other seasons', 'commerce.tailoring'],
            ['eid_discounts', 'মৌসুমের ছাড়', 'Discounts of a season', 'commerce.tailoring'],
            // Batch 38 (M63.03): repairs.
            ['repair_faults', 'মেরামতের সমস্যার তালিকা', 'Usual faults of repairs', 'commerce.phone_shop'],
            ['repair_tickets', 'মেরামতের টিকিট', 'Repair tickets', 'commerce.phone_shop'],
            ['repair_parts', 'মেরামতে লাগা পার্টস', 'Parts used in repairs', 'commerce.phone_shop'],
            ['repair_moves', 'মেরামতের ধাপ', 'Steps of repairs', 'commerce.phone_shop'],
            ['repair_bills', 'মেরামতের জিনিস ফেরত দেওয়া', 'Repaired things handed back', 'commerce.phone_shop'],
            ['repair_consents', 'মেরামত শেষের SMS-এর সম্মতি', 'Agreement to SMS about repairs', 'commerce.phone_shop'],
            ['repair_messages', 'মেরামত শেষ জানানো', 'Customers told that a repair is ready', 'commerce.phone_shop'],
            // Batch 27 (M43.03, M43.04): what was done with the clothes, fetching and bringing.
            ['laundry_moves', 'কাপড়ের কাজের ধাপ', 'Steps of laundry work', 'service.laundry'],
            ['laundry_move_pieces', 'কোন ধাপে কোন কাপড়', 'Clothes of each step', 'service.laundry'],
            ['laundry_areas', 'কাপড় আনা-নেওয়ার এলাকা ও চার্জ', 'Areas and charges of a laundry', 'service.laundry'],
            ['laundry_trips', 'কাপড় আনা ও পৌঁছে দেওয়া', 'Fetching and bringing clothes', 'service.laundry'],
            ['laundry_trip_receipts', 'দরজায় নেওয়া টাকা বুঝে নেওয়া', 'Money of trips taken over', 'service.laundry'],
            // Batch 26 (M42.01).
            ['salon_services', 'সেলুনের সেবা', 'Services of the salon', 'service.salon'],
            ['salon_service_parts', 'প্যাকেজে কোন সেবা আছে', 'Services in a package', 'service.salon'],
            ['salon_staff', 'সেলুনের কর্মী', 'Staff of the salon', 'service.salon'],
            ['salon_staff_services', 'কে কোন সেবা দেন', 'Who does which service', 'service.salon'],
            ['salon_staff_offs', 'সেলুনের কর্মীর ছুটি', 'Days off of staff of the salon', 'service.salon'],
            ['appointments', 'সেলুনের অ্যাপয়েন্টমেন্ট ও সিরিয়াল', 'Appointments and queue of the salon', 'service.salon'],
            ['appointment_lines', 'অ্যাপয়েন্টমেন্টের সেবা', 'Services of appointments', 'service.salon'],
            // Batch 26 (M42.03).
            ['salon_bills', 'সেলুনের বিল', 'Bills of the salon', 'service.salon'],
            ['salon_bill_lines', 'সেলুনের বিলের সেবা ও পণ্য', 'Services and goods of salon bills', 'service.salon'],
            ['salon_plans', 'প্যাকেজ ও কার্ডের তালিকা', 'Packages and cards on offer', 'service.salon'],
            ['salon_plan_services', 'তালিকার প্যাকেজে কোন সেবা কতবার', 'Services in packages on offer', 'service.salon'],
            ['salon_packages', 'বিক্রি হওয়া প্যাকেজ', 'Packages sold', 'service.salon'],
            ['salon_package_lines', 'প্যাকেজে কোন সেবা কত বাকি', 'What is left in packages', 'service.salon'],
            ['salon_package_uses', 'প্যাকেজ থেকে নেওয়া সেবা', 'Uses of packages', 'service.salon'],
            ['salon_cards', 'মেম্বারশিপ কার্ড', 'Membership cards', 'service.salon'],
            ['salon_card_terms', 'কার্ডের মেয়াদ ও ফি', 'Times and fees of cards', 'service.salon'],
            ['salon_plan_events', 'প্যাকেজ ও কার্ডের মেয়াদ বাড়ানো, ফেরত ও বাতিল', 'Packages and cards made longer, given back or cancelled', 'service.salon'],
            // M42.04, M42.05.
            ['salon_commission_rules', 'কমিশনের নিয়ম', 'Rules of commission', 'service.salon'],
            ['salon_commission_months', 'কমিশনের বন্ধ মাস', 'Closed months of commission', 'service.salon'],
            ['salon_commission_sheets', 'কর্মী অনুযায়ী কমিশন', 'Commission by staff member', 'service.salon'],
            ['salon_commission_lines', 'কোন কাজে কত কমিশন', 'Commission job by job', 'service.salon'],
            ['salon_commission_changes', 'কমিশনে হাতে যোগ বা বাদ', 'Commission changed by hand', 'service.salon'],
            ['salon_commission_payments', 'দেওয়া কমিশন', 'Commission paid', 'service.salon'],
            ['salon_service_supplies', 'কোন সেবায় কত কসমেটিক্স লাগে', 'Cosmetics a service takes', 'service.salon'],
            ['salon_uses', 'কসমেটিক্সের ব্যবহার', 'Cosmetics used', 'service.salon'],
            ['salon_use_lines', 'ব্যবহার করা কসমেটিক্সের তালিকা', 'Items of cosmetics used', 'service.salon'],
            // M42.06: never what to take care of (health data).
            ['salon_customers', 'গ্রাহকের পছন্দ', 'Preferences of customers', 'service.salon'],
            ['salon_customer_notes', 'গ্রাহকের নোট', 'Notes about customers', 'service.salon'],
            ['salon_reminder_rules', 'গ্রাহককে মনে করানোর নিয়ম', 'Rules of reminders to customers', 'service.salon'],
            ['salon_reminders', 'গ্রাহককে মনে করানো', 'Reminders to customers', 'service.salon'],
            // Batch 26 (M79.11): never the note about somebody leaving.
            ['staff_leavings', 'চাকরি শেষের হিসাব', 'Final settlements', 'hr'],
            ['staff_leaving_lines', 'চাকরি শেষের হিসাবের লাইন', 'Lines of final settlements', 'hr'],
            ['staff_certificates', 'কর্মচারীর সনদ', 'Certificates of employees', 'hr'],
            // Batch 21 (M13.10).
            ['instalment_plans', 'কিস্তিতে কেনা', 'Bought in instalments', null],
            ['instalment_rows', 'কিস্তির তালিকা', 'Instalments', null],
            ['instalment_changes', 'কিস্তির শর্ত বদল', 'Changes of instalment terms', null],
            // Batch 21 (M33.03, M33.04): their pages are open to every business, so is the copy.
            ['asset_services', 'সম্পদের সার্ভিসের নিয়ম', 'Service plans of assets', null],
            ['asset_service_logs', 'সার্ভিস যা হয়েছে', 'Services done', null],
            ['asset_readings', 'সম্পদের কিমি ও ঘণ্টা', 'Km and hours of assets', null],
            ['asset_assignments', 'কার কাছে কোন সম্পদ', 'Who has which asset', null],
            // Batch 25 (M33.05): beside the register of assets, open to every business.
            ['asset_books', 'যেসব সম্পদের দাম খাতায় আছে', 'Assets whose cost is in the books', null],
            ['asset_depreciation_terms', 'সম্পদের অবচয়ের নিয়ম', 'Rules of depreciation', null],
            ['asset_depreciation_runs', 'যেসব সময়ের অবচয় লেখা', 'Periods whose depreciation was written', null],
            ['asset_depreciation_lines', 'সম্পদের অবচয়', 'Depreciation of assets', null],
            ['asset_disposals', 'বিক্রি বা বাদ দেওয়া সম্পদ', 'Assets sold or given up', null],
            // Batch 21 (M38.01, M38.02).
            ['daily_deposit_days', 'চালকের দিনের তালিকা', 'Days of drivers', 'transport.collection'],
            ['daily_deposits', 'চালকের জমা', 'Deposits of drivers', 'transport.collection'],
            ['daily_let_offs', 'চালককে ছাড় ও আদায়-অযোগ্য', 'Drivers let off and dues written off', 'transport.collection'],
            // Batch 24 (M39.04).
            ['trips', 'ট্রাক ও বাসের ট্রিপ', 'Trips of trucks and buses', 'transport.trip'],
            ['trip_loads', 'ট্রিপের মাল ও ভাড়া', 'Goods and freight of trips', 'transport.trip'],
            ['trip_entries', 'ট্রিপের টাকার এন্ট্রি', 'Money entries of trips', 'transport.trip'],
            // Batch 25 (M30.02).
            ['livestock_units', 'পশু, দল ও পুকুর', 'Animals, groups and ponds', 'agri.livestock'],
            ['livestock_batches', 'ব্যাচ ও মাছের চক্র', 'Batches and fish cycles', 'agri.livestock'],
            ['livestock_batch_kinds', 'চক্রের মাছ', 'Fish of the cycles', 'agri.livestock'],
            ['livestock_records', 'পশু ও মাছের খাবার, চিকিৎসা ও উৎপাদন', 'Feed, treatment and yield of animals and fish', 'agri.livestock'],
            ['livestock_trades', 'পশু ও মাছ কেনা-বেচা', 'Buying and selling of animals and fish', 'agri.livestock'],
            ['livestock_trade_lines', 'পশু ও মাছ কেনা-বেচার পরিমাণ', 'Quantities bought and sold of animals and fish', 'agri.livestock'],
            // Batch 35 (M58.01, M58.02).
            ['dairy_cows', 'গাভী ও বাছুরের তথ্য', 'Details of cows and calves', 'agri.livestock'],
            ['dairy_cow_photos', 'গরুর ছবির তালিকা', 'List of pictures of cows', 'agri.livestock'],
            ['dairy_milk_days', 'দুধ কোথায় গেল, দিন ধরে', 'Where the milk of a day went', 'agri.livestock'],
            // Batch 36 (M58.05).
            ['milk_customers', 'দুধের গ্রাহক', 'Milk customers', 'agri.livestock'],
            ['milk_prices', 'দুধের দাম, দিন ধরে', 'Prices of milk by day', 'agri.livestock'],
            ['milk_pauses', 'যে দিনগুলোতে দুধ লাগেনি', 'Days without milk', 'agri.livestock'],
            ['milk_deliveries', 'রোজ কাকে কত দুধ', 'Milk given each day', 'agri.livestock'],
            ['milk_round_days', 'রোজের দুধ দেওয়ার দিন', 'Days of the milk round', 'agri.livestock'],
            ['milk_bills', 'দুধের বিল', 'Milk bills', 'agri.livestock'],
            ['livestock_milk_kept', 'ওষুধের পর আলাদা রাখা দুধ', 'Milk kept apart after a medicine', 'agri.livestock'],
            // Batch 35 (M57.01, M57.02).
            ['poultry_flocks', 'মুরগির ব্যাচের তথ্য', 'Details of batches of birds', 'agri.livestock'],
            ['poultry_egg_moves', 'ডিম ভাঙা ও গোনা', 'Eggs broken and counted', 'agri.livestock'],
            ['poultry_sales', 'খামারের বিক্রির মাপ ও দর', 'Counts and prices of farm sales', 'agri.livestock'],
            ['poultry_farms', 'পোল্ট্রি খামারের পছন্দ', 'Choices of a poultry farm', 'agri.livestock'],
            // Batch 47 (M85.01, M85.02).
            ['fish_ponds', 'পুকুর ও ঘেরের তথ্য', 'Details of ponds and ghers', 'agri.fishery'],
            ['fish_leases', 'পুকুরের লিজ', 'Leases of ponds', 'agri.fishery'],
            ['fish_lease_ponds', 'লিজে কোন পুকুরের কত ভাগ', 'Part of each pond in a lease', 'agri.fishery'],
            ['fish_cycles', 'চাষের চক্রের লক্ষ্য', 'Plans of culture cycles', 'agri.fishery'],
            ['fish_stockings', 'পোনা ছাড়া', 'Stockings of fish', 'agri.fishery'],
            ['fish_stocking_rows', 'কোন পোনা কতটা', 'Fish of each stocking', 'agri.fishery'],
            ['fish_moves', 'এক পুকুর থেকে আরেক পুকুরে মাছ', 'Fish moved between ponds', 'agri.fishery'],
            ['fish_move_rows', 'সরানো মাছের সংখ্যা', 'Numbers of fish moved', 'agri.fishery'],
            // Batch 47 (M85.03).
            ['fish_choices', 'মাছের খামারের পছন্দ', 'Choices of a fish farm', 'agri.livestock'],
            ['fish_profit_choices', 'চক্রের লাভের হিসাবে কী ধরা হবে', 'What counts in the profit of a cycle', 'agri.livestock'],
            ['fish_before_links', 'মাছ ছাড়ার আগের কাজ কোন চক্রের', 'Work before the fish came, by cycle', 'agri.livestock'],
            // Batch 35 (M57.03, M58.04).
            ['care_plans', 'টিকা ও ওষুধের তালিকা', 'Plans of vaccines and medicine', 'agri.livestock'],
            ['care_plan_steps', 'টিকার তালিকার লাইন', 'Lines of the plans', 'agri.livestock'],
            ['care_tasks', 'টিকা ও ওষুধের দিন', 'Days of vaccines and medicine', 'agri.livestock'],
            ['dairy_feedings', 'গরুর দিনের খাবার', 'Daily feed of cows', 'agri.livestock'],
            // Batch 35 (M57.06, M58.03).
            ['feed_dealers', 'ফিড ডিলার ও তাদের কথা', 'Feed dealers and what was agreed', 'agri.livestock'],
            ['dairy_breedings', 'গাভীর প্রজনন ও বাচ্চা', 'Breeding and calving of cows', 'agri.livestock'],
            // Batch 36 (M60.01, M60.03).
            ['feed_goods', 'ফিড ও ওষুধের তথ্য', 'Details of feed and medicine', 'commerce.feed_shop'],
            ['med_details', 'ওষুধের জেনেরিক, শক্তি, পাতা ও দাম', 'Generic, strength, strips and prices of medicines', 'commerce.pharmacy'], // batch 46 (M83.01)
            // Batch 46 (M83.04).
            ['med_returns', 'কোম্পানিকে ফেরত দেওয়ার কাগজ', 'Papers of medicine given back', 'commerce.pharmacy'],
            ['med_return_lines', 'কোন ব্যাচ কতটা ফেরত গেল', 'Batches that were given back', 'commerce.pharmacy'],
            ['med_return_answers', 'ফেরতে কোম্পানি কী বলল', 'What companies said to returns', 'commerce.pharmacy'],
            ['med_return_answer_lines', 'কোন মালের উত্তর কী', 'What was said of each batch', 'commerce.pharmacy'],
            ['company_terms', 'কোম্পানি ও তাদের শর্ত', 'Companies and their terms', 'commerce.feed_shop'],
            ['company_targets', 'কোম্পানির টার্গেট', 'Targets of companies', 'commerce.feed_shop'],
            ['company_bonuses', 'কোন কমিশন কোন টার্গেটের', 'Which commission was for which target', 'commerce.feed_shop'],
            // Batch 37 (M61.04, M62.01).
            ['sack_advances', 'বস্তার বিপরীতে ঋণদাতার অগ্রিম', 'Advances of lenders against sacks', 'agri.rice_mill'],
            ['sack_advance_lots', 'কোন বস্তা কোন অগ্রিমের জন্য', 'Which sacks stand for which advance', 'agri.rice_mill'],
            ['sack_advance_steps', 'অগ্রিমের পরের লেখা', 'What happened to the advances', 'agri.rice_mill'],
            ['cloth_goods', 'কাপড়', 'Clothes', 'commerce.tailoring'],
            ['cloth_variants', 'কাপড়ের সাইজ ও রং', 'Sizes and colours of clothes', 'commerce.tailoring'],
            // Batch 38 (M63.01, M63.02).
            ['phone_goods', 'মোবাইল দোকানের পণ্যের তথ্য', 'Details of goods of a phone shop', 'commerce.phone_shop'],
            ['serial_units', 'IMEI ও সিরিয়াল', 'IMEI and serial numbers', 'commerce.phone_shop'],
            ['serial_moves', 'কোন পিসের কী হয়েছে', 'What happened to each piece', 'commerce.phone_shop'],
            ['service_centers', 'সার্ভিস সেন্টার', 'Service centres', 'commerce.phone_shop'],
            ['warranties', 'ওয়ারেন্টি', 'Warranties', 'commerce.phone_shop'],
            ['warranty_claims', 'ওয়ারেন্টির কাজ', 'Work under warranty', 'commerce.phone_shop'],
            // Batch 38 (M63.04, M63.05): used phones and instalments; of the papers of who sold a phone only that some are kept (below).
            ['used_phones', 'পুরোনো ফোন', 'Used phones', 'commerce.phone_shop'],
            ['used_phone_exchanges', 'ফোন বদল', 'Exchanges of phones', 'commerce.phone_shop'],
            ['sale_plans', 'কিস্তিতে বিক্রি', 'Sales by instalments', \App\Modules\SalePlans\Support\PlanShop::key($b)],
            ['sale_plan_rows', 'কিস্তির দিন ও টাকা', 'Days and sums of instalments', \App\Modules\SalePlans\Support\PlanShop::key($b)],
            ['sale_plan_changes', 'কিস্তি কখন বদলেছে', 'Changes of instalments', \App\Modules\SalePlans\Support\PlanShop::key($b)],
            // Batch 37 (M61.01).
            ['mill_goods', 'মিলের মাল', 'Goods of the mill', 'agri.rice_mill'],
            ['paddy_buys', 'ধান কেনার ওজন', 'Weights of paddy bought', 'agri.rice_mill'],
            ['mill_runs', 'ধান শুকানো ও ভাঙানো', 'Drying and milling of paddy', 'agri.rice_mill'],
            // Batch 36 (M59.01).
            ['fat_lots', 'গরুর ব্যাচ', 'Lots of cattle', 'agri.livestock'],
            ['fat_buys', 'একদিনের পশু কেনা', 'Purchases of animals by day', 'agri.livestock'],
            ['fat_animals', 'মোটাতাজা পশুর তথ্য', 'Details of fattened animals', 'agri.livestock'],
            // Batch 36 (M60.02, M59.04).
            ['farmer_farms', 'খামারি ও কী পালেন', 'Farmers and what they keep', 'commerce.feed_shop'],
            ['farmer_batches', 'খামারির ব্যাচ ও আদায়ের তারিখ', 'Batches of farmers and collection days', 'commerce.feed_shop'],
            ['farmer_batch_days', 'আদায়ের তারিখ বদলের লেখা', 'Changes of collection days', 'commerce.feed_shop'],
            ['farmer_batch_sales', 'কোন বিক্রি কোন ব্যাচের', 'Which sale was for which batch', 'commerce.feed_shop'],
            ['fat_sales', 'মোটাতাজা পশু বিক্রির জায়গা ও দিন', 'Place and days of sales of fattened animals', 'agri.livestock'],
            // Batch 39 (M66.01, M66.02): what a shop of books knows of its goods, and the quick keys of its counter.
            ['book_goods', 'বইয়ের লেখক, প্রকাশক ও সংস্করণ', 'Authors, publishers and editions of books', 'commerce.book_shop'],
            ['small_keys', 'কাউন্টারের এক চাপের বোতাম', 'Quick keys of the counter', 'commerce.book_shop'],
            // Batch 40 (M67.03, M67.04): orders for events (never the place or the words on the cake), shops and outlets that get goods, their prices and each stop.
            ['bake_orders', 'অনুষ্ঠানের অর্ডার', 'Orders for events', 'commerce.bakery'],
            ['bake_outlets', 'দোকান ও আউটলেট', 'Shops and outlets', 'commerce.bakery'],
            ['bake_outlet_prices', 'দোকানের রোজকার মাল ও দাম', 'Usual goods and prices of shops', 'commerce.bakery'],
            ['bake_supplies', 'দোকানে মাল দেওয়া', 'Goods given to shops', 'commerce.bakery'],
            ['bake_supply_papers', 'মাল দেওয়ার মেমো', 'Papers of goods given to shops', 'commerce.bakery'],
            // Batch 39 (M66.03): schools, their book lists and orders (only how many pupils, never who).
            ['schools', 'স্কুল ও প্রতিষ্ঠান', 'Schools and institutions', 'commerce.book_shop'],
            ['book_lists', 'স্কুলের বইয়ের তালিকা', 'Book lists of schools', 'commerce.book_shop'],
            ['book_list_lines', 'বইয়ের তালিকার জিনিস', 'Goods on book lists', 'commerce.book_shop'],
            ['school_orders', 'স্কুলের অর্ডার', 'Orders of schools', 'commerce.book_shop'],
            ['school_order_lines', 'কোন শ্রেণির জন্য কী', 'Which goods were for which class', 'commerce.book_shop'],
            // Batch 40 (M67.05, M68.04): wages of makers; teams, hired things and lists of events.
            ['baker_wage_rates', 'কারিগরের মজুরির হার', 'Wage rates of makers', 'commerce.bakery'],
            ['baker_wage_shares', 'কোন দফা কে কে বানিয়েছেন', 'Who made which batch together', 'commerce.bakery'],
            ['baker_wage_runs', 'কারিগরের মজুরির হিসাব', 'Wages of makers reckoned', 'commerce.bakery'],
            ['baker_wage_lines', 'কোন দফায় কত মজুরি', 'Wages batch by batch', 'commerce.bakery'],
            ['baker_wage_payments', 'কারিগরকে দেওয়া টাকা', 'Money given to makers', 'commerce.bakery'],
            ['event_teams', 'বাবুর্চি ও ভাড়া করা দল', 'Cooks and hired teams', 'service.events'],
            ['event_team_jobs', 'কোন অনুষ্ঠানে কোন দল', 'Teams asked for events', 'service.events'],
            ['event_hires', 'অনুষ্ঠানে ভাড়া করা জিনিস', 'Things hired for events', 'service.events'],
            ['event_buy_rows', 'অনুষ্ঠানের কেনার তালিকা', 'Lists to buy for events', 'service.events'],
            // Batch 46 (M82.04): the market of a restaurant, its list and food that was wasted.
            ['rest_markets', 'রোজকার বাজার', 'Daily market', 'service.restaurant'],
            ['rest_buy_rows', 'বাজারের লিস্ট', 'Shopping list', 'service.restaurant'],
            ['rest_wastes', 'নষ্ট খাবার', 'Wasted food', 'service.restaurant'],
            // Batch 46 (M82.02): tables, waiters, orders and slips of a restaurant.
            // Batch 46 (M82.01, M82.03): the menu of a restaurant and what food took out of the stock.
            ['rest_sections', 'মেনুর ভাগ', 'Sections of the menu', 'service.restaurant'],
            ['rest_dishes', 'মেনুর খাবার', 'Dishes of the menu', 'service.restaurant'],
            ['rest_dish_sizes', 'খাবারের মাপ', 'Sizes of dishes', 'service.restaurant'],
            ['rest_uses', 'কোন বিক্রিতে কাঁচামাল গেল', 'Sales that used raw material', 'service.restaurant'],
            ['rest_use_lines', 'কোন কাঁচামাল কত গেল', 'Raw material used', 'service.restaurant'],
            ['rest_tables', 'রেস্টুরেন্টের টেবিল', 'Tables of a restaurant', 'service.restaurant'],
            ['rest_waiters', 'ওয়েটার', 'Waiters', 'service.restaurant'],
            ['rest_orders', 'রেস্টুরেন্টের অর্ডার', 'Orders of a restaurant', 'service.restaurant'],
            ['rest_order_lines', 'অর্ডারের খাবার', 'Food of orders', 'service.restaurant'],
            ['rest_line_bills', 'কোন খাবার কোন বিলে', 'Which food is on which bill', 'service.restaurant'],
            ['rest_bills', 'রেস্টুরেন্টের বিল', 'Bills of a restaurant', 'service.restaurant'],
            ['rest_bill_lines', 'বিলের খাবার', 'Food on bills', 'service.restaurant'],
            ['rest_slips', 'রান্নাঘরের স্লিপ', 'Slips of the kitchen', 'service.restaurant'],
            ['rest_slip_lines', 'স্লিপের খাবার', 'Food on slips', 'service.restaurant'],
            // Batch 41 (M70.01, M70.02): a small factory: its goods, what they are made of, production orders and what was made.
            // Batch 42 (M70.03, M71.03, M72.03): wages of a factory, a furniture workshop and a brick kiln; the column trade says which.
            ['work_wage_rates', 'মজুরির হার (কারখানা, ফার্নিচার, ভাটা, গ্যারেজ)', 'Wage rates (factory, furniture, kiln, garage)', $wages],
            ['work_entries', 'কে কী কাজ করেছেন', 'Who did what', $wages],
            ['work_wage_runs', 'মজুরির হিসাব', 'Wages reckoned', $wages],
            ['work_wage_lines', 'কোন কাজে কত মজুরি', 'Wages by piece of work', $wages],
            ['work_wage_payments', 'মজুরি দেওয়া', 'Wages given', $wages],
            // Batch 43 (M74.01): batches of a coaching centre, its teachers (names stand in the set of parties), days on which it is closed; the times of lessons are among the schedules.
            ['edu_batches', ModuleSwitch::on($b, 'education.coaching') ? 'কোচিংয়ের ব্যাচ' : 'পড়ানোর জায়গা', ModuleSwitch::on($b, 'education.coaching') ? 'Batches of a coaching centre' : 'Places of a tutor', ModuleSwitch::on($b, 'education.coaching') ? 'education.coaching' : 'education.tutor'],
            ['edu_teachers', 'কোচিংয়ের শিক্ষক', 'Teachers of a coaching centre', 'education.coaching'],
            ['edu_days_off', 'কোচিং বন্ধের দিন', 'Days a coaching centre is closed', 'education.coaching'],
            // Batch 44 (M74.04): pay of its teachers; no student is named there.
            ['edu_pay_rates', 'শিক্ষকের সম্মানীর হার', 'Pay rates of teachers', 'education.coaching'],
            ['edu_pay_slips', 'শিক্ষকের মাসের সম্মানী', 'Pay of teachers by month', 'education.coaching'],
            ['edu_pay_lines', 'কোন ব্যাচে কত সম্মানী', 'Pay of teachers by batch', 'education.coaching'],
            ['edu_pay_payments', 'শিক্ষককে দেওয়া টাকা', 'Money given to teachers', 'education.coaching'],
            // Batch 44 (M74.03, M75.03): lessons held or not, and who came (ids of students; names stand in their own set).
            ['edu_sessions', ModuleSwitch::on($b, 'education.coaching') ? 'ক্লাস হওয়া ও না হওয়া' : 'পড়ানোর দিন', ModuleSwitch::on($b, 'education.coaching') ? 'Lessons held' : 'Days taught', ModuleSwitch::on($b, 'education.coaching') ? 'education.coaching' : 'education.tutor'],
            ['edu_presences', 'ছাত্রের হাজিরা', 'Attendance of students', 'education.coaching'],
            // Batch 42 (M72.01): seasons of a brick kiln, raw bricks, rounds and what was taken out.
            ['brick_seasons', 'ভাটার মৌসুম', 'Seasons of a kiln', 'commerce.brick'],
            ['brick_raws', 'কাঁচা ইট তৈরি, নষ্ট ও গোনা', 'Raw bricks made, lost and counted', 'commerce.brick'],
            ['brick_lots', 'ভাটায় বোঝাইয়ের রাউন্ড', 'Rounds of the kiln', 'commerce.brick'],
            ['brick_outs', 'নামানো তৈরি ইট', 'Ready bricks taken out', 'commerce.brick'],
            // Batch 43 (M72.04): classes of bricks, sorting them, trucks sold (truck, driver and place left out).
            ['brick_goods', 'ইটের শ্রেণি', 'Classes of bricks', 'commerce.brick'],
            ['brick_sortings', 'ইটের শ্রেণি ভাগ', 'Bricks sorted by class', 'commerce.brick'],
            ['brick_sorting_lines', 'কোন শ্রেণিতে কত ইট', 'Bricks of each class', 'commerce.brick'],
            ['brick_sales', 'ট্রাকে ইট বিক্রি', 'Trucks of bricks sold', 'commerce.brick'],
            // Batch 42 (M72.03): sardars of a brick kiln, what was agreed with them, money given ahead and settling it.
            ['brick_sardars', 'ভাটার সর্দার', 'Sardars of a kiln', 'commerce.brick'],
            ['brick_deals', 'সর্দারের সাথে মৌসুমের কথা', 'Agreed with sardars for a season', 'commerce.brick'],
            ['brick_dadons', 'দাদন দেওয়া', 'Money given ahead', 'commerce.brick'],
            ['brick_settlings', 'দাদনের হিসাব মেলানো', 'Money ahead settled', 'commerce.brick'],
            // Batch 42 (M71.01): quotes and orders for furniture; pictures stay in the workshop.
            ['furniture_orders', 'ফার্নিচারের কোটেশন ও অর্ডার', 'Quotes and orders for furniture', 'commerce.furniture'],
            ['furniture_order_pieces', 'অর্ডারের ফার্নিচার', 'Furniture of orders', 'commerce.furniture'],
            ['furniture_order_photos', 'অর্ডারের কোন ছবি রাখা আছে', 'Which pictures of orders are kept', 'commerce.furniture'],
            ['furniture_order_changes', 'অর্ডারে যা বদলেছে', 'Changes of orders', 'commerce.furniture'],
            ['furniture_goods', 'কাঠ, বোর্ড ও ফার্নিচার', 'Wood, board and furniture', 'commerce.furniture'],
            ['furniture_tallies', 'কাঠ মাপার কাগজ', 'Papers of measured wood', 'commerce.furniture'],
            ['furniture_makes', 'চেরাই, শোরুম ও অর্ডারের কাজ', 'Sawing, showroom and work on orders', 'commerce.furniture'],
            ['factory_goods', 'কারখানার পণ্য ও কাঁচামাল', 'Goods of a factory', 'commerce.factory'],
            ['factory_boms', 'উপকরণের তালিকা', 'Lists of materials', 'commerce.factory'],
            ['factory_bom_lines', 'তালিকায় যা লাগে', 'Materials of lists', 'commerce.factory'],
            ['factory_orders', 'উৎপাদন অর্ডার', 'Production orders', 'commerce.factory'],
            ['factory_order_lines', 'অর্ডারে যা লাগবে', 'Materials of orders', 'commerce.factory'],
            ['factory_runs', 'কবে কত তৈরি হলো', 'What was made and spoilt', 'commerce.factory'],
            ['factory_run_wastes', 'পুরো নষ্ট হওয়ার কাগজ', 'Papers of what was all spoilt', 'commerce.factory'],
            // Batch 42 (M70.05): orders of buyers, deliveries and which production order is for which line.
            ['factory_buyer_orders', 'ক্রেতার অর্ডার', 'Orders of buyers', 'commerce.factory'],
            ['factory_buyer_moves', 'ক্রেতার অর্ডারে মাল দেওয়া ও টাকা', 'Deliveries and money of these orders', 'commerce.factory'],
            ['factory_buyer_makes', 'ক্রেতার অর্ডারের উৎপাদন', 'Production for these orders', 'commerce.factory'],
            // Batch 40 (M67.01, M67.02): a bakery: its goods, recipes, what was made and why it was thrown away.
            ['bake_goods', 'বেকারির মাল', 'Goods of a bakery', 'commerce.bakery'],
            // Batch 46 (M82.03): a restaurant keeps the recipes of its dishes in the same tables.
            ['bake_recipes', 'রেসিপি', 'Recipes', $cook = \App\Modules\Reports\Support\ModuleSwitch::on($b, 'M67') ? 'commerce.bakery' : 'service.restaurant'],
            ['bake_recipe_lines', 'রেসিপিতে যা লাগে', 'Materials of recipes', $cook],
            // Batch 47 (M85.04).
            ['fish_arots', 'আড়তদার ও তাঁদের কথা', 'Arotdars and what was agreed', 'agri.fishery'],
            ['fish_sales', 'মাছ ধরা ও কোথায় গেল', 'Harvests of fish and where they went', 'agri.fishery'],
            ['fish_sale_rows', 'কোন পুকুর থেকে কত মাছ', 'Fish out of each pond', 'agri.fishery'],
            ['fish_sale_slips', 'আড়তের স্লিপ ও বিক্রির দাম', 'Slips of arots and prices', 'agri.fishery'],
            ['fish_sale_slip_rows', 'স্লিপের ওজন ও দর', 'Weights and rates of the slips', 'agri.fishery'],
            ['fish_sale_trades', 'স্লিপের কোন অংশ কোন চক্রের', 'Which part of a slip is of which cycle', 'agri.fishery'],
            ['fish_sale_costs', 'মাছ ধরার খরচ', 'Costs of harvests', 'agri.fishery'],
            // Batch 47 (M85.05).
            ['hatch_broods', 'ব্রুড মাছ', 'Brood fish', 'agri.fishery'],
            ['hatch_brood_moves', 'ব্রুড মাছ কম বা বেশি', 'More and fewer brood fish', 'agri.fishery'],
            ['hatch_runs', 'হ্যাচারির ব্যাচ', 'Rounds of the hatchery', 'agri.fishery'],
            ['hatch_costs', 'হ্যাচারিতে যা ব্যবহার হয়েছে', 'What was used in the hatchery', 'agri.fishery'],
            ['hatch_lots', 'রেণু ও পোনা', 'Spawn and fry', 'agri.fishery'],
            ['hatch_moves', 'রেণু ও পোনার কী হয়েছে', 'What happened to spawn and fry', 'agri.fishery'],
            ['hatch_sales', 'রেণু ও পোনা বিক্রি', 'Sales of spawn and fry', 'agri.fishery'],
            ['hatch_sale_lines', 'বিক্রির রেণু ও পোনা', 'Spawn and fry of the sales', 'agri.fishery'],
            ['bake_batches', 'কবে কী বানানো হলো', 'What was made and when', 'commerce.bakery'],
            ['bake_day_lines', 'দিন শেষে নষ্ট ও গোনা', 'Waste and counts of the day', 'commerce.bakery'],
            // Batch 40 (M66.04): seasons of a book shop, terms of publishers and books sent back; (M68.01, M68.02) halls, shifts and packages.
            ['book_seasons', 'বছরের শুরুর মৌসুম', 'Seasons of the book shop', 'commerce.book_shop'],
            ['book_season_lines', 'মৌসুমে কোন বই কত ধরা', 'What was planned for a season', 'commerce.book_shop'],
            ['publisher_terms', 'প্রকাশকের ফেরতের শর্ত', 'Terms of return of publishers', 'commerce.book_shop'],
            ['book_returns', 'প্রকাশককে ফেরত', 'Books sent back to publishers', 'commerce.book_shop'],
            ['book_return_vouchers', 'ফেরতের কাগজ', 'Papers of returns to publishers', 'commerce.book_shop'],
            ['event_halls', 'হল', 'Halls', 'service.events'],
            ['event_shifts', 'শিফট', 'Shifts', 'service.events'],
            ['event_hall_rents', 'হলের ভাড়া', 'Rent of halls', 'service.events'],
            ['event_packages', 'মেনু ও সাজসজ্জার প্যাকেজ', 'Menus and decorations', 'service.events'],
            ['event_package_items', 'প্যাকেজে কী কী আছে', 'What is in a package', 'service.events'],
            // Batch 40 (M68.01): events that were booked (never the place), what was agreed and what was changed.
            ['event_bookings', 'অনুষ্ঠানের বুকিং', 'Bookings of events', 'service.events'],
            ['event_booking_lines', 'বুকিংয়ে কী ঠিক হয়েছে', 'What was agreed for events', 'service.events'],
            ['event_booking_changes', 'বুকিংয়ের বদল', 'Changes of bookings', 'service.events'],
            // Batch 41 (M68.05): things of a decorator, how many, what goes along to events, and lending them for rent (never the place).
            ['event_gears', 'ডেকোরেটরের জিনিস', 'Things of the decorator', 'service.events'],
            ['event_gear_counts', 'জিনিসের সংখ্যা কমা-বাড়া', 'Changes in the number of things', 'service.events'],
            ['event_gear_uses', 'অনুষ্ঠানে কী জিনিস গেছে', 'Things taken along to events', 'service.events'],
            ['gear_hires', 'জিনিস ভাড়ায় দেওয়া', 'Things lent for rent', 'service.events'],
            ['gear_hire_lines', 'ভাড়ায় কোন জিনিস কত', 'Things of each hire', 'service.events'],
            ['gear_hire_backs', 'ভাড়ার জিনিস ফেরত', 'Things that came back', 'service.events'],
            // Batch 38 (M64): building materials, sites of customers (never the place) and deliveries to them.
            ['build_goods', 'নির্মাণ সামগ্রীর মাপ', 'Measures of building materials', 'commerce.hardware'],
            ['customer_sites', 'গ্রাহকের সাইট', 'Sites of customers', 'commerce.hardware'],
            // Batch 39 (M64.04, M64.05): new prices of companies and what stands beside quotations for big orders.
            ['price_changes', 'কোম্পানির দাম বদল', 'Price changes of companies', 'commerce.hardware'],
            ['price_change_lines', 'দাম বদলের মাল', 'Goods of price changes', 'commerce.hardware'],
            ['build_quotes', 'বড় অর্ডারের কোটেশন', 'Quotations for big orders', 'commerce.hardware'],
            ['site_sales', 'কোন বিক্রি কোন সাইটের', 'Which sale was for which site', 'commerce.hardware'],
            ['site_deliveries', 'সাইটে ডেলিভারি ও গাড়ি ভাড়া', 'Deliveries to sites and vehicle hire', 'commerce.hardware'],
            // Batch 37 (M61.02, M61.03): a cold storage.
            ['cold_rooms', 'হিমাগারের ঘর', 'Rooms of the cold storage', 'agri.rice_mill'],
            ['cold_seasons', 'হিমাগারের মৌসুম', 'Seasons of the cold storage', 'agri.rice_mill'],
            ['cold_rates', 'এক বস্তার ভাড়ার হার', 'Rent of a sack', 'agri.rice_mill'],
            ['cold_lots', 'হিমাগারের বস্তা ও স্লিপ', 'Sacks and slips of the cold storage', 'agri.rice_mill'],
            ['cold_places', 'কোন ঘরে কত বস্তা', 'Sacks by room', 'agri.rice_mill'],
            ['cold_moves', 'এক ঘর থেকে অন্য ঘরে নেওয়া', 'Sacks carried to another room', 'agri.rice_mill'],
            ['cold_counts', 'গুনে কম বা নষ্ট বস্তা', 'Sacks counted less or spoilt', 'agri.rice_mill'],
            ['cold_outs', 'বস্তা ছাড়', 'Sacks that went out', 'agri.rice_mill'],
            ['cold_out_lines', 'কোন ছাড়ে কোন স্লিপের বস্তা', 'Sacks of each going out', 'agri.rice_mill'],
            ['cold_bills', 'হিমাগারের ভাড়ার বিল', 'Rent bills of the cold storage', 'agri.rice_mill'],
            ['cold_rent_lines', 'ভাড়ার বিলে কোন স্লিপের কত বস্তা', 'Sacks in each rent bill', 'agri.rice_mill'],
            ['buyer_advances', 'ক্রেতার বায়না', 'Bookings of buyers', 'agri.livestock'],
            ['buyer_advance_moves', 'বায়নার টাকার কাগজ', 'Papers of booking money', 'agri.livestock'],
            // Batch 21 (M37): numbers of drivers as the list of sensitive fields says; never the pictures.
            ['vehicle_details', 'গাড়ির তথ্য', 'Details of vehicles', 'transport.vehicle'],
            // Batch 24 (M37.05).
            ['vehicle_jobs', 'গাড়ির মেরামত', 'Repairs of vehicles', 'transport.vehicle'],
            ['vehicle_job_lines', 'মেরামতে যা লেগেছে', 'What repairs took', 'transport.vehicle'],
            // Batch 25 (M40.02).
            ['fuel_fills', 'গাড়িতে তেল ভরা', 'Fuel of vehicles', 'transport.fleet'],
            // Batch 26 (M40.03).
            ['bus_routes', 'বাসের রুট', 'Bus routes', 'transport.city_bus'],
            ['bus_sheets', 'বাসের দিনের হিসাব', 'Daily sheets of buses', 'transport.city_bus'],
            ['bus_rounds', 'বাসের ট্রিপ', 'Rounds of buses', 'transport.city_bus'],
            ['bus_tickets', 'বাসের টিকিট বিক্রি', 'Tickets of buses', 'transport.city_bus'],
            ['bus_costs', 'বাসের দিনের খরচ', 'Costs of the day of buses', 'transport.city_bus'],
            ['bus_terms', 'বাসের মালিকানা', 'Ownership of buses', 'transport.city_bus'],
            ['bus_owners', 'বাসের মালিকদের ভাগ', 'Shares of bus owners', 'transport.city_bus'],
            ['bus_shares', 'বাসের আয় ভাগ', 'Shared income of buses', 'transport.city_bus'],
            ['bus_share_parts', 'মালিকদের পাওয়া ভাগ', 'What each owner got', 'transport.city_bus'],
            ['fuel_tanks', 'গাড়ির ট্যাংক ও মাইলেজ', 'Tanks and mileage of vehicles', 'transport.fleet'],
            // Batch 26 (M40.04).
            ['charging_vehicles', 'চার্জিং গ্যারেজের গাড়ি', 'Vehicles of the charging garage', 'transport.charging'],
            ['charging_rates', 'চার্জের দর', 'Prices of charging', 'transport.charging'],
            ['charging_logs', 'চার্জের খাতা', 'Charge book', 'transport.charging'],
            ['charging_bills', 'চার্জের মাসিক বিল', 'Monthly bills of charging', 'transport.charging'],
            ['charging_power_bills', 'গ্যারেজের বিদ্যুতের বিল', 'Electricity bills of the garage', 'transport.charging'],
            ['drivers', 'চালক', 'Drivers', 'transport.vehicle'],
            ['driver_guarantors', 'চালকের জামিনদার', 'Guarantors of drivers', 'transport.vehicle'],
            ['driver_papers', 'চালকের কোন কাগজ রাখা আছে', 'Which papers of drivers are kept', 'transport.vehicle'],
            ['vehicle_duties', 'কে কোন গাড়ি চালায়', 'Who drives which vehicle', 'transport.vehicle'],
            // Batch 24 (M39.01, M39.03).
            ['rentals', 'গাড়ি ভাড়ার বুকিং', 'Vehicle rentals', 'transport.rental'],
            ['rental_charges', 'ভাড়ার বাড়তি টাকা ও ছাড়', 'Extra charges and discounts of rentals', 'transport.rental'],
            ['rental_rates', 'গাড়ি ভাড়ার হার', 'Rental rates', 'transport.rental'],
            // Batch 24 (M39.02): never the pictures.
            ['rental_handovers', 'ভাড়ার গাড়ি দেওয়া ও ফেরত', 'Rented vehicles given and taken back', 'transport.rental'],
            ['rental_handover_photos', 'ভাড়ার গাড়ির কোন ছবি রাখা আছে', 'Which pictures of rented vehicles are kept', 'transport.rental'],
            // Batch 24 (M37.06): never the pictures; the story of each is in the set of activities.
            ['vehicle_incidents', 'গাড়ির দুর্ঘটনা ও জরিমানা', 'Accidents and fines of vehicles', 'transport.vehicle'],
            ['vehicle_incident_money', 'দুর্ঘটনা ও জরিমানার টাকা', 'Money of accidents and fines', 'transport.vehicle'],
            ['vehicle_incident_photos', 'দুর্ঘটনার কোন ছবি রাখা আছে', 'Which pictures of accidents are kept', 'transport.vehicle'],
            // Batch 27 (M44.01, M44.02): packages, groups and prices; of a traveller never a number, a birth day or a word on health.
            ['travel_packages', 'ট্রাভেল প্যাকেজ', 'Travel packages', 'service.travel'],
            ['travel_groups', 'প্যাকেজের গ্রুপ', 'Groups of packages', 'service.travel'],
            ['travel_prices', 'গ্রুপের দাম', 'Prices of groups', 'service.travel'],
            ['travellers', 'যাত্রী', 'Travellers', 'service.travel'],
            // Batch 29 (M48.01): members and donors stand in the set of parties; here is what is written beside them, and the committees.
            ['community_people', 'মসজিদের সদস্য ও দাতা', 'Members and donors of the mosque', 'community.mosque'],
            ['committees', 'কমিটি', 'Committees', $community],
            ['committee_people', 'কমিটির পদ', 'People of committees', $community],
            // Batch 31 (M49.06): meetings of the same four kinds of business.
            ['meetings', 'সভা', 'Meetings', $community],
            // Batch 31 (M50.04, M51.03).
            ['community_works', 'বড় মেরামত, প্রকল্প ও অনুষ্ঠান', 'Big repairs, projects and events', $community],
            ['meeting_points', 'সভার আলোচনা', 'Points of meetings', $community],
            ['meeting_people', 'সভায় উপস্থিতি', 'Who came to meetings', $community],
            ['meeting_decisions', 'সভার সিদ্ধান্ত', 'Decisions of meetings', $community],
            ['meeting_messages', 'সভার SMS', 'SMS about meetings', $community],
            // Batch 30 (M48.05, M48.04): their money stands in the books.
            ['funds', 'ফান্ড', 'Funds', \App\Modules\Funds\Support\Funds::area($b)],
            ['mosque_projects', 'মসজিদ নির্মাণ ও সংস্কারের কাজ', 'Building and repair of the mosque', 'community.mosque'],
            // Batch 30 (M48.02): sum, giver and fund stand in the set of vouchers.
            ['mosque_donations', 'মসজিদের দান', 'Donations of the mosque', 'community.mosque'],
            ['mosque_things', $house === 'education.school' ? 'জিনিস দান' : 'মসজিদে জিনিস দান', $house === 'education.school' ? 'Gifts in kind' : 'Gifts in kind of the mosque', $house === 'health.chamber' ? 'community.mosque' : $house],
            // Batch 30 (M48.03, M48.07): pay, and what is written beside the assets.
            ['mosque_staff', $house !== 'community.mosque' ? 'বেতনের তালিকার মানুষ' : 'মসজিদের ইমাম, মুয়াজ্জিন ও খাদেম', $house !== 'community.mosque' ? 'People on the pay list' : 'Imam, muazzin and khadem of the mosque', $house],
            ['mosque_staff_rates', 'তাঁদের ঠিক করা বেতন', 'Their pay by month', $house],
            ['mosque_wages', 'মাসের বেতন', 'Pay written by month', $house],
            ['mosque_pay_runs', 'একবারে দেওয়া বেতন', 'Times of paying', $house],
            ['mosque_payments', 'বেতনের কে কত পেলেন', 'What each of them got', $house],
            ['mosque_assets', 'মসজিদের সম্পদ ও ওয়াকফ জমির তথ্য', 'Assets and waqf land of the mosque', 'community.mosque'],
            // Batch 30 (M48.06): without the list of donors.
            ['mosque_public_accounts', 'সবার জন্য মাসের হিসাব', 'Accounts by month for everybody', 'community.mosque'],
            // Batch 30 (M49.01, M49.04): what is written beside a member of an association; name and mobile stand in the set of parties, sums in the vouchers.
            ['coop_members', 'সমিতির সদস্য', 'Members of the association', 'community.association'],
            ['coop_groups', 'সমিতির দল', 'Groups of the association', 'community.association'],
            ['coop_share_moves', 'শেয়ারের খাতা', 'Register of shares', 'community.association'],
            ['coop_statements', 'SMS-এ পাঠানো হিসাব', 'Accounts sent by SMS', 'community.association'],
            // Batch 30 (M49.02): savings taken and paid back.
            ['coop_saving_sheets', 'সঞ্চয় জমার তালিকা', 'Times savings were taken', 'community.association'],
            ['coop_saving_rows', 'কার কত সঞ্চয় ও জরিমানা', 'Savings and fines by member', 'community.association'],
            ['coop_saving_backs', 'সঞ্চয় ফেরত', 'Savings paid back', 'community.association'],
            ['coop_saving_reminders', 'সঞ্চয়ের SMS', 'SMS about savings', 'community.association'],
            // Batch 31 (M49.05): how the profit of a year was shared, and the part of each member.
            ['coop_profit_shares', 'মুনাফা বণ্টন', 'Profit shared by year', 'community.association'],
            ['coop_profit_parts', 'মুনাফায় কার কত ভাগ', 'Part of each member in the profit', 'community.association'],
            // Batch 30 (M49.03): requests for loans, who stands surety, what was let off; the money stands in the set of vouchers.
            ['coop_loans', 'সদস্যদের ঋণের আবেদন', 'Requests of members for loans', 'community.association'],
            ['coop_loan_guarantors', 'ঋণের জামিনদার', 'Guarantors of loans', 'community.association'],
            ['coop_loan_lets', 'ঋণে ছাড়', 'Let off of loans', 'community.association'],
            // Batch 31 (M50.01, M50.02): flats, who owned or rented them, and receipts; names and mobiles stand in the set of parties, sums in the vouchers, what is asked for in the schedules.
            ['flats', 'ভবনের ফ্ল্যাট', 'Flats of the building', 'community.building'],
            ['flat_people', 'ফ্ল্যাটের মালিক ও ভাড়াটিয়া', 'Owners and tenants of flats', 'community.building'],
            ['flat_receipts', 'ফ্ল্যাটের টাকা জমার রসিদ', 'Receipts of flats', 'community.building'],
            // Batch 31 (M50.03 to M50.05): notices of a building, who got an SMS, the published accounts, what was asked for repairs and meters.
            ['flat_notices', 'ভবনের নোটিশ', 'Notices of the building', 'community.building'],
            ['flat_messages', 'ভবনের SMS', 'SMS of the building', 'community.building'],
            // Batch 44 (M76.01): on which serials an SMS went; no name, no mobile, no text.
            ['chamber_messages', 'সিরিয়ালের SMS', 'SMS on serials', 'health.chamber'],
            // Batch 43 (M73.03): which guardian had an SMS about which students (their ids), on which day; no name, no sum.
            ['edu_messages', 'অভিভাবকের SMS', 'SMS to guardians', \App\Modules\EduFees\Support\Receipts::area($b)],
            ['flat_month_accounts', 'সবার জন্য মাসের হিসাব', 'Accounts of the month for everybody', 'community.building'],
            ['flat_asks', 'মেরামতের জন্য চাওয়া টাকা', 'Money asked for repairs', 'community.building'],
            ['flat_meter_dues', 'ফ্ল্যাটের মিটারের টাকা', 'Dues by meters of flats', 'community.building'],
            // Batch 31 (M51.02): what a club was given; sum, giver and project stand in the set of vouchers.
            ['club_gifts', 'ক্লাবের চাঁদা, দান ও অনুদান', 'Subscriptions, donations and grants of the club', 'community.club'],
            ['club_things', 'ক্লাবে জিনিস দান', 'Gifts in kind of the club', 'community.club'],
            // Batch 43 (M73.05): what a school or madrasa was given; sum, giver and fund stand in the set of vouchers.
            ['school_gifts', 'স্কুল ও মাদ্রাসার দান', 'Donations of the school', 'education.school'],
            ['club_grants', 'অনুদানের শর্ত', 'Terms of grants', 'community.club'],
            ['club_years', 'বার্ষিক প্রতিবেদন', 'Annual reports of the club', 'community.club'],
            ['club_foreign_papers', 'বিদেশি অনুদানের নিবন্ধন', 'Registration for foreign grants', 'community.club'],
            // Batch 27 (M44.03).
            ['travel_bookings', 'ট্রাভেল বুকিং', 'Travel bookings', 'service.travel'],
            ['travel_booking_lines', 'বুকিংয়ের যাত্রী ও দাম', 'People and prices of bookings', 'service.travel'],
            ['travel_dues', 'যাত্রার কিস্তি', 'Instalments of journeys', 'service.travel'],
            // Batch 28 (M44.05): costs of groups, what came back of them, and what was planned.
            ['travel_costs', 'গ্রুপের খরচ', 'Costs of groups', 'service.travel'],
            ['travel_cost_backs', 'গ্রুপের খরচ ফেরত ও লোকসান', 'Costs of groups given back or lost', 'service.travel'],
            ['travel_cost_plans', 'গ্রুপের ধরা খরচ', 'Planned costs of groups', 'service.travel'],
            // Batch 27 (M44.04).
            ['travel_consents', 'যাত্রার SMS-এর সম্মতি', 'Agreement to SMS about journeys', 'service.travel'],
            ['travel_messages', 'যাত্রার কথা জানানো', 'Customers told about journeys', 'service.travel'],
            ['airlines', 'এয়ারলাইনের তালিকা', 'Airlines', 'service.travel'],
            ['air_ticket_sales', 'এয়ার টিকিট বিক্রি', 'Air tickets sold', 'service.travel'],
            ['air_tickets', 'এয়ার টিকিট', 'Air tickets', 'service.travel'],
            ['air_ticket_events', 'এয়ার টিকিটের বাতিল, ফেরত ও তারিখ বদল', 'Air tickets void, refunded or changed', 'service.travel'],
            ['documents', 'কাগজপত্র', 'Documents', 'core.document'],
            ['qr_codes', 'QR কোড', 'QR codes', 'core.qr'],
            ['qr_scans', 'QR পাতা কতবার খোলা হয়েছে', 'Openings of QR pages', 'core.qr'],
            ['qr_consents', 'খামারের নাম দেখানোর অনুমতি', 'Agreement to show the farm\'s name', 'core.qr'],
            // Batch 41 (M69.01, M69.02): rooms of a hotel with their prices, bookings with their nights and what was changed; who booked is a party.
            ['hotel_room_types', 'রুমের ধরন', 'Kinds of room', 'service.hotel'],
            ['hotel_rates', 'বিশেষ দিনের ভাড়া', 'Prices of certain days', 'service.hotel'],
            ['hotel_rooms', 'হোটেলের রুম', 'Rooms of the hotel', 'service.hotel'],
            ['hotel_room_shuts', 'রুম যে কয়দিন বন্ধ', 'Days a room is shut', 'service.hotel'],
            ['hotel_stays', 'রুমের বুকিং', 'Bookings of rooms', 'service.hotel'],
            ['hotel_stay_nights', 'কোন রুম কোন রাতে', 'Rooms and nights of bookings', 'service.hotel'],
            ['hotel_stay_changes', 'বুকিংয়ে কী বদলেছে', 'What was changed on bookings', 'service.hotel'],
            // Batch 41 (M69.05): online agents (who one is stands with its party) and what was agreed for a booking.
            ['hotel_agents', 'অনলাইন এজেন্ট', 'Online agents', 'service.hotel'],
            ['hotel_agent_stays', 'এজেন্টের পাঠানো বুকিংয়ের কমিশন', 'Commission agreed for bookings of agents', 'service.hotel'],
            // Batch 43 (M73.02, M74.02): fees of students, by number of the student and never with a name.
            ['edu_fee_heads', 'ফি-র নাম', 'Fees', $fees = \App\Modules\EduFees\Support\Receipts::area($b)],
            ['edu_fee_rates', 'কোন ফি কত', 'What a fee costs', $fees],
            ['edu_fee_terms', 'ছাড় ও বাড়তি ফি', 'Discounts and extra fees', $fees],
            ['edu_charges', 'বসানো ফি', 'Fees asked', $fees],
            ['edu_receipts', 'ফি-র রসিদ', 'Receipts of fees', $fees],
            ['edu_receipt_lines', 'কোন রসিদে কোন ফি', 'What a receipt was for', $fees],
            // Batch 44 (M76.02): visit fees of a chamber, by serial and never with a name.
            ['chamber_fee_rates', 'ভিজিটের ফি-র তালিকা', 'List of visit fees', 'health.chamber'],
            ['chamber_fees', 'ভিজিটের ফি ও রসিদ', 'Visit fees and receipts', 'health.chamber'],
            ['chamber_places', 'ডাক্তারের চেম্বার', 'Chambers of the doctor', 'health.chamber'], // batch 45 (M76.04)
            ['business_modules', 'মডিউল', 'Modules', null],
        ] as [$table, $bn, $en, $module]) {
            $add(['key' => $table, 'bn' => $bn, 'en' => $en, 'table' => $table, 'module' => $module,
                // One never paid online is not the seller's to see (M18.03).
                'query' => match ($table) {
                    'trips' => DB::table($table)->where('business_id', $id)->orderBy('from_on')->orderBy('operation_id'),
                    'seller_orders' => DB::table($table)->where('business_id', $id)->where(fn ($q) => $q->where('payment_method', 'cod')->orWhereNotNull('paid_at'))->orderBy('placed_at')->orderBy('id'),
                    // Those about services stand on their own (M81.15).
                    'complaints' => DB::table($table)->where('business_id', $id)->whereNull('service_booking_id')->orderBy('opened_at')->orderBy('id'),
                    // Its key is the one of its operation (M39.01).
                    'rentals' => DB::table($table)->where('business_id', $id)->orderBy('from_at')->orderBy('operation_id'),
                    // Batch 26 (M42.01): a list of pairs without an id of its own.
                    'salon_staff_services' => DB::table($table)->whereIn('staff_id', DB::table('salon_staff')->where('business_id', $id)->select('id'))->orderBy('staff_id')->orderBy('service_id'),
                    // M42.03: lines and uses go with their package or plan.
                    'salon_plan_services' => DB::table($table)->whereIn('plan_id', DB::table('salon_plans')->where('business_id', $id)->select('id'))->orderBy('plan_id')->orderBy('sort'),
                    'salon_package_lines', 'salon_package_uses' => DB::table($table)->whereIn('package_id', DB::table('salon_packages')->where('business_id', $id)->select('id'))->orderBy('package_id')->orderBy('id'),
                    // M43.03 (batch 27): a list of pairs too.
                    'laundry_move_pieces' => DB::table($table)->whereIn('move_id', DB::table('laundry_moves')->where('business_id', $id)->select('id'))->orderBy('move_id')->orderBy('piece_id'),
                    // M82.02 (batch 46): lines go with their slip.
                    'rest_slip_lines' => DB::table($table)->whereIn('slip_id', DB::table('rest_slips')->where('business_id', $id)->select('id'))->orderBy('slip_id')->orderBy('position')->orderBy('id'),
                    // M48.07 (batch 30): one row beside each asset.
                    'mosque_assets' => DB::table($table)->where('business_id', $id)->orderBy('created_at')->orderBy('asset_id'),
                    // M50.01 (batch 31): so is a flat.
                    'flats' => DB::table($table)->where('business_id', $id)->orderBy('created_at')->orderBy('asset_id'),
                    default => null,
                },
                'drop' => ['fish_ponds' => ['created_by'], 'fish_leases' => ['form_key', 'schedule_id', 'end_told_on', 'created_by'], 'fish_lease_ponds' => ['running_pond_id'], 'fish_cycles' => ['created_by'], 'fish_stockings' => ['form_key', 'created_by', 'undone_by'], 'fish_moves' => ['form_key', 'created_by', 'undone_by'], 'fish_arots' => ['created_by'], 'fish_sales' => ['carried_by', 'form_key', 'created_by', 'undone_by'], 'fish_sale_slips' => ['form_key', 'created_by', 'undone_by'], 'fish_sale_costs' => ['form_key'], 'hatch_broods' => ['form_key', 'created_by'], 'hatch_brood_moves' => ['form_key', 'created_by', 'undone_by'], 'hatch_runs' => ['form_key', 'created_by'], 'hatch_costs' => ['form_key', 'created_by', 'undone_by'], 'hatch_lots' => ['form_key', 'created_by', 'undone_by'], 'hatch_moves' => ['form_key', 'created_by', 'undone_by'], 'hatch_sales' => ['form_key', 'created_by', 'undone_by'], 'garage_vehicles' => ['reg_key', 'created_by'], 'garage_consents' => ['asked_by'], 'garage_free_lines' => ['created_by'], 'garage_messages' => ['created_by'], 'garage_reminders' => ['form_key', 'created_by'], 'garage_warranties' => ['created_by'], 'fish_before_links' => ['created_by'], 'fish_profit_choices' => ['updated_by'], 'garage_vehicle_owners' => ['created_by'], 'garage_vehicle_readings' => ['created_by'], 'garage_works' => ['name_key'], 'garage_jobs' => ['form_key', 'created_by'], 'garage_job_lines' => ['created_by', 'done_by'], 'garage_job_consents' => ['created_by'], 'garage_job_moves' => ['before', 'made_by'], 'garage_bills' => ['form_key', 'created_by'], 'garage_outside_parts' => ['form_key', 'row_no', 'created_by'], 'rest_dishes' => ['created_by'], 'rest_uses' => ['form_key', 'created_by'], 'rest_tables' => ['name_key', 'created_by'], 'rest_waiters' => ['user_id', 'created_by'], 'garage_mechanics' => ['user_id', 'created_by'], 'garage_line_mechanics' => ['created_by'], 'garage_commission_rules' => ['created_by'], 'rest_orders' => ['form_key', 'created_by'], 'rest_bills' => ['form_key', 'created_by'], 'rest_slips' => ['created_by'], 'rest_markets' => ['form_key', 'created_by'], 'rest_buy_rows' => ['bought_by'], 'rest_wastes' => ['form_key', 'line_no', 'created_by', 'undone_by'], 'vet_animals' => ['form_key', 'created_by'], 'vet_visits' => ['form_key', 'created_by'], 'vet_fees' => ['created_by'], 'vet_bills' => ['form_key', 'created_by'], 'chamber_places' => ['form_key', 'created_by'], 'chamber_fee_rates' => ['created_by'], 'chamber_fees' => ['form_key', 'created_by'], 'edu_pay_rates' => ['created_by'], 'edu_pay_slips' => ['form_key', 'created_by'], 'edu_pay_payments' => ['form_key', 'created_by'], 'edu_fee_heads' => ['created_by'], 'edu_fee_rates' => ['created_by'], 'edu_fee_terms' => ['created_by'], 'edu_charges' => ['ask_key', 'created_by'], 'edu_receipts' => ['form_key', 'created_by'], 'school_gifts' => ['form_key', 'created_by'], 'brick_goods' => ['created_by'], 'brick_sortings' => ['form_key', 'created_by'], 'brick_sales' => ['truck', 'driver', 'place', 'form_key', 'created_by'], 'brick_seasons' => ['form_key', 'created_by'], 'brick_raws' => ['form_key', 'created_by', 'undone_by'], 'brick_lots' => ['form_key', 'created_by', 'undone_by'], 'brick_outs' => ['form_key', 'created_by', 'undone_by'], 'work_wage_rates' => ['created_by'], 'work_entries' => ['created_by'], 'work_wage_runs' => ['form_key', 'created_by'], 'work_wage_payments' => ['form_key', 'created_by'], 'brick_sardars' => ['from_where'], 'brick_deals' => ['words', 'created_by'], 'brick_dadons' => ['form_key', 'created_by'], 'brick_settlings' => ['words', 'form_key', 'created_by', 'undone_by'], 'furniture_goods' => ['created_by'], 'furniture_tallies' => ['from_words', 'form_key', 'created_by'], 'furniture_makes' => ['form_key', 'created_by', 'undone_by'], 'furniture_orders' => ['buyer_name', 'place', 'form_key', 'created_by', 'fits_by', 'discount_by'], 'furniture_order_photos' => ['path', 'created_by'], 'furniture_order_changes' => ['created_by'], 'hotel_agents' => ['created_by'], 'factory_buyer_orders' => ['place', 'form_key', 'created_by', 'discount_by'], 'factory_buyer_moves' => ['took_by', 'vehicle', 'form_key', 'created_by'], 'factory_goods' => ['created_by'], 'factory_boms' => ['created_by'], 'factory_orders' => ['form_key', 'created_by'], 'factory_runs' => ['form_key', 'created_by', 'undone_by'], 'bake_goods' => ['created_by'], 'bake_recipes' => ['created_by'], 'bake_batches' => ['form_key', 'created_by', 'undone_by'], 'bake_day_lines' => ['form_key', 'created_by'], 'bake_orders' => ['place', 'cake_words', 'form_key', 'created_by', 'discount_by'], 'bake_outlets' => ['created_by'], 'bake_outlet_prices' => ['created_by'], 'bake_supplies' => ['form_key', 'created_by'], 'event_gears' => ['created_by'], 'event_gear_counts' => ['form_key', 'created_by'], 'event_gear_uses' => ['created_by'], 'gear_hires' => ['place', 'form_key', 'created_by', 'discount_by'], 'gear_hire_backs' => ['form_key', 'created_by'], 'event_bookings' => ['place', 'form_key', 'created_by', 'discount_by'], 'event_booking_changes' => ['created_by'], 'hotel_room_types' => ['created_by'], 'hotel_rates' => ['created_by'], 'hotel_rooms' => ['number_key', 'cleaning_by', 'created_by'], 'hotel_room_shuts' => ['created_by'], 'hotel_stays' => ['form_key', 'created_by'], 'hotel_stay_changes' => ['created_by'], 'used_phones' => ['form_key', 'created_by', 'neir_by'], 'used_phone_exchanges' => ['form_key', 'created_by'], 'mfs_floats' => ['told_at', 'created_by'], 'mfs_drawers' => ['told_at'], 'mfs_entries' => ['form_key', 'created_by'], 'mfs_days' => ['form_key', 'created_by', 'opened_by'], 'mfs_commission_rates' => ['created_by'], 'mfs_commissions' => ['form_key', 'created_by'], 'recharge_loads' => ['form_key', 'created_by'], 'sale_plans' => ['form_key', 'created_by'], 'sale_plan_changes' => ['created_by'], 'build_goods' => ['created_by'], 'price_changes' => ['form_key', 'created_by'], 'price_change_lines' => ['lists'], 'build_quotes' => ['form_key', 'created_by'], 'book_goods' => ['created_by'], 'book_seasons' => ['created_by'], 'publisher_terms' => ['created_by'], 'book_returns' => ['form_key', 'created_by'], 'event_halls' => ['created_by'], 'event_shifts' => ['created_by'], 'event_packages' => ['created_by'], 'small_keys' => ['created_by'], 'schools' => ['created_by', 'discount_by'], 'book_lists' => ['created_by'], 'school_orders' => ['form_key', 'created_by', 'discount_by'], 'customer_sites' => ['place', 'created_by'], 'site_sales' => ['form_key', 'created_by'], 'site_deliveries' => ['form_key', 'created_by'], 'phone_goods' => ['created_by'], 'serial_units' => ['created_by'], 'serial_moves' => ['created_by', 'stock_entry_id'], 'service_centers' => ['created_by'], 'warranty_claims' => ['form_key', 'created_by'], 'tailor_wage_rates' => ['created_by'], 'tailor_wage_runs' => ['form_key', 'created_by'], 'tailor_wage_payments' => ['form_key', 'created_by'], 'eid_seasons' => ['created_by'], 'eid_discounts' => ['created_by'], 'repair_tickets' => ['form_key', 'created_by'], 'repair_parts' => ['created_by'], 'repair_moves' => ['before', 'made_by'], 'repair_bills' => ['form_key', 'created_by'], 'repair_consents' => ['asked_by'], 'repair_messages' => ['created_by'], 'sack_advances' => ['form_key', 'created_by', 'undone_by'], 'sack_advance_steps' => ['form_key', 'created_by', 'undone_by'], 'cloth_goods' => ['created_by'], 'tailor_garments' => ['created_by'], 'tailor_measures' => ['figures', 'created_by'], 'tailor_orders' => ['form_key', 'created_by'], 'tailor_order_lines' => ['figures'], 'tailor_bills' => ['form_key', 'created_by'], 'tailor_consents' => ['asked_by'], 'tailor_messages' => ['created_by'], 'mill_goods' => ['created_by'], 'paddy_buys' => ['form_key', 'created_by'], 'mill_runs' => ['form_key', 'created_by', 'undone_by'], 'feed_goods' => ['created_by'], 'company_terms' => ['created_by'], 'company_targets' => ['form_key', 'created_by'], 'company_bonuses' => ['form_key', 'created_by'], 'farmer_farms' => ['created_by'], 'farmer_batches' => ['created_by'], 'farmer_batch_days' => ['created_by'], 'farmer_batch_sales' => ['form_key', 'created_by'], 'fat_buys' => ['form_key', 'created_by', 'undone_by'], 'fat_animals' => ['created_by'], 'fat_sales' => ['created_by'], 'cold_rooms' => ['created_by'], 'cold_seasons' => ['created_by'], 'cold_rates' => ['created_by'], 'cold_lots' => ['form_key', 'created_by'], 'cold_moves' => ['created_by'], 'cold_counts' => ['created_by'], 'cold_outs' => ['form_key', 'created_by'], 'cold_bills' => ['form_key', 'created_by'], 'buyer_advances' => ['form_key', 'created_by'], 'buyer_advance_moves' => ['form_key', 'created_by'], 'flats' => ['block_key', 'number_key', 'created_by'], 'flat_people' => ['form_key', 'created_by', 'sms_ok_by'], 'flat_receipts' => ['form_key', 'created_by'], 'mosque_wages' => ['form_key'], 'mosque_pay_runs' => ['form_key'], 'funds' => ['form_key', 'created_by'], 'mosque_projects' => ['form_key', 'created_by'], 'community_works' => ['form_key', 'created_by'], 'coop_members' => ['sms_ok_by'], 'coop_saving_sheets' => ['form_key', 'created_by'], 'coop_saving_backs' => ['form_key', 'asked_by', 'answered_by'], 'coop_saving_reminders' => ['created_by', 'sms_message_id'], 'coop_share_moves' => ['created_by'], 'coop_profit_shares' => ['created_by', 'booked_by'], 'coop_profit_parts' => ['changed_by'], 'coop_loans' => ['form_key', 'pay_key', 'created_by', 'decided_by'], 'coop_loan_lets' => ['form_key', 'created_by', 'undone_by'], 'coop_statements' => ['created_by', 'sms_message_id'], 'flat_notices' => ['form_key', 'created_by'], 'flat_messages' => ['created_by', 'sms_message_id'], 'flat_month_accounts' => ['published_by', 'closed_by'], 'flat_asks' => ['created_by'], 'flat_meter_dues' => ['created_by'], 'mosque_donations' => ['form_key', 'sheet_key'], 'mosque_things' => ['form_key'], 'club_gifts' => ['form_key', 'sheet_key'], 'club_things' => ['form_key'], 'club_grants' => ['form_key'], 'club_years' => ['created_by', 'final_by'], 'club_foreign_papers' => ['ended_by'], 'mosque_public_accounts' => ['donors'], 'community_people' => ['form_key', 'show_name_by'], 'committees' => ['form_key', 'told_until', 'created_by'], 'meetings' => ['form_key', 'created_by'], 'meeting_decisions' => ['form_key', 'told_until', 'created_by'], 'meeting_messages' => ['created_by', 'sms_message_id'], 'free_projects' => ['form_key'], 'free_milestones' => ['form_key'], 'free_times' => ['form_key'], 'free_invoices' => ['form_key'], 'free_receipts' => ['form_key'], 'press_uses' => ['form_key'], 'press_outside_works' => ['form_key'], 'press_outside_backs' => ['form_key'], 'press_outside_bills' => ['form_key'], 'free_team_works' => ['form_key'], 'free_team_earnings' => ['form_key'], 'free_team_runs' => ['form_key'], 'free_renewals' => ['form_key', 'told_for', 'told_step'], 'free_renewal_steps' => ['form_key'], 'con_projects' => ['form_key'], 'con_project_changes' => ['form_key'], 'con_progress' => ['form_key'], 'con_material_papers' => ['form_key'], 'con_cost_rows' => ['form_key'], 'con_bills' => ['form_key'], 'con_money_entries' => ['form_key'], 'con_securities' => ['form_key'], 'press_estimates' => ['form_key'], 'press_jobs' => ['form_key'], 'press_proofs' => ['form_key'], 'press_deliveries' => ['form_key'], 'laundry_bills' => ['form_key'], 'laundry_claims' => ['form_key', 'photo_path'], 'laundry_claim_payments' => ['form_key'], 'laundry_moves' => ['form_key'], 'laundry_trips' => ['form_key'], 'laundry_trip_receipts' => ['form_key'], 'laundry_orders' => ['form_key'], 'laundry_photos' => ['path'], 'home_receipts' => ['path'], 'air_ticket_sales' => ['form_key'], 'air_ticket_events' => ['form_key'], 'travel_groups' => ['form_key'], 'travel_bookings' => ['form_key'], 'travel_costs' => ['form_key'], 'travel_cost_backs' => ['form_key'], 'travellers' => ['health_agreed_at', 'health_agreed_by'], 'charging_logs' => ['form_key'], 'fuel_fills' => ['form_key'], 'bus_sheets' => ['form_key'], 'bus_rounds' => ['form_key'], 'bus_tickets' => ['form_key'], 'bus_shares' => ['form_key'], 'employees' => ['photo_path'], 'trips' => ['form_key'], 'trip_loads' => ['form_key'], 'trip_entries' => ['form_key'], 'livestock_trades' => ['form_key'], 'poultry_egg_moves' => ['form_key'], 'livestock_units' => ['form_key', 'photo_path'], 'dairy_cows' => ['mother_before', 'created_by'], 'dairy_cow_photos' => ['path', 'created_by'], 'dairy_milk_days' => ['created_by'], 'milk_customers' => ['created_by'], 'milk_prices' => ['created_by'], 'milk_pauses' => ['created_by'], 'milk_deliveries' => ['created_by', 'updated_by'], 'milk_round_days' => ['created_by'], 'milk_bills' => ['form_key', 'created_by'], 'livestock_milk_kept' => ['created_by'], 'livestock_batches' => ['form_key', 'running_pond_id'], 'livestock_records' => ['form_key'], 'care_tasks' => ['form_key'], 'dairy_breedings' => ['steps', 'schedules', 'created_by'], 'feed_dealers' => ['created_by'], 'dairy_feedings' => ['form_key'], 'rentals' => ['form_key'], 'appointments' => ['form_key'], 'salon_bills' => ['form_key'], 'salon_packages' => ['form_key'], 'salon_card_terms' => ['form_key'], 'salon_plan_events' => ['form_key'], 'salon_commission_changes' => ['form_key'], 'salon_commission_payments' => ['form_key'], 'salon_uses' => ['form_key'], 'con_gang_jobs' => ['form_key'], 'con_gang_works' => ['form_key'], 'con_wage_runs' => ['form_key'], 'con_labour_advances' => ['form_key'], 'hr_leaves' => ['paper_path'], 'staff_advances' => ['form_key'], 'staff_advance_entries' => ['form_key'], 'staff_payments' => ['form_key'], 'staff_leavings' => ['form_key'], 'staff_tax_deposits' => ['form_key'], 'staff_pf_rows' => ['batch'], 'daily_deposits' => ['form_key'], 'daily_let_offs' => ['form_key'], 'vehicle_incidents' => ['form_key'], 'vehicle_incident_money' => ['form_key'], 'vehicle_incident_photos' => ['file_path', 'file_hash'], 'asset_service_logs' => ['form_key'], 'asset_books' => ['form_key'], 'asset_depreciation_runs' => ['form_key'], 'asset_disposals' => ['form_key'], 'vehicle_jobs' => ['form_key'], 'vehicle_job_lines' => ['name_key'], 'asset_services' => ['told_total'], 'hr_months' => ['totals'], 'documents' => ['file_path'], 'driver_papers' => ['file_path'], 'rental_handovers' => ['form_key'], 'rental_handover_photos' => ['path', 'thumb_path'], 'seller_couriers' => ['credentials', 'notice_key'], 'bank_recons' => ['staged', 'left_out', 'sheet'], 'cod_remits' => ['left_out'], 'agent_jobs' => ['fetch_code', 'proof_path'], 'seller_ratings' => ['user_id'], 'seller_payments' => ['sender_account', 'screenshot_path'], 'big_listings' => ['registration_no', 'search_words'], 'big_listing_fees' => ['sender_account'], 'featured_listings' => ['sender_account', 'last_turn'], 'listing_viewings' => ['view_key', 'user_id'], 'ad_package_orders' => ['user_id', 'back_by', 'begun_at', 'warned_days', 'told_over_at'], 'seller_payout_accounts' => ['number']][$table] ?? [],
                'last4' => $table === 'documents' ? ['number'] : []]);
        }

        // Batch 30 (M49.01): numbers and days of the members of an association, which is no mosque (community_people above is for one).
        $add(['key' => 'coop_people', 'bn' => 'সমিতির সদস্যের নম্বর ও তারিখ', 'en' => 'Numbers and days of members', 'table' => 'community_people', 'module' => 'community.association',
            'columns' => ['party_id', 'number', 'member_since', 'member_until', 'member_end_reason', 'member_note', 'created_at'],
            'query' => DB::table('community_people')->where('business_id', $id)->where('nameless', false)->orderBy('number')->orderBy('id')]);

        // Batch 31 (M50.01): numbers and days of the owners and tenants as members of the association of a building.
        $add(['key' => 'building_people', 'bn' => 'ফ্ল্যাট মালিক সমিতির সদস্যের নম্বর ও তারিখ', 'en' => 'Numbers and days of members of the building', 'table' => 'community_people', 'module' => 'community.building',
            'columns' => ['party_id', 'number', 'member_since', 'member_until', 'member_end_reason', 'member_note', 'created_at'],
            'query' => DB::table('community_people')->where('business_id', $id)->where('nameless', false)->orderBy('number')->orderBy('id')]);

        // Batch 51 (M50.06): how many came to which flat and when; never who, nor why a line was changed.
        $add(['key' => 'gate_visits', 'bn' => 'গেটের খাতা (নাম ও নম্বর ছাড়া)', 'en' => 'Gate book (without names and numbers)', 'table' => 'gate_visits', 'module' => 'community.building',
            'columns' => $gate = ['asset_id', 'kind', 'people', 'day', 'in_at', 'out_at', 'removed_at', 'created_at'], 'query' => DB::table('gate_visits')->where('business_id', $id)->orderBy('in_at')->orderBy('id')->select([...$gate, 'id'])]);

        // Batch 31 (M51.01): numbers, days, kinds and countries of the members and donors of a club.
        $add(['key' => 'club_people', 'bn' => 'ক্লাবের সদস্য ও দাতার তথ্য', 'en' => 'Details of members and donors of the club', 'table' => 'community_people', 'module' => 'community.club',
            'columns' => ['party_id', 'number', 'member_kind', 'member_kind_words', 'member_since', 'member_until', 'member_end_reason', 'member_note', 'donor_since', 'donor_until', 'donor_end_reason', 'donor_note', 'donor_from', 'donor_country', 'show_name', 'show_name_on', 'created_at'],
            'query' => DB::table('community_people')->where('business_id', $id)->where('nameless', false)->orderBy('number')->orderBy('id')]);

        // Batch 44 (M76.01): serials, and the patients of a chamber by number only: who comes to a doctor never leaves in a file; and their consents.
        foreach ([['chamber_serials', 'চেম্বারের সিরিয়াল', 'Serials of the chamber', ['place_id', 'day', 'from_time', 'number', 'kind', 'state', 'why', 'patient_id', 'follows_id', 'by_phone', 'came_at', 'in_at', 'done_at', 'ended_at', 'created_at']],
            ['chamber_patients', 'রোগীর নম্বর (নাম ছাড়া)', 'Numbers of patients (without names)', ['number', 'last_on', 'wiped_at', 'created_at']], ['chamber_consents', 'রোগীর সম্মতি', 'Consents of patients', ['patient_id', 'kind', 'given', 'day', 'how', 'given_by', 'version', 'created_at']]] as [$table, $bn, $en, $columns]) {
            // Batch 45: patients and consents of a diagnostic centre stand in the same tables.
            $add(['key' => $table, 'bn' => $bn, 'en' => $en, 'table' => $table, 'module' => $table !== 'chamber_serials' && ! ModuleSwitch::on($b, 'health.chamber') && ModuleSwitch::on($b, 'health.diagnostic') ? 'health.diagnostic' : 'health.chamber', 'columns' => $columns, 'query' => DB::table($table)->where('business_id', $id)->orderBy('created_at')->orderBy('id')->select([...$columns, 'id'])]);
        }

        // Batch 45 (M77): tests and prices of a diagnostic centre, its bills by number and never with whose they were, where the papers are, the money, and on which bills an SMS went.
        foreach ([['diag_tests', 'টেস্টের তালিকা', 'List of tests', ['name', 'short_name', 'kind', 'hours', 'active', 'created_at'], []], ['diag_test_prices', 'টেস্টের দাম', 'Prices of tests', ['test_id', 'amount_paisa', 'starts_on', 'created_at'], ['amount_paisa']],
            ['diag_bills', 'সেন্টারের বিল (নাম ছাড়া)', 'Bills of the centre (without names)', ['number', 'day', 'gross_paisa', 'less_paisa', 'less_why', 'net_paisa', 'ready_by', 'state', 'cancel_why', 'cancelled_at', 'created_at'], ['gross_paisa', 'less_paisa', 'net_paisa']],
            ['diag_bill_lines', 'বিলের টেস্ট', 'Tests of the bills', ['bill_id', 'name', 'price_paisa', 'less_paisa', 'state', 'dropped_at', 'ready_at', 'handed_at', 'handed_how', 'created_at'], ['price_paisa', 'less_paisa']],
            ['diag_bill_money', 'বিলের টাকা', 'Money of the bills', ['bill_id', 'kind', 'number', 'day', 'amount_paisa', 'voucher_id', 'undone_at', 'created_at'], ['amount_paisa']],
            ['diag_messages', 'কাগজ প্রস্তুতের SMS', 'SMS that papers are ready', ['bill_id', 'kind', 'by_itself', 'state', 'created_at'], []]] as [$table, $bn, $en, $columns, $money]) {
            $add(['key' => $table, 'bn' => $bn, 'en' => $en, 'table' => $table, 'module' => 'health.diagnostic', 'columns' => $columns, 'money' => $money, 'query' => DB::table($table)->where('business_id', $id)->orderBy('created_at')->orderBy('id')->select([...$columns, 'id'])]);
        }

        // Batch 45 (M77.03, M77.04): referring doctors with what was reckoned and given (by bill, never which test), and reagents with their use.
        foreach ([['diag_referrers', 'রেফার করা ডাক্তার', 'Referring doctors', ['party_id', 'name', 'state', 'created_at'], []], ['diag_referrer_rates', 'রেফার করা ডাক্তারের হার', 'Rates of referring doctors', ['referrer_id', 'test_id', 'test_kind', 'permyriad', 'each_paisa', 'starts_on', 'created_at'], ['each_paisa']],
            ['diag_referrals', 'রেফার করা ডাক্তারের পাওনার হিসাব', 'Reckonings of referring doctors', ['referrer_id', 'from_day', 'until_day', 'total_paisa', 'state', 'voucher_id', 'created_at'], ['total_paisa']],
            ['diag_referral_lines', 'হিসাবে ধরা বিল', 'Bills in the reckonings', ['referral_id', 'bill_id', 'kind', 'base_paisa', 'permyriad', 'each_paisa', 'fee_paisa', 'stands', 'created_at'], ['base_paisa', 'each_paisa', 'fee_paisa']],
            ['diag_referral_pays', 'রেফার করা ডাক্তারকে দেওয়া টাকা', 'Money given to referring doctors', ['referrer_id', 'day', 'paisa', 'state', 'voucher_id', 'created_at'], ['paisa']],
            ['diag_reagents', 'রিএজেন্ট ও কিট', 'Reagents and kits', ['item_id', 'kind', 'keep_cool', 'tests_each', 'company_name', 'created_at'], []], ['diag_test_supplies', 'কোন টেস্টে কত লাগে', 'What each test takes', ['test_id', 'item_id', 'qty', 'unit_id', 'created_at'], []],
            ['diag_reagent_uses', 'রিএজেন্ট ও কিটের ব্যবহার', 'Use of reagents and kits', ['bill_id', 'day', 'state', 'why', 'created_at'], []], ['diag_reagent_use_lines', 'ব্যবহার করা জিনিস', 'Items used', ['use_id', 'test_id', 'item_id', 'unit_id', 'qty', 'qty_base', 'state', 'cost_paisa', 'voucher_id', 'created_at'], ['cost_paisa']]] as [$table, $bn, $en, $columns, $money]) {
            $add(['key' => $table, 'bn' => $bn, 'en' => $en, 'table' => $table, 'module' => 'health.diagnostic', 'columns' => $columns, 'money' => $money, 'query' => DB::table($table)->where('business_id', $id)->orderBy('created_at')->orderBy('id')->select([...$columns, 'id'])]);
        }

        // Batch 43 (M73.01, M74.02): classes, students with their names in the owner's own copy only, where they were, and the consents of the guardians.
        foreach ([['edu_groups', 'ক্লাস ও ব্যাচ', 'Classes and batches', ['house', 'name', 'section', 'seats', 'state', 'created_at']], ['edu_students', 'ছাত্রছাত্রী', 'Students', ['house', 'number', 'name_enc', 'party_id', 'relation', 'admitted_on', 'left_on', 'left_why', 'wiped_at', 'created_at']],
            ['edu_enrolments', 'কে কোন ক্লাসে কবে', 'Who was in which class', ['house', 'student_id', 'group_id', 'year', 'roll', 'from_on', 'until_on', 'created_at']], ['edu_consents', 'অভিভাবকের সম্মতি', 'Consents of guardians', ['house', 'student_id', 'party_id', 'kind', 'given', 'day', 'how', 'version', 'created_at']]] as [$table, $bn, $en, $columns]) {
            $add(['key' => $table, 'bn' => $bn, 'en' => $en, 'table' => $table, 'module' => \App\Modules\EduStudents\Support\Houses::get(\App\Modules\EduStudents\Support\Houses::on($b)[0] ?? 'school')['area'], 'columns' => $columns,
                'query' => DB::table($table)->where('business_id', $id)->orderBy('created_at')->orderBy('id')->select([...$columns, 'id'])]);
        }

        // Batch 43 (M73.05): days of the donors of a school or madrasa; names stand in the set of parties.
        $add(['key' => 'school_donors', 'bn' => 'স্কুল ও মাদ্রাসার দাতার তথ্য', 'en' => 'Details of donors of the school', 'table' => 'community_people', 'module' => 'education.school',
            'columns' => ['party_id', 'donor_since', 'donor_until', 'donor_end_reason', 'donor_note', 'created_at'],
            'query' => DB::table('community_people')->where('business_id', $id)->where('nameless', false)->orderBy('created_at')->orderBy('id')]);

        // M13.19 (batch 26): the sheets of the business only; a person's own sheet is in that person's own copy and nowhere else.
        $zakat = fn () => DB::table('zakat_sheets')->where('kind', 'business')->where('business_id', $id);
        $add(['key' => 'zakat_sheets', 'bn' => 'যাকাতের হিসাব', 'en' => 'Sheets of zakat', 'table' => 'zakat_sheets', 'module' => null, 'columns' => ['on_day', 'version_no', 'state', 'data_enc', 'finished_at', 'created_at'],
            'query' => $zakat()->orderBy('on_day')->orderBy('version_no')->orderBy('id')->select(['on_day', 'version_no', 'state', 'data_enc', 'finished_at', 'created_at', 'id'])]);
        $add(['key' => 'zakat_payments', 'bn' => 'যাকাত যা দেওয়া হয়েছে', 'en' => 'Zakat given', 'table' => 'zakat_payments', 'module' => null, 'columns' => ['paid_on', 'voucher_id', 'data_enc', 'undone_at', 'created_at'],
            'query' => DB::table('zakat_payments')->whereIn('series_id', $zakat()->select('series_id'))->orderBy('paid_on')->orderBy('id')->select(['paid_on', 'voucher_id', 'data_enc', 'undone_at', 'created_at', 'id'])]);

        // M53 (batch 32): who belongs to the family, and whose cost an entry was.
        $add(['key' => 'family_members', 'bn' => 'পরিবারের সদস্য', 'en' => 'Members of the family', 'table' => 'family_members', 'module' => 'home.family', 'drop' => ['membership_id', 'created_by']]);
        $add(['key' => 'family_marks', 'bn' => 'কার খরচ, কে দিয়েছেন', 'en' => 'Whose cost it was and who paid', 'table' => 'family_marks', 'module' => 'home.family', 'columns' => ['voucher_id', 'member_id', 'paid_by', 'created_at'],
            'query' => DB::table('family_marks')->where('business_id', $id)->orderBy('created_at')->orderBy('voucher_id')->select(['voucher_id', 'member_id', 'paid_by', 'created_at', 'voucher_id as id'])]);

        // M53.03 to M53.05 (batch 33): budgets of a year, money from abroad and what it went to, the head's words of a month; encrypted details for the owner's own copy.
        foreach ([['family_year_plans', 'বছরের বাজেট', 'Budgets of a year', ['starts_on', 'data_enc', 'created_at', 'updated_at'], 'starts_on'], ['family_remits', 'বিদেশ থেকে আসা টাকা', 'Money from abroad', ['voucher_id', 'member_id', 'party_id', 'data_enc', 'created_at', 'updated_at'], 'created_at'],
            ['family_remit_uses', 'বিদেশ থেকে আসা টাকা কোথায় গেল', 'What the money from abroad went to', ['remit_id', 'voucher_id', 'paisa', 'created_at'], 'created_at'], ['family_month_words', 'মাসের কথা', 'Words of a month', ['month', 'data_enc', 'created_at', 'updated_at'], 'month']] as [$table, $bn, $en, $columns, $order]) {
            $add(['key' => $table, 'bn' => $bn, 'en' => $en, 'table' => $table, 'module' => 'home.family', 'columns' => $columns, 'query' => DB::table($table)->where('business_id', $id)->orderBy($order)->orderBy('id')->select([...$columns, 'id'])]);
        }

        // M56.03 (batch 34): the to-do list, with its words in the owner's own copy.
        $add(['key' => 'my_tasks', 'bn' => 'কাজের তালিকা', 'en' => 'To-do list', 'table' => 'my_tasks', 'module' => 'home.assistant', 'columns' => $mine = ['day', 'time', 'priority', 'state', 'rule', 'data_enc', 'closed_at', 'created_at'],
            'query' => DB::table('my_tasks')->where('business_id', $id)->orderBy('created_at')->orderBy('id')->select([...$mine, 'id'])]);

        // M56.02, M56.04 (batch 34): the own papers without whose they are and without a number; special days with their names in the owner's own copy.
        foreach ([['my_papers', 'নিজের কাগজ ও মেয়াদ', 'Own papers and last days', ['kind', 'expires_on', 'remind_days', 'watch', 'created_at']], ['my_days', 'জন্মদিন ও বিশেষ দিন', 'Birthdays and special days', ['kind', 'month', 'day', 'remind', 'data_enc', 'created_at']]] as [$table, $bn, $en, $columns]) {
            $add(['key' => $table, 'bn' => $bn, 'en' => $en, 'table' => $table, 'module' => 'home.assistant', 'columns' => $columns, 'query' => DB::table($table)->where('business_id', $id)->orderBy('created_at')->orderBy('id')->select([...$columns, 'id'])]);
        }

        // M55.01 (batch 33): houses, units and tenants of a landlord, with the encrypted notes in the owner's own copy; of the papers only that there are some.
        foreach ([['rent_houses', 'ভাড়ার বাড়ি', 'Houses to let', ['asset_id', 'name', 'kind', 'district', 'upazila', 'floors', 'data_enc', 'archived_at', 'created_at'], 'asset_id'], ['rent_units', 'ভাড়ার ফ্ল্যাট ও ইউনিট', 'Flats and units to let', ['asset_id', 'house_id', 'number', 'kind', 'floor', 'sq_ft', 'rooms', 'use', 'use_on', 'shared', 'data_enc', 'archived_at', 'created_at'], 'asset_id'],
            ['rent_tenancies', 'ভাড়াটিয়া কোথায় কবে', 'Tenants, where and when', ['unit_id', 'party_id', 'from_on', 'until_on', 'people', 'data_enc', 'created_at'], 'id'], ['rent_agreements', 'ভাড়ার চুক্তি', 'Rent agreements', ['tenancy_id', 'status', 'starts_on', 'ends_on', 'closed_on', 'rise_on', 'data_enc', 'created_at'], 'id'], ['rent_agreement_rents', 'ভাড়া কবে কত', 'Rents from a month on', ['agreement_id', 'from_month', 'skipped', 'data_enc', 'created_at'], 'id'], // batch 34 (M55.02)
            ['rent_tenant_papers', 'যে ভাড়াটিয়ার কাগজ রাখা আছে', 'Tenants whose papers are kept', ['party_id', 'nid_last4', 'created_at'], 'id']] as [$table, $bn, $en, $columns, $key]) {
            $add(['key' => $table, 'bn' => $bn, 'en' => $en, 'table' => $table, 'module' => 'home.rent', 'columns' => $columns, 'query' => DB::table($table)->where('business_id', $id)->orderBy('created_at')->orderBy($key)->select([...$columns, $key.' as id'])]);
        }

        // M69.03 (batch 41): that guests were here, without name, places, number or picture; of papers only that there are some.
        foreach ([['hotel_guests', 'অতিথির খাতা (নাম ছাড়া)', 'Guest book (without names)', ['stay_id', 'room_id', 'is_first', 'age_group', 'why', 'foreign', 'in_at', 'out_at', 'form_d_on', 'created_at']], ['hotel_guest_papers', 'যে অতিথির কাগজ রাখা আছে', 'Guests whose papers are kept', ['guest_id', 'kind', 'created_at']]] as [$table, $bn, $en, $columns]) {
            $add(['key' => $table, 'bn' => $bn, 'en' => $en, 'table' => $table, 'module' => 'service.hotel', 'columns' => $columns, 'query' => DB::table($table)->where('business_id', $id)->orderBy('created_at')->orderBy('id')->select([...$columns, 'id'])]);
        }

        // M63.04 (batch 38): never the NID or its last four, nor the picture.
        $add(['key' => 'used_phone_papers', 'bn' => 'যে পুরোনো ফোনের বিক্রেতার কাগজ রাখা আছে', 'en' => 'Used phones with papers of the seller', 'table' => 'used_phone_papers', 'module' => 'commerce.phone_shop', 'columns' => $kept = ['used_phone_id', 'bought_on', 'told_at', 'created_at'],
            'query' => DB::table('used_phone_papers')->where('business_id', $id)->orderBy('created_at')->orderBy('id')->select([...$kept, 'id'])]);

        // M55.06 (batch 34): repairs and taxes of the houses, with the encrypted details in the owner's own copy; which cost belongs to which repair; pictures are not in the file.
        foreach ([['rent_repairs', 'মেরামত', 'Repairs', ['house_id', 'unit_id', 'kind', 'asked_on', 'state', 'done_on', 'payer', 'tenancy_id', 'data_enc', 'created_at'], 'id'], ['rent_repair_costs', 'কোন খরচ কোন মেরামতের', 'Which cost belongs to which repair', ['voucher_id', 'repair_id', 'created_at'], 'voucher_id'],
            ['rent_taxes', 'হোল্ডিং ট্যাক্স ও খাজনা', 'Holding tax and land tax', ['house_id', 'kind', 'year', 'data_enc', 'created_at'], 'id'], ['rent_tax_parts', 'ট্যাক্সের কিস্তি', 'Parts of the taxes', ['tax_id', 'no', 'due_on', 'voucher_id', 'data_enc', 'created_at'], 'id']] as [$table, $bn, $en, $columns, $key]) {
            $add(['key' => $table, 'bn' => $bn, 'en' => $en, 'table' => $table, 'module' => 'home.rent', 'columns' => $columns, 'query' => DB::table($table)->where('business_id', $id)->orderBy('created_at')->orderBy($key)->select([...$columns, $key.' as id'])]);
        }

        // M55.03, M55.04 (batch 34): bills to tenants and what is charged, with the encrypted lines in the owner's own copy; who agreed to SMS and got some.
        foreach ([['rent_charges', 'ভাড়ার সঙ্গে নেওয়া বিল', 'What is charged beside the rent', ['unit_id', 'kind', 'way', 'meter_id', 'split', 'from_month', 'until_month', 'data_enc', 'created_at']], ['rent_bills', 'ভাড়াটিয়ার বিল', 'Bills to tenants', ['tenancy_id', 'month', 'kind', 'voucher_id', 'due_on', 'undone_at', 'data_enc', 'created_at']],
            ['rent_sms_yes', 'SMS পেতে রাজি ভাড়াটিয়া', 'Tenants who agreed to SMS', ['party_id', 'agreed_on', 'created_at']], ['rent_messages', 'ভাড়াটিয়াকে পাঠানো SMS', 'SMS sent to tenants', ['party_id', 'kind', 'day', 'state', 'created_at']]] as [$table, $bn, $en, $columns]) {
            $add(['key' => $table, 'bn' => $bn, 'en' => $en, 'table' => $table, 'module' => 'home.rent', 'columns' => $columns, 'query' => DB::table($table)->where('business_id', $id)->orderBy('created_at')->orderBy('id')->select([...$columns, 'id'])]);
        }

        // M54.02, M54.03 (batch 33): days checked, meals of each member, what a meal counts, bazar turns.
        $add(['key' => 'mess_days', 'bn' => 'মিল দেখা হয়েছে যে দিনগুলোর', 'en' => 'Days whose meals are checked', 'table' => 'mess_days', 'module' => 'home.mess', 'drop' => ['checked_by']]);
        $add(['key' => 'mess_meals', 'bn' => 'প্রতিদিনের মিল', 'en' => 'Meals of each day', 'table' => 'mess_meals', 'module' => 'home.mess', 'drop' => ['written_by']]);
        $add(['key' => 'mess_day_counts', 'bn' => 'কোন বেলা কয় মিল', 'en' => 'What a meal counts', 'table' => 'mess_day_counts', 'module' => 'home.mess', 'drop' => ['created_by']]);
        $add(['key' => 'mess_turns', 'bn' => 'বাজারের পালা', 'en' => 'Bazar turns', 'table' => 'mess_turns', 'module' => 'home.mess', 'drop' => ['created_by', 'done_by', 'told_at']]);
        // M54.01, M54.06 (batch 33): who lives or lived in the mess, on which seat, and who ran it with the paper of each handover (encrypted, shown in the owner's own copy).
        $add(['key' => 'mess_members', 'bn' => 'মেসের সদস্য', 'en' => 'Members of the mess', 'table' => 'mess_members', 'module' => 'home.mess', 'columns' => ['id', 'party_id', 'joined_on', 'left_on', 'eats', 'usual', 'sms_ok', 'sms_ok_on', 'created_at']]);
        $add(['key' => 'mess_rooms', 'bn' => 'মেসের রুম', 'en' => 'Rooms of the mess', 'table' => 'mess_rooms', 'module' => 'home.mess', 'drop' => ['created_by']]);
        // M54.03, M54.05, M54.06 (batch 33): who did the shopping, the figures a month was closed with, and who got the account by SMS.
        $add(['key' => 'mess_costs', 'bn' => 'কে বাজার করেছেন', 'en' => 'Who did the shopping', 'table' => 'mess_costs', 'module' => 'home.mess', 'columns' => ['voucher_id', 'member_id', 'created_at'],
            'query' => DB::table('mess_costs')->where('business_id', $id)->orderBy('created_at')->orderBy('voucher_id')->select(['voucher_id', 'member_id', 'created_at', 'voucher_id as id'])]);
        $add(['key' => 'mess_months', 'bn' => 'মেসের শেষ করা মাস', 'en' => 'Closed months of the mess', 'table' => 'mess_months', 'module' => 'home.mess', 'drop' => ['closed_by', 'opened_by']]);
        $add(['key' => 'mess_messages', 'bn' => 'SMS-এ পাঠানো মেসের হিসাব', 'en' => 'Accounts of the mess sent by SMS', 'table' => 'mess_messages', 'module' => 'home.mess', 'drop' => ['created_by', 'sms_message_id']]);
        $add(['key' => 'mess_seats', 'bn' => 'মেসের সিট', 'en' => 'Seats of the mess', 'table' => 'mess_seats', 'module' => 'home.mess']);
        $add(['key' => 'mess_seat_rents', 'bn' => 'কোন মাস থেকে সিটের ভাড়া কত', 'en' => 'Rent of a seat from which month', 'table' => 'mess_seat_rents', 'module' => 'home.mess']); // batch 51
        $add(['key' => 'mess_stays', 'bn' => 'কে কোন সিটে, কবে থেকে কবে', 'en' => 'Who had which seat', 'table' => 'mess_stays', 'module' => 'home.mess', 'drop' => ['created_by']]);
        $add(['key' => 'mess_managers', 'bn' => 'মেসের ম্যানেজার বদল', 'en' => 'Changes of manager of the mess', 'table' => 'mess_managers', 'module' => 'home.mess', 'columns' => ['member_id', 'from_member_id', 'from_on', 'until_on', 'accepted_at', 'data_enc', 'created_at'],
            'query' => DB::table('mess_managers')->where('business_id', $id)->orderBy('from_on')->orderBy('id')->select(['member_id', 'from_member_id', 'from_on', 'until_on', 'accepted_at', 'data_enc', 'created_at', 'id'])]);

        // M52.06 (batch 32): what the person wrote for the income tax return, year by year.
        // M52.03 (batch 32): savings of a home, with their encrypted details for the owner's own copy; the money stands in the set of vouchers.
        $add(['key' => 'home_savings', 'bn' => 'সঞ্চয় ও লক্ষ্য', 'en' => 'Savings and goals', 'table' => 'home_savings', 'module' => 'home.personal', 'columns' => ['kind', 'from_on', 'until_on', 'pay_freq', 'pay_from', 'data_enc', 'created_at', 'updated_at'],
            'query' => DB::table('home_savings')->where('business_id', $id)->orderBy('from_on')->orderBy('id')->select(['kind', 'from_on', 'until_on', 'pay_freq', 'pay_from', 'data_enc', 'created_at', 'updated_at', 'id'])]);
        $add(['key' => 'home_tax_sheets', 'bn' => 'আয়কর রিটার্নের তালিকা', 'en' => 'Lists for the income tax return', 'table' => 'home_tax_sheets', 'module' => 'home.personal', 'columns' => ['year_start', 'data_enc', 'created_at', 'updated_at'],
            'query' => DB::table('home_tax_sheets')->where('business_id', $id)->orderBy('year_start')->select(['year_start', 'data_enc', 'created_at', 'updated_at', 'id'])]);

        // M20.03 (batch 17): what everybody reads; a hidden one without its words, and never whose account it is.
        $add(['key' => 'shop_reviews', 'bn' => 'ক্রেতাদের রিভিউ', 'en' => 'Reviews by buyers', 'table' => 'shop_reviews', 'module' => 'commerce.seller',
            'columns' => ['id', 'seller_order_id', 'seller_order_line_id', 'online_listing_id', 'shown_name', 'district', 'stars', 'words', 'written_at', 'changed_at', 'answer', 'answered_at', 'report_state', 'report_reason', 'report_note', 'reported_at', 'hidden_at', 'hidden_reason', 'decision_note'],
            'query' => DB::table('shop_reviews')->where('business_id', $id)->orderBy('written_at')->orderBy('id')->select('*')->selectRaw('case when hidden_at is null then body end as words')]);

        // M35.04 (batch 23): what people wrote from QR pages, never who they are: no account, no network, no link.
        $add(['key' => 'qr_messages', 'bn' => 'QR থেকে আসা বার্তা', 'en' => 'Messages from QR pages', 'table' => 'qr_messages', 'module' => 'core.qr',
            'columns' => ['number', 'subject_name', 'topic', 'happened_on', 'mobile_last4', 'state', 'created_at', 'closed_at'],
            'query' => DB::table('qr_messages')->where('business_id', $id)->orderBy('created_at')->orderBy('id')]);
        $add(['key' => 'qr_message_lines', 'bn' => 'QR বার্তায় যা লেখা হয়েছে', 'en' => 'Words of messages from QR pages', 'table' => 'qr_message_lines', 'module' => 'core.qr',
            'columns' => ['number', 'line_no', 'side', 'body', 'created_at'],
            'query' => DB::table('qr_message_lines as l')->join('qr_messages as m', 'm.id', '=', 'l.qr_message_id')->where('l.business_id', $id)->orderBy('m.created_at')->orderBy('l.qr_message_id')->orderBy('l.line_no')->select('l.*', 'm.number')]);

        // M38.06 (batch 24): which drivers were let see the own account, and what they wrote about it; never which account that was.
        $add(['key' => 'driver_views', 'bn' => 'চালকের নিজের হিসাব দেখা', 'en' => 'Drivers who see the own account', 'table' => 'driver_views', 'module' => 'transport.collection',
            'columns' => ['driver', 'created_at', 'told_at', 'closed_at', 'closed_why'],
            'query' => DB::table('driver_views as d')->join('parties as p', 'p.id', '=', 'd.party_id')->where('d.business_id', $id)->orderBy('d.created_at')->orderBy('d.id')->select(['p.name as driver', 'd.created_at', 'd.told_at', 'd.closed_at', 'd.closed_why'])]);
        $add(['key' => 'driver_notes', 'bn' => 'চালক লিখেছেন হিসাব মেলে না', 'en' => 'Notes of drivers about their account', 'table' => 'driver_notes', 'module' => 'transport.collection',
            'columns' => ['driver', 'day', 'body', 'state', 'answer', 'created_at', 'answered_at', 'closed_at'],
            'query' => DB::table('driver_notes as d')->join('driver_views as v', 'v.id', '=', 'd.driver_view_id')->join('parties as p', 'p.id', '=', 'v.party_id')->where('d.business_id', $id)->orderBy('d.created_at')->orderBy('d.id')->select(['p.name as driver', 'd.day', 'd.body', 'd.state', 'd.answer', 'd.created_at', 'd.answered_at', 'd.closed_at'])]);

        // M27.03: "something is wrong here", told about an entry of the farm knowledge.
        $add(['key' => 'farm_knowledge_reports', 'bn' => 'রোগ ও পোকার তথ্যে জানানো ভুল', 'en' => 'Mistakes told in the farm knowledge', 'table' => 'farm_knowledge_reports', 'module' => 'agri.advice',
            'columns' => ['entry', 'text', 'state', 'created_at', 'done_at'],
            'query' => DB::table('farm_knowledge_reports as r')->join('farm_knowledge_entries as e', 'e.id', '=', 'r.entry_id')->where('r.business_id', $id)->orderBy('r.created_at')->orderBy('r.id')->select(['e.name_bn as entry', 'r.text', 'r.state', 'r.created_at', 'r.done_at'])]);
        // M27.01, M27.04 (batch 25): pictures of crops (what was asked and found, never the picture) and questions to the farm expert; never who the expert is or what experts wrote among themselves.
        $add(['key' => 'crop_photos', 'bn' => 'ফসলের ছবি দেখে ধারণা', 'en' => 'First ideas from pictures of crops', 'table' => 'crop_photos', 'module' => 'agri.advice',
            'columns' => ['crop', 'plant_part', 'began_days', 'words', 'state', 'guesses', 'outcome', 'matched_key', 'created_at'],
            'query' => DB::table('crop_photos as p')->join('crops as c', 'c.id', '=', 'p.crop_id')->where('p.business_id', $id)->orderBy('p.created_at')->orderBy('p.id')->select(['c.name_bn as crop', 'p.plant_part', 'p.began_days', 'p.words', 'p.state', 'p.guesses', 'p.outcome', 'p.matched_key', 'p.created_at'])]);
        $add(['key' => 'farm_cases', 'bn' => 'বিশেষজ্ঞের কাছে প্রশ্ন', 'en' => 'Questions to the farm expert', 'table' => 'farm_cases', 'module' => 'agri.advice',
            'columns' => ['number', 'crop', 'plant_part', 'began_days', 'area_dec', 'district', 'upazila', 'tried', 'state', 'sent_at', 'answered_at', 'closed_at', 'helped', 'outcome'],
            'query' => DB::table('farm_cases as f')->join('crops as c', 'c.id', '=', 'f.crop_id')->where('f.business_id', $id)->orderBy('f.sent_at')->orderBy('f.id')->select('f.*', 'c.name_bn as crop')]);
        $add(['key' => 'farm_case_messages', 'bn' => 'বিশেষজ্ঞের সাথে যা লেখা হয়েছে', 'en' => 'Messages with the farm expert', 'table' => 'farm_case_messages', 'module' => 'agri.advice',
            'columns' => ['number', 'no', 'side', 'kind', 'body', 'created_at'],
            'query' => DB::table('farm_case_messages as m')->join('farm_cases as f', 'f.id', '=', 'm.farm_case_id')->where('f.business_id', $id)->where('m.kind', '!=', 'note')->orderBy('f.sent_at')->orderBy('f.id')->orderBy('m.no')->select(['f.number', 'm.no', 'm.side', 'm.kind', 'm.body', 'm.created_at'])]);

        // M81.02, M81.03 (batch 22): the business as a provider of services: its page, prices, labour and parts, areas and days off.
        $of = fn (string $table) => DB::table($table.' as t')->join('service_providers as p', 'p.id', '=', 't.service_provider_id')->where('p.business_id', $id);
        $add(['key' => 'service_providers', 'bn' => 'সেবাদাতার পাতা', 'en' => 'Provider page', 'table' => 'service_providers', 'module' => 'commerce.service', 'money' => ['visit_paisa'],
            'columns' => ['number', 'state', 'resting', 'name', 'kind', 'experience_years', 'about', 'district', 'upazila', 'visit_paisa', 'at_once', 'week', 'photo_public', 'grace_until', 'terms_version', 'terms_at', 'applied_at', 'decided_at', 'reason', 'created_at']]);
        $add(['key' => 'service_prices', 'bn' => 'আমার সেবার দাম', 'en' => 'Prices of my services', 'table' => 'service_prices', 'module' => 'commerce.service', 'money' => ['price_paisa', 'visit_paisa'],
            'columns' => ['service', 'option', 'price_paisa', 'visit_paisa', 'is_on', 'note', 'updated_at'],
            'query' => $of('service_offers')->join('service_items as i', 'i.id', '=', 't.service_item_id')->leftJoin('service_prices as pr', 'pr.service_offer_id', '=', 't.id')->leftJoin('service_options as o', 'o.id', '=', 'pr.service_option_id')->orderBy('i.name_en')->orderBy('t.id')->orderBy('pr.id')
                ->select(['i.name_bn as service', 'o.name_bn as option', 'pr.price_paisa', 't.visit_paisa', 't.is_on', 't.note', 't.updated_at'])]);
        $add(['key' => 'service_rates', 'bn' => 'মজুরি ও যন্ত্রাংশের দাম', 'en' => 'Prices of labour and parts', 'table' => 'service_rates', 'module' => 'commerce.service', 'money' => ['price_paisa'],
            'columns' => ['kind', 'name', 'unit', 'price_paisa', 'updated_at'], 'query' => $of('service_rates')->orderBy('t.kind')->orderBy('t.position')->orderBy('t.id')->select('t.*')]);
        $add(['key' => 'service_provider_areas', 'bn' => 'সেবার এলাকা', 'en' => 'Areas of my services', 'table' => 'service_provider_areas', 'module' => 'commerce.service',
            'columns' => ['district', 'upazila', 'created_at'], 'query' => $of('service_provider_areas')->orderBy('t.district')->orderBy('t.id')->select('t.*')]);
        $add(['key' => 'service_days_off', 'bn' => 'সেবার ছুটির দিন', 'en' => 'Days off of my services', 'table' => 'service_days_off', 'module' => 'commerce.service',
            'columns' => ['day', 'slots', 'note', 'created_at'], 'query' => $of('service_days_off')->orderBy('t.day')->orderBy('t.id')->select('t.*')]);
        // M81.10 (batch 23): which papers were sent and what came of them, without number and picture; the skill for each kind of service.
        $add(['key' => 'service_provider_papers', 'bn' => 'সেবাদাতার কাগজ', 'en' => 'Papers of the provider', 'table' => 'service_provider_papers', 'module' => 'commerce.service',
            'columns' => ['kind', 'state', 'issued_on', 'sent_at', 'decided_at', 'reason', 'note'], 'query' => $of('service_provider_papers')->orderBy('t.sent_at')->orderBy('t.id')->select('t.*')]);
        $add(['key' => 'service_provider_skills', 'bn' => 'দক্ষতা যাচাই', 'en' => 'Skill checks', 'table' => 'service_provider_skills', 'module' => 'commerce.service',
            'columns' => ['service', 'state', 'how', 'note', 'checked_at'], 'query' => $of('service_provider_skills')->join('service_categories as c', 'c.id', '=', 't.service_category_id')->orderBy('c.name_en')->orderBy('t.id')->select(['c.name_bn as service', 't.state', 't.how', 't.note', 't.checked_at'])]);

        // M81.05 (batch 22): the bookings this business was asked for, at which price and what came of them; nothing of the buyer.
        $add(['key' => 'service_booking_asks', 'bn' => 'সেবার বুকিং', 'en' => 'Service bookings', 'table' => 'service_booking_asks', 'module' => 'commerce.service', 'money' => ['unit_paisa', 'visit_paisa', 'estimate_paisa'],
            'columns' => ['number', 'service', 'option', 'quantity', 'day', 'slot', 'district', 'upazila', 'unit_paisa', 'visit_paisa', 'estimate_paisa', 'result', 'reason', 'asked_at', 'answered_at'],
            'query' => DB::table('service_booking_asks as a')->join('service_bookings as b', 'b.id', '=', 'a.service_booking_id')->where('a.business_id', $id)->orderBy('a.asked_at')->orderBy('a.id')
                ->select(['b.number', 'b.quantity', 'a.day', 'a.slot', 'b.district', 'b.upazila', 'a.unit_paisa', 'a.visit_paisa', 'a.estimate_paisa', 'a.result', 'a.reason', 'a.asked_at', 'a.answered_at'])->selectRaw("b.service_name->>'bn' as service, b.option_name->>'bn' as option")]);
        // M81.07 (batch 23): the prices this business sent after a look, line by line; what the buyer wrote back stays on the page of the booking.
        $add(['key' => 'service_quotes', 'bn' => 'পাঠানো কাজের দাম', 'en' => 'Prices of work sent', 'table' => 'service_quote_lines', 'module' => 'commerce.service', 'money' => ['unit_paisa', 'amount_paisa', 'total_paisa'],
            'columns' => ['number', 'no', 'state', 'kind', 'name', 'qty', 'unit', 'unit_paisa', 'amount_paisa', 'total_paisa', 'note', 'sent_at', 'answered_at'],
            'query' => DB::table('service_quote_lines as l')->join('service_quotes as q', 'q.id', '=', 'l.service_quote_id')->join('service_bookings as b', 'b.id', '=', 'q.service_booking_id')->where('b.business_id', $id)->orderBy('q.sent_at')->orderBy('q.id')->orderBy('l.position')
                ->select(['b.number', 'q.no', 'q.state', 'l.kind', 'l.name', 'l.qty', 'l.unit', 'l.unit_paisa', 'l.amount_paisa', 'q.total_paisa', 'q.note', 'q.sent_at', 'q.answered_at'])]);
        // M81.08 (batch 23): other times that were asked for these bookings, and what came of it; nothing of the buyer.
        $add(['key' => 'service_moves', 'bn' => 'সেবার বুকিংয়ের সময় বদল', 'en' => 'Changed times of service bookings', 'table' => 'service_moves', 'module' => 'commerce.service',
            'columns' => ['number', 'side', 'state', 'from_day', 'from_slot', 'to_day', 'to_slot', 'reason', 'asked_at', 'answered_at'],
            'query' => DB::table('service_moves as m')->join('service_bookings as b', 'b.id', '=', 'm.service_booking_id')->where('m.business_id', $id)->orderBy('m.asked_at')->orderBy('m.id')
                ->select(['b.number', 'm.side', 'm.state', 'm.from_day', 'm.from_slot', 'm.to_day', 'm.to_slot', 'm.reason', 'm.asked_at', 'm.answered_at'])]);

        // M81.16 (batch 48): packages for yearly contracts, the contracts made with them, and the money written down; nothing of the buyer.
        $add(['key' => 'service_plans', 'bn' => 'বার্ষিক চুক্তির প্যাকেজ', 'en' => 'Packages for yearly contracts', 'table' => 'service_plans', 'module' => 'commerce.service', 'money' => ['price_paisa', 'tier_paisa'],
            'columns' => ['name', 'state', 'work', 'not_included', 'months', 'visits', 'price_paisa', 'tier_from', 'tier_paisa', 'pay_parts', 'callouts', 'created_at'], 'query' => DB::table('service_plans')->where('business_id', $id)->orderBy('created_at')->orderBy('id')]);
        $add(['key' => 'service_contracts', 'bn' => 'বার্ষিক চুক্তি', 'en' => 'Yearly contracts', 'table' => 'service_contracts', 'module' => 'commerce.service', 'money' => ['unit_paisa', 'price_paisa', 'back_paisa'],
            'columns' => ['number', 'state', 'units_count', 'unit_paisa', 'price_paisa', 'district', 'upazila', 'starts_on', 'ends_on', 'closed_at', 'closed_by', 'close_reason', 'back_paisa', 'settled_at', 'created_at'], 'query' => DB::table('service_contracts')->where('business_id', $id)->orderBy('created_at')->orderBy('id')]);
        $add(['key' => 'service_contract_payments', 'bn' => 'বার্ষিক চুক্তির টাকা', 'en' => 'Money for yearly contracts', 'table' => 'service_contract_payments', 'module' => 'commerce.service', 'money' => ['amount_paisa'],
            'columns' => ['number', 'no', 'amount_paisa', 'method', 'taken_on', 'note', 'undone_at', 'undone_why'], 'query' => DB::table('service_contract_payments as p')->join('service_contracts as c', 'c.id', '=', 'p.service_contract_id')->where('c.business_id', $id)->orderBy('p.created_at')->orderBy('p.id')
                ->select(['c.number', 'p.no', 'p.amount_paisa', 'p.method', 'p.taken_on', 'p.note', 'p.undone_at', 'p.undone_why'])]);

        // M81.09 (batch 23): bills of the jobs, their lines and the money taken; nothing of the buyer.
        $bills = fn () => DB::table('service_bills as t')->join('service_bookings as b', 'b.id', '=', 't.service_booking_id')->where('t.business_id', $id);
        $add(['key' => 'service_bills', 'bn' => 'সেবার বিল', 'en' => 'Bills of services', 'table' => 'service_bills', 'module' => 'commerce.service',
            'money' => $paisa = ['labour_paisa', 'parts_paisa', 'visit_paisa', 'cancel_paisa', 'less_paisa', 'service_fee_paisa', 'total_paisa', 'paid_paisa', 'let_off_paisa', 'commission_paisa', 'vat_paisa', 'job_fee_paisa'],
            'columns' => ['number', 'booking', 'kind', 'state', ...$paisa, 'commission_bp', 'issued_at', 'paid_at', 'let_off_at', 'let_off_why'],
            'query' => $bills()->orderBy('t.issued_at')->orderBy('t.id')->select(['t.*', 'b.number as booking'])]);
        $add(['key' => 'service_bill_lines', 'bn' => 'সেবার বিলের লাইন', 'en' => 'Lines of service bills', 'table' => 'service_bill_lines', 'module' => 'commerce.service', 'money' => ['unit_paisa', 'amount_paisa'],
            'columns' => ['number', 'kind', 'name_bn', 'unit', 'qty', 'unit_paisa', 'amount_paisa'],
            'query' => $bills()->join('service_bill_lines as l', 'l.service_bill_id', '=', 't.id')->orderBy('t.issued_at')->orderBy('t.id')->orderBy('l.position')->select(['t.number', 'l.kind', 'l.name_bn', 'l.unit', 'l.qty', 'l.unit_paisa', 'l.amount_paisa'])]);
        $add(['key' => 'service_bill_payments', 'bn' => 'সেবার বিলে নেওয়া টাকা', 'en' => 'Money taken for service bills', 'table' => 'service_bill_payments', 'module' => 'commerce.service', 'money' => ['amount_paisa'],
            'columns' => ['number', 'method', 'amount_paisa', 'reference', 'taken_at', 'undone_at', 'undone_why'],
            'query' => $bills()->join('service_bill_payments as p', 'p.service_bill_id', '=', 't.id')->orderBy('p.taken_at')->orderBy('p.id')->select(['t.number', 'p.method', 'p.amount_paisa', 'p.reference', 'p.taken_at', 'p.undone_at', 'p.undone_why'])]);
        $add(['key' => 'service_month_fees', 'bn' => 'সেবাদাতার মাসের ফি', 'en' => 'Monthly fees of the provider', 'table' => 'service_month_fees', 'module' => 'commerce.service', 'money' => ['amount_paisa'], 'columns' => ['month', 'amount_paisa', 'created_at'],
            'query' => DB::table('service_month_fees')->where('business_id', $id)->orderBy('month')->orderBy('id')]);

        // M81.12 (batch 24): open ratings of buyers and those this business gave, what was counted against it, and what came of it.
        $rated = fn (string $table) => DB::table($table.' as t')->join('service_bookings as b', 'b.id', '=', 't.service_booking_id')->where('t.business_id', $id);
        $add(['key' => 'service_ratings', 'bn' => 'সেবার মতামত', 'en' => 'Service ratings', 'table' => 'service_ratings', 'module' => 'commerce.service', 'columns' => ['number', 'side', 'stars', 'words', 'body', 'written_at', 'answer', 'answered_at', 'hidden_reason'],
            'query' => $rated('service_ratings')->where(fn ($q) => $q->where('t.side', 'provider')->orWhereNotNull('t.opened_at'))->orderBy('t.written_at')->orderBy('t.id')->select(['b.number', 't.side', 't.stars', 't.words', 't.body', 't.written_at', 't.answer', 't.answered_at', 't.hidden_reason'])]);
        $add(['key' => 'service_marks', 'bn' => 'বাতিল ও না যাওয়া', 'en' => 'Called off and not gone', 'table' => 'service_marks', 'module' => 'commerce.service', 'columns' => ['number', 'kind', 'weight', 'state', 'objection', 'decision_note', 'created_at'],
            'query' => $rated('service_marks')->where('t.side', 'provider')->orderBy('t.created_at')->orderBy('t.id')->select(['b.number', 't.kind', 't.weight', 't.state', 't.objection', 't.decision_note', 't.created_at'])]);
        $add(['key' => 'service_standing_steps', 'bn' => 'সতর্কবার্তা, প্রশিক্ষণ ও বিরতি', 'en' => 'Warnings, training and pauses', 'table' => 'service_standing_steps', 'module' => 'commerce.service', 'columns' => ['kind', 'why', 'note', 'begun_at', 'until', 'ended_at', 'end_note'],
            'query' => DB::table('service_standing_steps')->where('business_id', $id)->orderBy('begun_at')->orderBy('id')->select(['kind', 'why', 'note', 'begun_at', 'until', 'ended_at', 'end_note'])]);
        // M81.15 (batch 23): complaints about services, of buyers and by this business; nothing of the buyer but the number of the booking.
        $add(['key' => 'service_complaints', 'bn' => 'সেবা নিয়ে অভিযোগ', 'en' => 'Complaints about services', 'table' => 'complaints', 'module' => 'commerce.service',
            'columns' => ['number', 'booking', 'by_side', 'kind', 'state', 'opened_at', 'due_by', 'closed_at', 'closed_by', 'result', 'result_note'],
            'query' => DB::table('complaints as c')->join('service_bookings as b', 'b.id', '=', 'c.service_booking_id')->where('c.business_id', $id)->orderBy('c.opened_at')->orderBy('c.id')->select('c.*', 'b.number as booking')]);

        // M81.13 (batch 24): buyers who asked to come again, lists of goods with this business, and compensation decided; of the buyer only the number of the booking and what is wrong.
        $add(['key' => 'service_warranty_claims', 'bn' => 'ওয়ারেন্টিতে আবার ডাকা', 'en' => 'Calls under the warranty', 'table' => 'service_warranty_claims', 'module' => 'commerce.service',
            'columns' => ['number', 'no', 'state', 'words', 'reason', 'reason_words', 'asked_at', 'answered_at', 'visit'],
            'query' => DB::table('service_warranty_claims as w')->join('service_bookings as b', 'b.id', '=', 'w.service_booking_id')->leftJoin('service_bookings as v', 'v.id', '=', 'w.visit_booking_id')->where('w.business_id', $id)->orderBy('w.asked_at')->orderBy('w.id')
                ->select(['b.number', 'w.no', 'w.state', 'w.words', 'w.reason', 'w.reason_words', 'w.asked_at', 'w.answered_at', 'v.number as visit'])]);
        $add(['key' => 'service_goods', 'bn' => 'সেবার জিনিসের তালিকা', 'en' => 'Lists of goods of services', 'table' => 'service_goods_lines', 'module' => 'commerce.service', 'money' => ['value_paisa'],
            'columns' => ['number', 'list_state', 'agreed_at', 'provider_person', 'name', 'quantity', 'state', 'note', 'value_paisa', 'result', 'result_note'],
            'query' => DB::table('service_goods_lines as g')->join('service_goods_lists as l', 'l.id', '=', 'g.service_goods_list_id')->join('service_bookings as b', 'b.id', '=', 'l.service_booking_id')->where('l.business_id', $id)->orderBy('l.created_at')->orderBy('l.id')->orderBy('g.position')
                ->select(['b.number', 'l.state as list_state', 'l.agreed_at', 'l.provider_person', 'g.name', 'g.quantity', 'g.state', 'g.note', 'g.value_paisa', 'g.result', 'g.result_note'])]);
        $add(['key' => 'service_compensations', 'bn' => 'সেবার ক্ষতিপূরণ', 'en' => 'Compensation for services', 'table' => 'service_compensations', 'module' => 'commerce.service', 'money' => ['amount_paisa'],
            'columns' => ['number', 'amount_paisa', 'reason', 'state', 'decided_at', 'paid_from', 'paid_at', 'cancelled_at', 'cancel_why'],
            'query' => DB::table('service_compensations as c')->join('service_bookings as b', 'b.id', '=', 'c.service_booking_id')->where('c.business_id', $id)->orderBy('c.decided_at')->orderBy('c.id')
                ->select(['b.number', 'c.amount_paisa', 'c.reason', 'c.state', 'c.decided_at', 'c.paid_from', 'c.paid_at', 'c.cancelled_at', 'c.cancel_why'])]);

        // M81.11 (batch 23): the job cards of those bookings; the money of each stands in the vouchers and the ledger.
        $add(['key' => 'service_job_books', 'bn' => 'কাজের কার্ড', 'en' => 'Job cards', 'table' => 'service_job_books', 'module' => 'commerce.service', 'columns' => ['code', 'title', 'number', 'state', 'starts_on', 'ends_on', 'created_at'],
            'query' => DB::table('service_job_books as j')->join('service_bookings as b', 'b.id', '=', 'j.service_booking_id')->join('operations as o', 'o.id', '=', 'j.operation_id')->where('j.business_id', $id)->orderBy('j.created_at')->orderBy('j.id')
                ->select(['o.code', 'o.title', 'b.number', 'j.state', 'o.starts_on', 'o.ends_on', 'j.created_at'])]);

        foreach ((array) ExportSettings::get('extra_tables') as $table => $module) {
            if (Schema::hasTable((string) $table) && Schema::hasColumn((string) $table, 'business_id')) {
                // Batch 28 (M45.03): a contractor keeps its wages in the tables of the farm's labour, whose module is off there.
                $module = str_starts_with((string) $table, 'labour_') && ! ModuleSwitch::on($b, (string) $module) && ModuleSwitch::on($b, 'service.contractor') ? 'service.contractor' : $module;
                $add(['key' => (string) $table, 'bn' => (string) $table, 'en' => (string) $table, 'table' => (string) $table, 'module' => $module]);
            }
        }

        return ['sets' => $sets, 'excluded' => array_values(array_unique($excluded))];
    }

    /** @return list<array<string, mixed>> */
    public static function personal(User $u): array
    {
        $id = (string) $u->getKey();
        $now = CarbonImmutable::now();
        $sets = [];

        $add = function (array $set) use (&$sets) {
            if (! Schema::hasTable($set['table'])) {
                return;
            }

            $set['columns'] ??= Schema::getColumnListing($set['table']);
            $set['money'] ??= [];
            $set['drop'] ??= [];
            $set['module'] = null;
            $sets[] = $set;
        };

        $add(['key' => 'profile', 'bn' => 'প্রোফাইল', 'en' => 'Profile', 'table' => 'users',
            'drop' => ['added_by', 'ui_theme', 'ui_color', 'must_change_password'],
            'query' => DB::table('users')->where('id', $id)->orderBy('id')]);
        $add(['key' => 'addresses', 'bn' => 'সেভ করা ঠিকানা', 'en' => 'Saved addresses', 'table' => 'user_addresses',
            'query' => DB::table('user_addresses')->where('user_id', $id)->orderBy('created_at')->orderBy('id')]);
        $add(['key' => 'shop_orders', 'bn' => 'আমার অনলাইন অর্ডার', 'en' => 'My online orders', 'table' => 'shop_orders', 'drop' => ['client_key'],
            'query' => DB::table('shop_orders')->where('buyer_user_id', $id)->orderBy('placed_at')->orderBy('id')]);
        $add(['key' => 'online_payments', 'bn' => 'আমার অনলাইন পেমেন্ট', 'en' => 'My online payments', 'table' => 'online_payments', 'drop' => ['parts', 'pay_url', 'decided_by', 'decision_note'],
            'query' => DB::table('online_payments')->where('user_id', $id)->orderBy('created_at')->orderBy('id')]);
        $add(['key' => 'listing_viewings', 'bn' => 'আমার দেখতে যাওয়া', 'en' => 'My visits to see vehicles', 'table' => 'listing_viewings', 'drop' => ['view_key'],
            'query' => DB::table('listing_viewings')->where('user_id', $id)->orderBy('created_at')->orderBy('id')]);
        $add(['key' => 'qr_consents', 'bn' => 'খামারের নাম দেখানোর অনুমতি', 'en' => 'My agreements to show a farm\'s name', 'table' => 'qr_consents',
            'query' => DB::table('qr_consents')->where('given_by', $id)->orderBy('given_at')->orderBy('id')]);
        // M35.04 (batch 23): what I wrote to owners from QR pages while signed in. The link is not kept, so it is not here.
        $add(['key' => 'qr_messages', 'bn' => 'QR পাতা থেকে যা লিখেছি', 'en' => 'What I wrote from QR pages', 'table' => 'qr_message_lines',
            'columns' => ['number', 'subject_name', 'topic', 'body', 'created_at'],
            'query' => DB::table('qr_message_lines as l')->join('qr_messages as m', 'm.id', '=', 'l.qr_message_id')->where('m.user_id', $id)->where('l.side', 'sender')->orderBy('l.created_at')->orderBy('l.id')->select('l.*', 'm.number', 'm.subject_name', 'm.topic')]);
        $add(['key' => 'complaints', 'bn' => 'আমার অভিযোগ', 'en' => 'My complaints', 'table' => 'complaints',
            'query' => DB::table('complaints')->where('user_id', $id)->whereNotExists(fn ($q) => $q->from('service_bookings as b')->whereColumn('b.id', 'complaints.service_booking_id')->whereNotNull('b.service_office_id'))->orderBy('opened_at')->orderBy('id')]);
        $add(['key' => 'complaint_messages', 'bn' => 'অভিযোগে যা লিখেছি', 'en' => 'What I wrote in complaints', 'table' => 'complaint_messages',
            'query' => DB::table('complaint_messages')->where('user_id', $id)->where('side', 'buyer')->orderBy('created_at')->orderBy('id')]);
        $add(['key' => 'disputes', 'bn' => 'আমার বিরোধ', 'en' => 'My disputes', 'table' => 'disputes',
            'drop' => ['decided_by', 'first_decided_by', 'voucher_id'],
            'query' => DB::table('disputes')->where('user_id', $id)->orderBy('opened_at')->orderBy('id')]);
        $add(['key' => 'dispute_messages', 'bn' => 'বিরোধে যা লিখেছি', 'en' => 'What I wrote in disputes', 'table' => 'dispute_messages',
            'query' => DB::table('dispute_messages')->where('user_id', $id)->where('side', 'buyer')->orderBy('created_at')->orderBy('id')]);
        // M80 (batch 19): my ads and drafts, and which pictures they have; the files themselves are on the page of the ad.
        $add(['key' => 'ads', 'bn' => 'আমার বিজ্ঞাপন', 'en' => 'My ads', 'table' => 'ads',
            'columns' => ['number', 'state', 'title', 'description', 'condition', 'price_paisa', 'price_type', 'negotiable', 'exchange', 'brand_name', 'model_name', 'details', 'district', 'upazila', 'union_name', 'area', 'contact_name', 'contact_mobile', 'contact_mode', 'whatsapp', 'rules_version', 'rules_agreed_at', 'submitted_at', 'closed_at', 'sold_at', 'sold_paisa', 'admin_reason', 'created_at'],
            'money' => ['price_paisa', 'sold_paisa'], 'query' => DB::table('ads')->where('user_id', $id)->orderBy('created_at')->orderBy('id')]);
        $add(['key' => 'ad_photos', 'bn' => 'আমার বিজ্ঞাপনের ছবি', 'en' => 'Pictures of my ads', 'table' => 'ad_photos', 'columns' => ['ad_id', 'sort', 'width', 'height', 'created_at'],
            'query' => DB::table('ad_photos')->whereIn('ad_id', DB::table('ads')->where('user_id', $id)->select('id'))->orderBy('ad_id')->orderBy('sort')->orderBy('id')]);
        // M80.17 (batch 48).
        $add(['key' => 'ad_ai_drafts', 'bn' => 'বিজ্ঞাপনে AI যা লিখেছে', 'en' => 'What AI wrote for my ads', 'table' => 'ad_ai_drafts', 'columns' => ['ad_id', 'kind', 'state', 'words', 'proposed', 'kept', 'created_at'],
            'query' => DB::table('ad_ai_drafts')->where('user_id', $id)->orderBy('created_at')->orderBy('id')]);
        // M80.13 (batch 22): when I asked for the verified mark and what came of it; of the NID only the last four digits.
        $add(['key' => 'identity_checks', 'bn' => 'আমার পরিচয় যাচাই', 'en' => 'My identity checks', 'table' => 'identity_checks', 'columns' => ['number', 'state', 'nid_last4', 'agreed_at', 'sent_at', 'decided_at', 'reason', 'note', 'ended_at', 'purge_on'],
            'query' => DB::table('identity_checks')->where('user_id', $id)->orderBy('sent_at')->orderBy('id')]);
        // Batch 20: what I wrote from the contact page and the service pages while signed in.
        $add(['key' => 'site_messages', 'bn' => 'ওয়েবসাইট থেকে আমার মেসেজ', 'en' => 'What I sent from the website', 'table' => 'site_messages', 'columns' => ['number', 'kind', 'state', 'name', 'mobile', 'subject', 'body', 'details', 'created_at', 'closed_at'],
            'query' => DB::table('site_messages')->where('user_id', $id)->orderBy('created_at')->orderBy('id')]);
        // M81.16 (batch 48): my yearly contracts, what they are for, their visits and what I paid.
        // Not those of an office: they go on to somebody else of it, and hold what others wrote (here and in the sets of bookings below).
        $contracts = fn () => DB::table('service_contracts')->where('user_id', $id)->whereNull('service_office_id')->select('id');
        $add(['key' => 'service_contracts', 'bn' => 'আমার বার্ষিক চুক্তি', 'en' => 'My yearly contracts', 'table' => 'service_contracts', 'money' => ['unit_paisa', 'price_paisa', 'back_paisa'],
            'columns' => ['number', 'state', 'provider_name', 'terms', 'units_count', 'unit_paisa', 'price_paisa', 'district', 'upazila', 'address', 'wish_month', 'words', 'starts_on', 'ends_on', 'closed_at', 'closed_by', 'close_reason', 'back_paisa', 'settled_at', 'created_at'], 'query' => DB::table('service_contracts')->where('user_id', $id)->whereNull('service_office_id')->orderBy('created_at')->orderBy('id')]);
        $add(['key' => 'service_contract_units', 'bn' => 'চুক্তিতে যা যা আছে', 'en' => 'What my contracts are for', 'table' => 'service_contract_units', 'query' => DB::table('service_contract_units')->whereIn('service_contract_id', $contracts())->orderBy('service_contract_id')->orderBy('sort')]);
        $add(['key' => 'service_contract_visits', 'bn' => 'চুক্তির ভিজিট', 'en' => 'Visits of my contracts', 'table' => 'service_contract_visits', 'drop' => ['voucher_id', 'worth_paisa', 'told_at'], 'query' => DB::table('service_contract_visits')->whereIn('service_contract_id', $contracts())->orderBy('service_contract_id')->orderBy('due_month')->orderBy('id')]);
        $add(['key' => 'service_contract_payments', 'bn' => 'চুক্তির জন্য দেওয়া টাকা', 'en' => 'What I paid for contracts', 'table' => 'service_contract_payments', 'money' => ['amount_paisa'], 'columns' => ['service_contract_id', 'no', 'amount_paisa', 'method', 'taken_on', 'undone_at', 'undone_why', 'created_at'],
            'query' => DB::table('service_contract_payments')->whereIn('service_contract_id', $contracts())->orderBy('created_at')->orderBy('id')]);
        // M81.04 (batch 22): services I booked, whom I asked, and which pictures they have; the pictures themselves are on the page of the booking.
        $add(['key' => 'service_bookings', 'bn' => 'আমার সেবার বুকিং', 'en' => 'My service bookings', 'table' => 'service_bookings', 'money' => ['unit_paisa', 'visit_paisa', 'estimate_paisa'],
            'columns' => ['number', 'state', 'service_name', 'option_name', 'quantity', 'provider_name', 'unit_paisa', 'visit_paisa', 'estimate_paisa', 'warranty_days', 'day', 'slot', 'district', 'upazila', 'address', 'buyer_name', 'buyer_mobile', 'problem', 'payment', 'created_at', 'confirmed_at', 'on_the_way_at', 'started_at', 'done_at', 'closed_at', 'close_reason'],
            'query' => DB::table('service_bookings')->where('user_id', $id)->whereNull('service_office_id')->orderBy('created_at')->orderBy('id')]);
        // M81.16 (batch 48): offices I belong to and what I booked or asked for there; names and numbers of others stay out.
        $add(['key' => 'service_office_people', 'bn' => 'আমার অফিস ও প্রতিষ্ঠান', 'en' => 'My offices and institutions', 'table' => 'service_office_people', 'columns' => ['office', 'kind', 'can_ask', 'can_approve', 'can_pay', 'can_manage', 'state', 'invited_at', 'joined_at', 'ended_at'],
            'query' => DB::table('service_office_people as p')->join('service_offices as o', 'o.id', '=', 'p.service_office_id')->where('p.user_id', $id)->orderBy('p.invited_at')->orderBy('p.id')->select(['p.id', 'o.name as office', 'o.kind', 'p.can_ask', 'p.can_approve', 'p.can_pay', 'p.can_manage', 'p.state', 'p.invited_at', 'p.joined_at', 'p.ended_at'])]);
        $add(['key' => 'service_office_bookings', 'bn' => 'অফিসের জন্য আমার বুকিং', 'en' => 'My bookings for an office', 'table' => 'service_bookings', 'columns' => ['number', 'state', 'service_name', 'quantity', 'provider_name', 'day', 'slot', 'office_reference', 'created_at', 'done_at'],
            'query' => DB::table('service_bookings')->where('office_asked_by', $id)->whereNotNull('service_office_id')->orderBy('created_at')->orderBy('id')->select(['id', 'number', 'state', 'service_name', 'quantity', 'provider_name', 'day', 'slot', 'office_reference', 'created_at', 'done_at'])]);
        $add(['key' => 'service_office_requests', 'bn' => 'অফিসে আমার অনুরোধ', 'en' => 'My requests in an office', 'table' => 'service_office_requests', 'columns' => ['provider_name', 'quantity', 'day', 'slot', 'problem', 'reference', 'state', 'created_at', 'answered_at'],
            'query' => DB::table('service_office_requests')->where('asked_by', $id)->orderBy('created_at')->orderBy('id')]);
        $add(['key' => 'service_booking_asks', 'bn' => 'বুকিংয়ে যাঁদের বেছেছি', 'en' => 'Whom I asked for my bookings', 'table' => 'service_booking_asks', 'money' => ['estimate_paisa'], 'columns' => ['service_booking_id', 'provider_name', 'day', 'slot', 'estimate_paisa', 'result', 'reason', 'asked_at', 'answered_at'],
            'query' => DB::table('service_booking_asks')->whereIn('service_booking_id', DB::table('service_bookings')->where('user_id', $id)->whereNull('service_office_id')->select('id'))->orderBy('asked_at')->orderBy('id')]);
        $add(['key' => 'service_moves', 'bn' => 'বুকিংয়ের সময় বদল', 'en' => 'Changed times of my bookings', 'table' => 'service_moves', 'columns' => ['service_booking_id', 'side', 'state', 'from_day', 'from_slot', 'to_day', 'to_slot', 'reason', 'asked_at', 'answered_at'],
            'query' => DB::table('service_moves')->whereIn('service_booking_id', DB::table('service_bookings')->where('user_id', $id)->whereNull('service_office_id')->select('id'))->orderBy('asked_at')->orderBy('id')]);
        $add(['key' => 'service_booking_photos', 'bn' => 'বুকিংয়ে আমার ছবি', 'en' => 'Pictures of my bookings', 'table' => 'service_booking_photos', 'columns' => ['service_booking_id', 'position', 'created_at'],
            'query' => DB::table('service_booking_photos')->whereIn('service_booking_id', DB::table('service_bookings')->where('user_id', $id)->whereNull('service_office_id')->select('id'))->orderBy('created_at')->orderBy('id')]);
        // M81.13 (batch 24): where I asked a provider to come again, the lists of my goods, and compensation decided for me.
        $add(['key' => 'service_warranty_claims', 'bn' => 'ওয়ারেন্টিতে আবার ডাকা', 'en' => 'Where I asked to come again', 'table' => 'service_warranty_claims', 'columns' => ['number', 'no', 'state', 'words', 'reason', 'reason_words', 'asked_at', 'answered_at', 'visit'],
            'query' => DB::table('service_warranty_claims as w')->join('service_bookings as b', 'b.id', '=', 'w.service_booking_id')->leftJoin('service_bookings as v', 'v.id', '=', 'w.visit_booking_id')->where('b.user_id', $id)->whereNull('b.service_office_id')->orderBy('w.asked_at')->orderBy('w.id')
                ->select(['b.number', 'w.no', 'w.state', 'w.words', 'w.reason', 'w.reason_words', 'w.asked_at', 'w.answered_at', 'v.number as visit'])]);
        $add(['key' => 'service_goods', 'bn' => 'আমার জিনিসের তালিকা', 'en' => 'Lists of my goods', 'table' => 'service_goods_lines', 'money' => ['value_paisa'], 'columns' => ['number', 'agreed_at', 'provider_person', 'name', 'quantity', 'state', 'note', 'value_paisa', 'result', 'result_note'],
            'query' => DB::table('service_goods_lines as g')->join('service_goods_lists as l', 'l.id', '=', 'g.service_goods_list_id')->join('service_bookings as b', 'b.id', '=', 'l.service_booking_id')->where('b.user_id', $id)->whereNull('b.service_office_id')->orderBy('l.created_at')->orderBy('l.id')->orderBy('g.position')
                ->select(['b.number', 'l.agreed_at', 'l.provider_person', 'g.name', 'g.quantity', 'g.state', 'g.note', 'g.value_paisa', 'g.result', 'g.result_note'])]);
        $add(['key' => 'service_compensations', 'bn' => 'আমার ক্ষতিপূরণ', 'en' => 'Compensation for me', 'table' => 'service_compensations', 'money' => ['amount_paisa'], 'columns' => ['number', 'amount_paisa', 'reason', 'state', 'decided_at', 'paid_at', 'method', 'reference', 'cancelled_at', 'cancel_why'],
            'query' => DB::table('service_compensations as c')->join('service_bookings as b', 'b.id', '=', 'c.service_booking_id')->where('c.user_id', $id)->whereNull('b.service_office_id')->orderBy('c.decided_at')->orderBy('c.id')
                ->select(['b.number', 'c.amount_paisa', 'c.reason', 'c.state', 'c.decided_at', 'c.paid_at', 'c.method', 'c.reference', 'c.cancelled_at', 'c.cancel_why'])]);
        // M81.07 (batch 23): prices of work I was asked to agree to.
        $add(['key' => 'service_quotes', 'bn' => 'আমার কাজের দাম', 'en' => 'Prices of my work', 'table' => 'service_quote_lines', 'money' => ['unit_paisa', 'amount_paisa', 'total_paisa'],
            'columns' => ['number', 'no', 'state', 'kind', 'name', 'qty', 'unit', 'unit_paisa', 'amount_paisa', 'total_paisa', 'note', 'answer_note', 'sent_at', 'answered_at'],
            'query' => DB::table('service_quote_lines as l')->join('service_quotes as q', 'q.id', '=', 'l.service_quote_id')->join('service_bookings as b', 'b.id', '=', 'q.service_booking_id')->where('b.user_id', $id)->whereNull('b.service_office_id')->orderBy('q.sent_at')->orderBy('q.id')->orderBy('l.position')
                ->select(['b.number', 'q.no', 'q.state', 'l.kind', 'l.name', 'l.qty', 'l.unit', 'l.unit_paisa', 'l.amount_paisa', 'q.total_paisa', 'q.note', 'q.answer_note', 'q.sent_at', 'q.answered_at'])]);
        // M81.12 (batch 24): ratings I gave, those I got once they are open, and what was counted against me.
        $add(['key' => 'service_ratings', 'bn' => 'আমার সেবার মতামত', 'en' => 'My service ratings', 'table' => 'service_ratings', 'columns' => ['service_booking_id', 'side', 'stars', 'words', 'body', 'shown_name', 'district', 'written_at', 'answer', 'hidden_reason'],
            'query' => DB::table('service_ratings')->where('user_id', $id)->where(fn ($q) => $q->where('side', 'buyer')->orWhereNotNull('opened_at'))->orderBy('written_at')->orderBy('id')->select(['service_booking_id', 'side', 'stars', 'words', 'body', 'shown_name', 'district', 'written_at', 'answer', 'hidden_reason'])]);
        $add(['key' => 'service_marks', 'bn' => 'বাসায় না থাকা ও দেরিতে বাতিল', 'en' => 'Not at home and late cancels', 'table' => 'service_marks', 'columns' => ['service_booking_id', 'kind', 'state', 'objection', 'decision_note', 'created_at'],
            'query' => DB::table('service_marks')->where('user_id', $id)->where('side', 'buyer')->orderBy('created_at')->orderBy('id')->select(['service_booking_id', 'kind', 'state', 'objection', 'decision_note', 'created_at'])]);
        // M81.09 (batch 23): bills of services I booked, and what was written as paid.
        $mine = fn () => DB::table('service_bills as t')->join('service_bookings as b', 'b.id', '=', 't.service_booking_id')->where('t.user_id', $id)->whereNull('b.service_office_id');
        $add(['key' => 'service_bills', 'bn' => 'আমার সেবার বিল', 'en' => 'My service bills', 'table' => 'service_bills', 'money' => $paisa = ['labour_paisa', 'parts_paisa', 'visit_paisa', 'cancel_paisa', 'less_paisa', 'service_fee_paisa', 'total_paisa', 'paid_paisa', 'let_off_paisa'],
            'columns' => ['number', 'booking', 'kind', 'state', 'provider_name', ...$paisa, 'issued_at', 'paid_at'], 'query' => $mine()->orderBy('t.issued_at')->orderBy('t.id')->select(['t.*', 'b.number as booking'])]);
        $add(['key' => 'service_bill_lines', 'bn' => 'আমার সেবার বিলের লাইন', 'en' => 'Lines of my service bills', 'table' => 'service_bill_lines', 'money' => ['unit_paisa', 'amount_paisa'], 'columns' => ['number', 'kind', 'name_bn', 'unit', 'qty', 'unit_paisa', 'amount_paisa'],
            'query' => $mine()->join('service_bill_lines as l', 'l.service_bill_id', '=', 't.id')->orderBy('t.issued_at')->orderBy('t.id')->orderBy('l.position')->select(['t.number', 'l.kind', 'l.name_bn', 'l.unit', 'l.qty', 'l.unit_paisa', 'l.amount_paisa'])]);
        $add(['key' => 'service_bill_payments', 'bn' => 'আমার সেবার বিলের টাকা', 'en' => 'Money of my service bills', 'table' => 'service_bill_payments', 'money' => ['amount_paisa'], 'columns' => ['number', 'method', 'amount_paisa', 'reference', 'taken_at', 'undone_at'],
            'query' => $mine()->join('service_bill_payments as p', 'p.service_bill_id', '=', 't.id')->orderBy('p.taken_at')->orderBy('p.id')->select(['t.number', 'p.method', 'p.amount_paisa', 'p.reference', 'p.taken_at', 'p.undone_at'])]);
        // M29.01 (batch 25): prices I told, while my name still stands with them.
        $add(['key' => 'market_prices', 'bn' => 'আমার জানানো বাজার দর', 'en' => 'Market prices I told', 'table' => 'market_prices', 'columns' => ['product', 'market', 'kind', 'grade', 'day', 'unit', 'told_low_paisa', 'told_high_paisa', 'state', 'note', 'reason', 'created_at'], 'money' => ['told_low_paisa', 'told_high_paisa'],
            'query' => DB::table('market_prices as t')->join('price_subjects as s', 's.id', '=', 't.price_subject_id')->join('price_markets as m', 'm.id', '=', 't.price_market_id')->where('t.user_id', $id)->whereIn('t.source', ['person', 'reporter'])->orderBy('t.created_at')->orderBy('t.id')->select(['t.*', 's.name_bn as product', 'm.name_bn as market'])]);
        $add(['key' => 'price_markets', 'bn' => 'আমার জানানো হাট-বাজার', 'en' => 'Markets I named', 'table' => 'price_markets', 'columns' => ['name_bn', 'type', 'state', 'reason', 'created_at'],
            'query' => DB::table('price_markets')->where('proposed_by', $id)->orderBy('created_at')->orderBy('id')]);
        // M80.08 (batch 20): what I told about ads of others, and what held for my own; never who reported me.
        $add(['key' => 'ad_reports', 'bn' => 'বিজ্ঞাপন নিয়ে আমার রিপোর্ট', 'en' => 'My reports about ads', 'table' => 'ad_reports', 'columns' => ['ad_number', 'reason', 'note', 'state', 'created_at', 'closed_at'],
            'query' => DB::table('ad_reports')->where('user_id', $id)->orderBy('created_at')->orderBy('id')]);
        $add(['key' => 'ad_sanctions', 'bn' => 'আমার বিজ্ঞাপনের বাধা', 'en' => 'Penalties on my ads', 'table' => 'ad_sanctions', 'columns' => ['kind', 'step', 'reason', 'from_at', 'until_at', 'lifted_at', 'lift_reason'],
            'query' => DB::table('ad_sanctions')->where('user_id', $id)->orderBy('from_at')->orderBy('id')]);
        // M80.11 (batch 20): what I bought for them.
        $add(['key' => 'ad_orders', 'bn' => 'বিজ্ঞাপনের জন্য যা কিনেছি', 'en' => 'What I bought for my ads', 'table' => 'ad_orders', 'money' => ['total_paisa', 'back_paisa'],
            'columns' => ['number', 'ad_number', 'ad_title', 'feature', 'days', 'total_paisa', 'state', 'paid_at', 'starts_at', 'ends_at', 'back_state', 'back_paisa', 'back_note', 'created_at'],
            'query' => DB::table('ad_orders')->where('user_id', $id)->orderBy('created_at')->orderBy('id')]);
        // M81.16 (batch 48): my memberships of services.
        $add(['key' => 'service_memberships', 'bn' => 'আমার সেবার সদস্যপদ', 'en' => 'My memberships of services', 'table' => 'service_memberships', 'money' => ['total_paisa', 'back_paisa'],
            'columns' => ['number', 'months', 'no_fee', 'provider_off', 'total_paisa', 'state', 'paid_at', 'starts_on', 'ends_on', 'ended_on', 'back_state', 'back_paisa', 'back_why', 'back_note', 'created_at'],
            'query' => DB::table('service_memberships')->where('user_id', $id)->orderBy('created_at')->orderBy('id')]);
        // M80.18 (batch 48): my safe deals, what I said about a problem and where I want the money; of the other one nothing, of the account the last digits.
        $deals = fn () => DB::table('safe_deals as d')->where(fn ($q) => $q->where('d.buyer_id', $id)->orWhere('d.seller_id', $id))->orderBy('d.created_at')->orderBy('d.id');
        $side = DB::connection()->getPdo()->quote((string) $id);
        $add(['key' => 'safe_deals', 'bn' => 'আমার নিরাপদ লেনদেন', 'en' => 'My safe deals', 'table' => 'safe_deals', 'money' => ['price_paisa', 'fee_paisa', 'pay_paisa'],
            'columns' => ['number', 'side', 'ad_number', 'ad_title', 'price_paisa', 'fee_paisa', 'pay_paisa', 'way', 'my_words', 'state', 'end_reason', 'created_at', 'paid_at', 'got_at', 'ended_at'],
            'query' => $deals()->select('d.*')->selectRaw("case when d.buyer_id = {$side} then 'buyer' else 'seller' end as side, case when d.buyer_id = {$side} then d.buyer_words else d.way_words end as my_words")]);
        $add(['key' => 'safe_deal_troubles', 'bn' => 'নিরাপদ লেনদেনের সমস্যায় আমার কথা', 'en' => 'What I said about problems of safe deals', 'table' => 'safe_deal_troubles', 'money' => ['back_paisa'],
            'columns' => ['number', 'reason', 'my_words', 'back_paisa', 'goods_back', 'created_at', 'final_at'],
            'query' => $deals()->join('safe_deal_troubles as t', 't.safe_deal_id', '=', 'd.id')->select(['d.number', 't.reason', 't.back_paisa', 't.goods_back', 't.created_at', 't.final_at'])
                ->selectRaw("case when t.side = case when d.buyer_id = {$side} then 'buyer' else 'seller' end then t.words when t.side in ('buyer', 'seller') then t.other_words end as my_words")]);
        $add(['key' => 'safe_deal_accounts', 'bn' => 'নিরাপদ লেনদেনের টাকা পাওয়ার অ্যাকাউন্ট', 'en' => 'Accounts for money of safe deals', 'table' => 'safe_deal_accounts', 'columns' => ['kind', 'holder_name', 'last4', 'bank_name', 'usable_from', 'replaced_at', 'created_at'],
            'query' => DB::table('safe_deal_accounts')->where('user_id', $id)->orderBy('created_at')->orderBy('id')]);
        // M80.05, M80.06 (batch 20): what I wrote, offered, asked and kept about ads; never the other one's words or who they are.
        $add(['key' => 'ad_chats', 'bn' => 'বিজ্ঞাপন নিয়ে আমার কথা', 'en' => 'My talks about ads', 'table' => 'ad_chats', 'columns' => ['subject', 'last_no', 'last_at', 'created_at'],
            'query' => DB::table('ad_chats')->where(fn ($q) => $q->where('buyer_id', $id)->orWhere('poster_id', $id))->orderBy('created_at')->orderBy('id')]);
        $add(['key' => 'ad_chat_messages', 'bn' => 'বিজ্ঞাপন নিয়ে যা লিখেছি', 'en' => 'What I wrote about ads', 'table' => 'ad_chat_messages', 'columns' => ['ad_chat_id', 'message_no', 'side', 'what', 'body', 'paisa', 'created_at'], 'money' => ['paisa'],
            'query' => DB::table('ad_chat_messages')->where('user_id', $id)->orderBy('created_at')->orderBy('id')]);
        $add(['key' => 'ad_offers', 'bn' => 'বিজ্ঞাপনে আমার দেওয়া দাম', 'en' => 'Prices I offered for ads', 'table' => 'ad_offers', 'columns' => ['ad_chat_id', 'price_paisa', 'state', 'created_at', 'answered_at'], 'money' => ['price_paisa'],
            'query' => DB::table('ad_offers')->where('user_id', $id)->orderBy('created_at')->orderBy('id')]);
        $add(['key' => 'ad_calls', 'bn' => 'বিজ্ঞাপন দেখে কল চেয়েছি', 'en' => 'Calls I asked for', 'table' => 'ad_calls', 'columns' => ['ad_id', 'time_of_day', 'created_at', 'done_at'],
            'query' => DB::table('ad_calls')->where('user_id', $id)->orderBy('created_at')->orderBy('id')]);
        $add(['key' => 'ad_looks', 'bn' => 'যে বিজ্ঞাপনের নম্বর দেখেছি', 'en' => 'Ads whose number I saw', 'table' => 'ad_looks', 'columns' => ['ad_id', 'kind', 'created_at'],
            'query' => DB::table('ad_looks')->where('user_id', $id)->orderBy('created_at')->orderBy('id')]);
        $add(['key' => 'ad_saves', 'bn' => 'আমার সংরক্ষণ করা বিজ্ঞাপন', 'en' => 'My saved ads', 'table' => 'ad_saves', 'columns' => ['title', 'price_paisa', 'created_at'], 'money' => ['price_paisa'],
            'query' => DB::table('ad_saves')->where('user_id', $id)->orderBy('created_at')->orderBy('id')]);
        // M80.15 (batch 24): searches I keep; opinions I gave, and those about me without who wrote them.
        $add(['key' => 'ad_searches', 'bn' => 'বিজ্ঞাপনে আমার রাখা খোঁজ', 'en' => 'My searches of ads', 'table' => 'ad_searches', 'columns' => ['name', 'query', 'is_on', 'how', 'with_sms', 'created_at', 'visited_at', 'ended_at'],
            'query' => DB::table('ad_searches')->where('user_id', $id)->orderBy('created_at')->orderBy('id')]);
        // M29.02 (batch 25): prices I follow.
        $add(['key' => 'price_watches', 'bn' => 'যে বাজার দরের খবর রাখি', 'en' => 'Market prices I follow', 'table' => 'price_watches', 'columns' => ['price_subject_id', 'price_market_id', 'news_on', 'percent', 'above_milli', 'below_milli', 'unit', 'told_at', 'created_at'],
            'query' => DB::table('price_watches')->where('user_id', $id)->orderBy('created_at')->orderBy('id')]);
        $add(['key' => 'ad_ratings', 'bn' => 'বিজ্ঞাপনদাতাকে নিয়ে আমার মতামত', 'en' => 'My opinions about people who post ads', 'table' => 'ad_ratings', 'columns' => ['subject', 'shown_name', 'district', 'stars', 'words', 'body', 'written_at', 'changed_at', 'answer', 'hidden_at', 'hidden_reason', 'decision_note'],
            'query' => DB::table('ad_ratings')->where('user_id', $id)->orderBy('written_at')->orderBy('id')]);
        $add(['key' => 'ad_ratings_about_me', 'bn' => 'বিজ্ঞাপনে আমাকে নিয়ে মতামত', 'en' => 'Opinions about me on my ads', 'table' => 'ad_ratings', 'columns' => ['subject', 'stars', 'words', 'shown_body', 'written_at', 'answer', 'answered_at', 'report_reason', 'report_note', 'hidden_at', 'hidden_reason'],
            'query' => DB::table('ad_ratings')->where('poster_id', $id)->orderBy('written_at')->orderBy('id')->select('*')->selectRaw('case when hidden_at is null then body end as shown_body')]);
        $add(['key' => 'shop_chats', 'bn' => 'দোকানের সাথে আমার মেসেজ', 'en' => 'My talks with shops', 'table' => 'shop_chats', 'drop' => ['seller_unread', 'delete_after'],
            'query' => DB::table('shop_chats')->where('user_id', $id)->orderBy('created_at')->orderBy('id')]);
        $add(['key' => 'shop_chat_messages', 'bn' => 'দোকানকে যা লিখেছি', 'en' => 'What I wrote to shops', 'table' => 'shop_chat_messages',
            'query' => DB::table('shop_chat_messages')->where('user_id', $id)->where('side', 'buyer')->orderBy('created_at')->orderBy('id')]);
        $add(['key' => 'delivery_agent', 'bn' => 'Delivery agent হিসেবে আমার তথ্য', 'en' => 'Me as a delivery agent', 'table' => 'delivery_agents',
            'columns' => ['number', 'state', 'name', 'relative_name', 'relative_mobile_last4', 'nid_last4', 'transport', 'days', 'from_time', 'to_time', 'note', 'rules_version', 'agreed_at', 'cash_limit_paisa', 'jobs_limit', 'applied_at', 'decided_at', 'reason'],
            'query' => DB::table('delivery_agents')->where('user_id', $id)->orderBy('id')]);
        $add(['key' => 'agent_jobs', 'bn' => 'Agent হিসেবে আমার কাজ', 'en' => 'My jobs as an agent', 'table' => 'agent_jobs',
            'columns' => ['state', 'district', 'from_upazila', 'to_upazila', 'collect_paisa', 'fee_paisa', 'earned_paisa', 'fee_state', 'taken_at', 'left_at', 'over_at'],
            'query' => DB::table('agent_jobs')->whereIn('delivery_agent_id', DB::table('delivery_agents')->where('user_id', $id)->select('id'))->orderBy('taken_at')->orderBy('id')]);
        // M79 (batch 18): what employers keep about me, as far as my login is linked to it.
        $add(['key' => 'employee', 'bn' => 'কর্মচারী হিসেবে আমার তথ্য', 'en' => 'Me as an employee', 'table' => 'employees',
            'columns' => ['number', 'state', 'joined_on', 'left_on', 'left_reason', 'pay_kind', 'emergency_name', 'emergency_relation', 'emergency_mobile_last4', 'nid_last4', 'created_at'],
            'query' => DB::table('employees')->whereIn('membership_id', DB::table('memberships')->where('user_id', $id)->select('id'))->orderBy('id')]);
        $add(['key' => 'hr_attendances', 'bn' => 'আমার হাজিরা', 'en' => 'My attendance', 'table' => 'hr_attendances',
            'columns' => ['day', 'mark', 'in_at', 'out_at', 'minutes_worked', 'minutes_late', 'minutes_over', 'note'],
            'query' => DB::table('hr_attendances')->whereIn('employee_id', DB::table('employees')->whereIn('membership_id', DB::table('memberships')->where('user_id', $id)->select('id'))->select('id'))->orderBy('day')->orderBy('id')]);
        // M79.07 (batch 19): my payslips, approved ones only.
        $add(['key' => 'pay_lines', 'bn' => 'আমার বেতনের স্লিপ', 'en' => 'My payslips', 'table' => 'pay_lines', 'money' => ['gross_paisa', 'cut_paisa', 'advance_paisa', 'net_paisa'],
            'columns' => ['month', 'pay_kind', 'items', 'gross_paisa', 'cut_paisa', 'advance_paisa', 'net_paisa', 'created_at'],
            'query' => DB::table('pay_lines')->join('pay_runs', 'pay_runs.id', '=', 'pay_lines.pay_run_id')->where('pay_runs.state', 'approved')->whereIn('pay_lines.employee_id', DB::table('employees')->whereIn('membership_id', DB::table('memberships')->where('user_id', $id)->select('id'))->select('id'))
                ->orderBy('pay_runs.month')->orderBy('pay_lines.id')->select('pay_lines.*', 'pay_runs.month')]);
        // M79.03, M79.06, M79.09 (batch 19): my leave, advances and what I was paid.
        $mine = fn (string $table) => DB::table($table)->whereIn('employee_id', DB::table('employees')->whereIn('membership_id', DB::table('memberships')->where('user_id', $id)->select('id'))->select('id'))->orderBy('created_at')->orderBy('id');
        $add(['key' => 'hr_leaves', 'bn' => 'আমার ছুটি', 'en' => 'My leave', 'table' => 'hr_leaves', 'columns' => ['number', 'state', 'from_day', 'to_day', 'half_part', 'halves', 'decision_note', 'cancel_reason', 'created_at'], 'query' => $mine('hr_leaves')]);
        $add(['key' => 'staff_advances', 'bn' => 'আমার অগ্রিম', 'en' => 'My advances', 'table' => 'staff_advances', 'columns' => ['number', 'state', 'amount_paisa', 'instalment_paisa', 'first_month', 'given_on', 'decision_note', 'cancel_reason', 'created_at'], 'money' => ['amount_paisa', 'instalment_paisa'], 'query' => $mine('staff_advances')]);
        $add(['key' => 'staff_payments', 'bn' => 'আমাকে দেওয়া বেতন', 'en' => 'Pay given to me', 'table' => 'staff_payments', 'columns' => ['number', 'state', 'amount_paisa', 'paid_on', 'reference', 'note', 'created_at'], 'money' => ['amount_paisa'], 'query' => $mine('staff_payments')]);
        // M79.10 (batch 26): tax kept from my salary, and my provident fund.
        $add(['key' => 'staff_tax_rows', 'bn' => 'আমার বেতন থেকে কাটা কর', 'en' => 'Tax kept from my salary', 'table' => 'staff_tax_rows', 'columns' => ['income_year', 'month', 'pay_paisa', 'tax_paisa'], 'money' => ['pay_paisa', 'tax_paisa'], 'query' => $mine('staff_tax_rows')->whereNull('undone_at')]);
        $add(['key' => 'staff_pf_rows', 'bn' => 'আমার ভবিষ্য তহবিল', 'en' => 'My provident fund', 'table' => 'staff_pf_rows', 'columns' => ['day', 'kind', 'place', 'own_paisa', 'business_paisa'], 'money' => ['own_paisa', 'business_paisa'], 'query' => $mine('staff_pf_rows')->whereNull('undone_at')]);
        // M13.19 (batch 26): my own sheets of zakat and what I gave.
        $add(['key' => 'zakat_sheets', 'bn' => 'আমার যাকাতের হিসাব', 'en' => 'My sheets of zakat', 'table' => 'zakat_sheets', 'columns' => ['on_day', 'version_no', 'state', 'data_enc', 'finished_at', 'created_at'],
            'query' => DB::table('zakat_sheets')->where('kind', 'personal')->where('user_id', $id)->orderBy('on_day')->orderBy('version_no')->orderBy('id')->select(['on_day', 'version_no', 'state', 'data_enc', 'finished_at', 'created_at', 'id'])]);
        $add(['key' => 'zakat_payments', 'bn' => 'আমার দেওয়া যাকাত', 'en' => 'Zakat I gave', 'table' => 'zakat_payments', 'columns' => ['paid_on', 'data_enc', 'undone_at', 'created_at'],
            'query' => DB::table('zakat_payments')->whereIn('series_id', DB::table('zakat_sheets')->where('kind', 'personal')->where('user_id', $id)->select('series_id'))->orderBy('paid_on')->orderBy('id')->select(['paid_on', 'data_enc', 'undone_at', 'created_at', 'id'])]);
        // M42.01 (batch 26): my hours in a salon.
        $add(['key' => 'salon_staff', 'bn' => 'সেলুনে আমার কাজের সময়', 'en' => 'My hours in a salon', 'table' => 'salon_staff', 'columns' => ['active', 'all_services', 'hours', 'created_at'],
            'query' => DB::table('salon_staff')->where(fn ($q) => $q->whereIn('membership_id', DB::table('memberships')->where('user_id', $id)->select('id'))
                ->orWhereIn('employee_id', DB::table('employees')->whereIn('membership_id', DB::table('memberships')->where('user_id', $id)->select('id'))->select('id')))->orderBy('created_at')->orderBy('id')]);
        // M82.02 (batch 46): me as a waiter; no order and no sum.
        $add(['key' => 'rest_waiters', 'bn' => 'রেস্টুরেন্টে আমার নাম', 'en' => 'My name in a restaurant', 'table' => 'rest_waiters', 'columns' => ['name', 'is_active', 'created_at'],
            'query' => DB::table('rest_waiters')->where('user_id', $id)->orderBy('created_at')->orderBy('id')->select(['name', 'is_active', 'created_at', 'id'])]);
        // M84.04 (batch 47): me as a mechanic of a garage, and what my work gave; nobody else's.
        $add(['key' => 'garage_mechanics', 'bn' => 'গ্যারেজে আমার নাম', 'en' => 'My name in a garage', 'table' => 'garage_mechanics', 'columns' => ['name', 'kind', 'is_active', 'created_at'],
            'query' => DB::table('garage_mechanics')->where('user_id', $id)->orderBy('created_at')->orderBy('id')->select(['name', 'kind', 'is_active', 'created_at', 'id'])]);
        $add(['key' => 'garage_commissions', 'bn' => 'গ্যারেজের কাজে আমার কমিশন', 'en' => 'My commission for work in a garage', 'table' => 'garage_commissions', 'columns' => ['bill_on', 'words', 'share', 'share_all', 'base_paisa', 'amount_paisa', 'back_paisa', 'created_at'],
            'query' => DB::table('garage_commissions')->whereNull('gone_at')->whereIn('mechanic_id', DB::table('garage_mechanics')->where('user_id', $id)->select('id'))->orderBy('bill_on')->orderBy('id')->select(['bill_on', 'words', 'share', 'share_all', 'base_paisa', 'amount_paisa', 'back_paisa', 'created_at', 'id'])]);
        // M53.01 (batch 32): where I stand in the list of a family; nobody else of it, and no cost.
        // M54.02, M54.03 (batch 33): the own meals and turns in a mess; nothing of anybody else.
        $inMess = fn () => DB::table('mess_members')->whereIn('membership_id', DB::table('memberships')->where('user_id', $id)->select('id'))->select('id');
        $add(['key' => 'mess_meals', 'bn' => 'মেসে আমার মিল', 'en' => 'My meals in a mess', 'table' => 'mess_meals', 'columns' => ['day', 'breakfast', 'lunch', 'dinner', 'guest_breakfast', 'guest_lunch', 'guest_dinner', 'by_self'],
            'query' => DB::table('mess_meals')->whereIn('member_id', $inMess())->orderBy('day')->orderBy('id')]);
        $add(['key' => 'mess_turns', 'bn' => 'আমার বাজারের পালা', 'en' => 'My bazar turns', 'table' => 'mess_turns', 'columns' => ['from_on', 'until_on', 'done_at'],
            'query' => DB::table('mess_turns')->whereIn('member_id', $inMess())->orderBy('from_on')->orderBy('id')]);
        // M54.01 (batch 33): the own times in a mess, with the login of this person; nothing of anybody else.
        $add(['key' => 'mess_members', 'bn' => 'মেসে আমি', 'en' => 'Me in a mess', 'table' => 'mess_members', 'columns' => ['joined_on', 'left_on', 'eats', 'usual', 'sms_ok', 'sms_ok_on', 'created_at'],
            'query' => DB::table('mess_members')->whereIn('membership_id', DB::table('memberships')->where('user_id', $id)->select('id'))->orderBy('joined_on')->orderBy('id')->select(['joined_on', 'left_on', 'eats', 'usual', 'sms_ok', 'sms_ok_on', 'created_at', 'id'])]);
        // M54.04 (batch 33): what this person gave to a mess, paid from the own pocket or got back; no words, nothing of anybody else.
        $add(['key' => 'mess_money', 'bn' => 'মেসে আমার দেওয়া ও ফেরত পাওয়া টাকা', 'en' => 'Money I gave to a mess and got back', 'table' => 'vouchers', 'columns' => ['voucher_date', 'voucher_type', 'total_paisa'],
            'query' => DB::table('vouchers')->whereIn('voucher_type', ['mess_give', 'mess_own_cost', 'mess_back'])->where('status', 'posted')->whereExists(fn ($q) => $q->selectRaw('1')->from('mess_members')->whereColumn('mess_members.party_id', 'vouchers.party_id')
                ->whereIn('mess_members.membership_id', DB::table('memberships')->where('user_id', $id)->select('id')))->orderBy('voucher_date')->orderBy('id')->select(['voucher_date', 'voucher_type', 'total_paisa', 'id'])]);
        $add(['key' => 'family_members', 'bn' => 'পরিবারের তালিকায় আমি', 'en' => 'Me in the list of a family', 'table' => 'family_members', 'columns' => ['name', 'relation', 'relation_words', 'stopped_at', 'created_at'],
            'query' => DB::table('family_members')->whereIn('membership_id', DB::table('memberships')->where('user_id', $id)->select('id'))->orderBy('created_at')->orderBy('id')]);
        // M43.04 (batch 27): where I went to fetch or bring clothes; nothing about the customers.
        $add(['key' => 'laundry_trips', 'bn' => 'লন্ড্রির কাজে আমার যাওয়া', 'en' => 'My trips for a laundry', 'table' => 'laundry_trips', 'columns' => ['no', 'kind', 'state', 'day', 'from_time', 'to_time', 'started_at', 'done_at', 'taken_paisa', 'received_paisa', 'open_money'], 'money' => ['taken_paisa', 'received_paisa'],
            'query' => DB::table('laundry_trips')->whereIn('membership_id', DB::table('memberships')->where('user_id', $id)->select('id'))->orderBy('day')->orderBy('id')]);
        // M42.04 (batch 26): my commission of closed months in a salon.
        $add(['key' => 'salon_commission_sheets', 'bn' => 'সেলুনে আমার কমিশন', 'en' => 'My commission in a salon', 'table' => 'salon_commission_sheets', 'columns' => ['month', 'services_paisa', 'goods_paisa', 'back_paisa', 'changes_paisa', 'carried_paisa', 'total_paisa'], 'money' => ['services_paisa', 'goods_paisa', 'back_paisa', 'changes_paisa', 'carried_paisa', 'total_paisa'],
            'query' => DB::table('salon_commission_sheets')->whereIn('staff_id', DB::table('salon_staff')->where(fn ($q) => $q->whereIn('membership_id', DB::table('memberships')->where('user_id', $id)->select('id'))
                ->orWhereIn('employee_id', DB::table('employees')->whereIn('membership_id', DB::table('memberships')->where('user_id', $id)->select('id'))->select('id')))->select('id'))->orderBy('month')->orderBy('id')]);
        // M62.04 (batch 38): what I earned by the piece as a tailor and was given; only where the list of employees ties my login to me.
        $sewing = fn () => DB::table('employees')->whereIn('membership_id', DB::table('memberships')->where('user_id', $id)->select('id'))->select('party_id');
        $add(['key' => 'tailor_wage_runs', 'bn' => 'দর্জির কাজে আমার মজুরি', 'en' => 'My wages as a tailor', 'table' => 'tailor_wage_runs', 'columns' => ['from_on', 'to_on', 'pieces', 'pieces_paisa', 'hand_paisa', 'total_paisa', 'undone_at'], 'money' => ['pieces_paisa', 'hand_paisa', 'total_paisa'],
            'query' => DB::table('tailor_wage_runs')->whereIn('party_id', $sewing())->orderBy('to_on')->orderBy('id')]);
        $add(['key' => 'tailor_wage_payments', 'bn' => 'দর্জির কাজে আমাকে দেওয়া টাকা', 'en' => 'Money given to me as a tailor', 'table' => 'tailor_wage_payments', 'columns' => ['paid_on', 'amount_paisa'], 'money' => ['amount_paisa'],
            'query' => DB::table('tailor_wage_payments')->whereIn('party_id', $sewing())->whereIn('voucher_id', DB::table('vouchers')->where('voucher_type', 'tailor_wage_pay')->where('status', 'posted')->select('id'))->orderBy('paid_on')->orderBy('id')]);
        // M70.03, M71.03, M72.03 (batch 42): my wages in a factory, a workshop or a kiln.
        $add(['key' => 'work_wage_runs', 'bn' => 'কারখানা, ফার্নিচার, ভাটা বা গ্যারেজের কাজে আমার মজুরি', 'en' => 'My wages in a factory, workshop, kiln or garage', 'table' => 'work_wage_runs', 'columns' => ['trade', 'from_on', 'to_on', 'entries', 'work_paisa', 'hand_paisa', 'total_paisa', 'undone_at'], 'money' => ['work_paisa', 'hand_paisa', 'total_paisa'],
            'query' => DB::table('work_wage_runs')->whereIn('party_id', $sewing())->orderBy('to_on')->orderBy('id')]);
        $add(['key' => 'work_wage_payments', 'bn' => 'এই কাজে আমাকে দেওয়া টাকা', 'en' => 'Money given to me for this work', 'table' => 'work_wage_payments', 'columns' => ['trade', 'paid_on', 'amount_paisa'], 'money' => ['amount_paisa'],
            'query' => DB::table('work_wage_payments')->whereIn('party_id', $sewing())->whereIn('voucher_id', DB::table('vouchers')->whereIn('voucher_type', ['factory_wage_pay', 'furniture_wage_pay', 'brick_wage_pay', 'garage_wage_pay'])->where('status', 'posted')->select('id'))->orderBy('paid_on')->orderBy('id')]);
        // M72.03 (batch 42): money I was given ahead at a brick kiln; what I still owe is written by the kiln's books.
        $add(['key' => 'brick_dadons', 'bn' => 'ভাটার কাজে আমাকে দেওয়া দাদন', 'en' => 'Money given to me ahead at a brick kiln', 'table' => 'loans', 'columns' => ['started_on', 'principal_paisa', 'status', 'ended_on'], 'money' => ['principal_paisa'],
            'query' => DB::table('loans')->where('kept_by', 'brick')->whereIn('party_id', $sewing())->whereIn('first_voucher_id', DB::table('vouchers')->where('status', 'posted')->select('id'))->orderBy('started_on')->orderBy('id')->select(['started_on', 'principal_paisa', 'status', 'ended_on', 'id'])]);
        // M67.05 (batch 40): the same for a maker of a bakery.
        $add(['key' => 'baker_wage_runs', 'bn' => 'কারিগরের কাজে আমার মজুরি', 'en' => 'My wages as a maker', 'table' => 'baker_wage_runs', 'columns' => ['from_on', 'to_on', 'batches', 'work_paisa', 'hand_paisa', 'total_paisa', 'undone_at'], 'money' => ['work_paisa', 'hand_paisa', 'total_paisa'],
            'query' => DB::table('baker_wage_runs')->whereIn('party_id', $sewing())->orderBy('to_on')->orderBy('id')]);
        $add(['key' => 'baker_wage_payments', 'bn' => 'কারিগরের কাজে আমাকে দেওয়া টাকা', 'en' => 'Money given to me as a maker', 'table' => 'baker_wage_payments', 'columns' => ['paid_on', 'amount_paisa'], 'money' => ['amount_paisa'],
            'query' => DB::table('baker_wage_payments')->whereIn('party_id', $sewing())->whereIn('voucher_id', DB::table('vouchers')->where('voucher_type', 'baker_wage_pay')->where('status', 'posted')->select('id'))->orderBy('paid_on')->orderBy('id')]);
        // M79.11 (batch 26): my final settlement once it is approved, and papers given to me.
        $add(['key' => 'staff_leavings', 'bn' => 'আমার চাকরি শেষের হিসাব', 'en' => 'My final settlement', 'table' => 'staff_leavings', 'columns' => ['number', 'why', 'service_from', 'last_day', 'notice_on', 'earn_paisa', 'cut_paisa', 'advance_paisa', 'net_paisa', 'short_paisa', 'entry_date'], 'money' => ['earn_paisa', 'cut_paisa', 'advance_paisa', 'net_paisa', 'short_paisa'], 'query' => $mine('staff_leavings')->where('state', 'approved')]);
        $add(['key' => 'staff_certificates', 'bn' => 'আমাকে দেওয়া সনদ', 'en' => 'Certificates given to me', 'table' => 'staff_certificates', 'columns' => ['number', 'kind', 'language', 'state', 'name', 'post', 'from_day', 'to_day', 'work', 'texts', 'given_on'], 'query' => $mine('staff_certificates')->where('state', '<>', 'draft')]);
        // M33.04 (batch 21): what I had in my care, by my login or as an employee.
        $add(['key' => 'asset_assignments', 'bn' => 'আমার কাছে যা ছিল', 'en' => 'Things I had in my care', 'table' => 'asset_assignments', 'columns' => ['asset', 'from_at', 'to_at', 'state_given', 'state_back'],
            'query' => DB::table('asset_assignments')->join('assets', 'assets.id', '=', 'asset_assignments.asset_id')->where(fn ($q) => $q->whereIn('asset_assignments.membership_id', DB::table('memberships')->where('user_id', $id)->select('id'))
                ->orWhereIn('asset_assignments.party_id', DB::table('employees')->whereIn('membership_id', DB::table('memberships')->where('user_id', $id)->select('id'))->select('party_id')))
                ->orderBy('asset_assignments.from_at')->orderBy('asset_assignments.id')->select('asset_assignments.*', 'assets.name as asset')]);
        $add(['key' => 'shop_reviews', 'bn' => 'আমার রিভিউ', 'en' => 'My reviews', 'table' => 'shop_reviews', 'columns' => ['shown_name', 'district', 'stars', 'body', 'written_at', 'changed_at', 'answer', 'hidden_at', 'hidden_reason', 'decision_note'],
            'query' => DB::table('shop_reviews')->where('user_id', $id)->orderBy('written_at')->orderBy('id')]);
        $add(['key' => 'seller_ratings', 'bn' => 'বিক্রেতাকে দেওয়া আমার তারা', 'en' => 'My stars for sellers', 'table' => 'seller_ratings', 'columns' => ['as_described', 'sending', 'talking', 'created_at'],
            'query' => DB::table('seller_ratings')->where('user_id', $id)->orderBy('created_at')->orderBy('id')]);
        $add(['key' => 'wishlist', 'bn' => 'আমার পছন্দের তালিকা', 'en' => 'My saved products', 'table' => 'wishlist_items', 'columns' => ['name', 'slug', 'price_paisa', 'created_at'], 'money' => ['price_paisa'],
            'query' => DB::table('wishlist_items')->where('user_id', $id)->orderBy('created_at')->orderBy('id')]);
        $add(['key' => 'price_offers', 'bn' => 'আমার দরদাম', 'en' => 'My price offers', 'table' => 'price_offers', 'drop' => ['quotation_id'],
            'query' => DB::table('price_offers')->where('user_id', $id)->orderBy('opened_at')->orderBy('id')]);
        $add(['key' => 'coupon_uses', 'bn' => 'আমার ব্যবহার করা কুপন', 'en' => 'Coupons I used', 'table' => 'coupon_uses', 'columns' => ['code', 'off_paisa', 'state', 'created_at'], 'money' => ['off_paisa'],
            'query' => DB::table('coupon_uses')->join('coupons', 'coupons.id', '=', 'coupon_uses.coupon_id')->where('coupon_uses.user_id', $id)->orderBy('coupon_uses.created_at')->orderBy('coupon_uses.id')
                ->select(['coupons.code', 'coupon_uses.off_paisa', 'coupon_uses.state', 'coupon_uses.created_at', 'coupon_uses.id'])]);
        $add(['key' => 'ai_questions', 'bn' => 'হিসাব নিয়ে আমার প্রশ্ন', 'en' => 'My questions about the books', 'table' => 'ai_questions', 'columns' => ['question', 'tool', 'rating', 'rating_note', 'created_at'],
            'query' => DB::table('ai_questions')->where('user_id', $id)->orderBy('created_at')->orderBy('id')]);
        $add(['key' => 'consents', 'bn' => 'সম্মতি', 'en' => 'Consents', 'table' => 'consents',
            'query' => DB::table('consents')->where('user_id', $id)->orderBy('created_at')->orderBy('id')]);
        $add(['key' => 'devices', 'bn' => 'ডিভাইস', 'en' => 'Devices', 'table' => 'user_devices',
            'query' => DB::table('user_devices')->where('user_id', $id)->orderBy('signed_in_at')->orderBy('id')]);

        if (Schema::hasTable('memberships')) {
            $add(['key' => 'memberships', 'bn' => 'যেসব ব্যবসায় আছি', 'en' => 'Memberships', 'table' => 'memberships',
                'columns' => ['business_name', 'role_bn', 'role_en', 'status', 'joined_at', 'removed_at', 'created_at'],
                'query' => DB::table('memberships as m')->join('businesses as b', 'b.id', '=', 'm.business_id')->leftJoin('roles as r', 'r.id', '=', 'm.role_id')
                    ->where('m.user_id', $id)->orderBy('m.created_at')->orderBy('m.id')
                    ->select(['b.name as business_name', 'r.name_bn as role_bn', 'r.name_en as role_en', 'm.status', 'm.joined_at', 'm.removed_at', 'm.created_at', 'm.id'])]);
        }

        $add(['key' => 'businesses_owned', 'bn' => 'আমার ব্যবসা', 'en' => 'Businesses I own', 'table' => 'businesses',
            'columns' => ['name', 'type', 'district', 'upazila', 'status', 'created_at', 'note'],
            'query' => DB::table('businesses')->where('owner_id', $id)->orderBy('created_at')->orderBy('id')
                ->select(['name', 'type', 'district', 'upazila', 'status', 'created_at', 'id'])
                ->selectRaw('? AS note', [__('data_exports.readme.business_separate', [], 'bn')])]);

        if (Schema::hasTable('notifications') && Schema::hasColumn('notifications', 'user_id')) {
            $add(['key' => 'notifications', 'bn' => 'নোটিফিকেশন', 'en' => 'Notifications', 'table' => 'notifications',
                'query' => DB::table('notifications')->where('user_id', $id)
                    ->where('created_at', '>=', $now->subDays((int) ExportSettings::get('notifications_days')))->orderBy('created_at')->orderBy('id')]);
        }

        if (Schema::hasTable('ai_calls') && Schema::hasColumn('ai_calls', 'user_id')) {
            $add(['key' => 'ai_requests', 'bn' => 'AI অনুরোধ', 'en' => 'AI requests', 'table' => 'ai_calls',
                'query' => DB::table('ai_calls')->where('user_id', $id)
                    ->where('created_at', '>=', $now->subDays((int) ExportSettings::get('ai_days')))->orderBy('created_at')->orderBy('id')]);
        }

        if (Schema::hasTable('feedback')) {
            $add(['key' => 'feedback', 'bn' => 'মতামত', 'en' => 'Feedback', 'table' => 'feedback',
                'drop' => ['internal_note', 'assigned_to', 'diagnostics', 'updated_by'],
                'query' => DB::table('feedback')->where('user_id', $id)->orderBy('created_at')->orderBy('id')]);
        }

        $add(['key' => 'security_events', 'bn' => 'নিরাপত্তার ঘটনা', 'en' => 'Security events', 'table' => 'audit_logs',
            'columns' => ['created_at', 'event', 'summary', 'ip', 'user_agent'],
            'query' => DB::table('audit_logs')->whereNull('business_id')
                ->where(fn (Builder $q) => $q->where('actor_user_id', $id)->orWhere('subject_id', $id))
                ->orderBy('created_at')->orderBy('id')
                ->select(['created_at', 'event', 'summary', 'ip', 'user_agent', 'id'])]);

        $add(['key' => 'deletion_requests', 'bn' => 'অ্যাকাউন্ট মোছার অনুরোধ', 'en' => 'Deletion requests', 'table' => 'deletion_requests',
            'query' => DB::table('deletion_requests')->where('user_id', $id)->orderBy('requested_at')->orderBy('id')]);
        $add(['key' => 'data_requests', 'bn' => 'তথ্যের অনুরোধ', 'en' => 'Data requests', 'table' => 'data_requests',
            'drop' => ['handled_by'],
            'query' => DB::table('data_requests')->where('user_id', $id)->orderBy('created_at')->orderBy('id')]);

        if (Schema::hasTable('parties') && Schema::hasColumn('parties', 'linked_user_id')) {
            $add(['key' => 'linked_parties', 'bn' => 'আমার সাথে যুক্ত পক্ষ', 'en' => 'Parties linked to me', 'table' => 'parties',
                'columns' => ['business_name', 'status'],
                'query' => DB::table('parties as p')->join('businesses as b', 'b.id', '=', 'p.business_id')
                    ->where('p.linked_user_id', $id)->orderBy('b.name')->orderBy('p.id')
                    ->select(['b.name as business_name', 'p.status', 'p.id'])]);
        }

        return $sets;
    }

    /** Output headings of a set (after cleaning), with JSON columns opened into one column per key. */
    public static function headings(array $set, string $scope, array $jsonKeys): array
    {
        $empty = array_fill_keys($set['columns'], null);
        $clean = self::clean($set, $empty, $scope);
        $out = [];

        foreach (array_keys($clean) as $column) {
            if (isset($jsonKeys[$column])) {
                foreach ($jsonKeys[$column] as $key) {
                    $out[] = $column.'.'.$key;
                }

                if ($jsonKeys[$column] === []) {
                    $out[] = $column;
                }

                continue;
            }

            $out[] = $column;
        }

        return $out;
    }

    /**
     * Keys found in the JSON object columns of a set's base table, for the
     * Excel and CSV headings (PostgreSQL; elsewhere each JSON column stays
     * one column). @return array<string, list<string>>
     */
    public static function jsonKeys(array $set): array
    {
        $out = [];

        foreach (self::typesOf($set['table']) as $column => $type) {
            if (! in_array($type, ['json', 'jsonb'], true) || ! in_array($column, $set['columns'], true) || in_array($column, $set['drop'], true)) {
                continue;
            }

            $out[$column] = [];

            if (DB::getDriverName() !== 'pgsql') {
                continue;
            }

            $base = clone $set['query'];
            $alias = self::alias($base);
            $col = $alias !== null ? $alias.'.'.$column : $column;
            $keys = DB::query()->fromSub(
                $base->reorder()->select([])->selectRaw("CASE WHEN jsonb_typeof(({$col})::jsonb) = 'object' THEN ({$col})::jsonb ELSE '{}'::jsonb END AS j"),
                'x'
            )->selectRaw('DISTINCT jsonb_object_keys(x.j) AS k')->pluck('k')->map(fn ($k) => (string) $k)->sort()->values()->all();
            $out[$column] = $keys;
        }

        return $out;
    }

    /**
     * One database row made safe and plain for the copy.
     *
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    public static function clean(array $set, array $row, string $scope): array
    {
        $table = (string) $set['table'];
        $never = (array) ExportSettings::get('never_columns');
        $reveal = (array) data_get(ExportSettings::get('reveal'), $scope, []);
        $types = self::typesOf($table);
        $kept = [];

        // Sensitive fields shown whole in this copy: decrypt when only the encrypted column is left.
        foreach (SensitiveFields::for($table) as $field => $spec) {
            if (! in_array($table.'.'.$field, $reveal, true)) {
                continue;
            }

            $value = $row[$field] ?? null;
            $enc = $row[$spec['enc_column']] ?? null;

            if (($value === null || $value === '') && is_string($enc) && $enc !== '') {
                try {
                    $value = SensitiveData::decrypt($enc);
                } catch (Throwable) {
                    $value = null;
                }
            }

            if (array_key_exists($field, $row) || array_key_exists($spec['enc_column'], $row)) {
                $kept[$field] = $value;
            }
        }

        // Batch 32: words of a home are kept encrypted; the owner's own copy shows them.
        foreach (\App\Modules\Home\Support\HomeWords::COLUMNS[$table] ?? [] as $column) {
            isset($row[$column]) && $row[$column] = \App\Modules\Home\Support\HomeWords::show((string) $row[$column]);
        }

        $row = SensitiveFields::forExport($table, $row, false);

        foreach ($kept as $field => $value) {
            $row[$field] = $value;
        }

        $out = [];

        foreach ($row as $column => $value) {
            $column = (string) $column;

            if (in_array($column, $never, true) || in_array($column, (array) $set['drop'], true)
                || str_ends_with($column, '_hash') || str_ends_with($column, '_enc') || $column === 'id' && ! in_array('id', $set['columns'], true)) {
                continue;
            }

            if (in_array($column, (array) ($set['last4'] ?? []), true)) {
                $out[$column] = $value === null || $value === '' ? $value : SensitiveFields::mask('nid', (string) $value);

                continue;
            }

            if (in_array($column, (array) $set['money'], true) || str_ends_with($column, '_paisa')) {
                $out[preg_replace('/_paisa$/', '', $column)] = $value === null ? null : self::taka($value);

                continue;
            }

            $out[$column] = self::plain($value, $types[$column] ?? null);
        }

        return $out;
    }

    /**
     * Row for Excel and CSV: JSON columns opened into one column per key, in heading order.
     *
     * @param  array<string, mixed>  $clean
     * @return list<mixed>
     */
    public static function flat(array $clean, array $headings): array
    {
        $flat = [];

        foreach ($clean as $column => $value) {
            if (is_array($value) && ! array_is_list($value)) {
                foreach ($value as $key => $inner) {
                    $flat[$column.'.'.$key] = is_array($inner) ? json_encode($inner, JSON_UNESCAPED_UNICODE) : $inner;
                }

                $flat[$column] = json_encode($value, JSON_UNESCAPED_UNICODE);

                continue;
            }

            $flat[$column] = is_array($value) ? json_encode($value, JSON_UNESCAPED_UNICODE) : $value;
        }

        return array_map(fn ($h) => $flat[$h] ?? null, $headings);
    }

    /** 2776600 → "27766.00" (exact, no float). */
    public static function taka(mixed $paisa): string
    {
        $p = (int) $paisa;
        $sign = $p < 0 ? '-' : '';
        $p = abs($p);

        return $sign.intdiv($p, 100).'.'.str_pad((string) ($p % 100), 2, '0', STR_PAD_LEFT);
    }

    /** Count of rows a set will write. */
    public static function count(array $set): int
    {
        $q = clone $set['query'];

        return (int) DB::query()->fromSub($q->reorder(), 'c')->count();
    }

    private static function plain(mixed $value, ?string $type): mixed
    {
        if ($value === null) {
            return null;
        }

        $type = $type === null ? null : strtolower($type);

        if (in_array($type, ['json', 'jsonb'], true) && is_string($value)) {
            $decoded = json_decode($value, true);

            return json_last_error() === JSON_ERROR_NONE ? $decoded : $value;
        }

        if ($type !== null && (str_starts_with($type, 'timestamp') || $type === 'datetime')) {
            try {
                return CarbonImmutable::parse((string) $value, 'UTC')->setTimezone('Asia/Dhaka')->toIso8601String();
            } catch (Throwable) {
                return (string) $value;
            }
        }

        if ($type === 'date' && is_string($value)) {
            return substr($value, 0, 10);
        }

        if (is_bool($value) || in_array($type, ['bool', 'boolean'], true)) {
            return (bool) $value;
        }

        return $value;
    }

    /** @return array<string, string> column => type name */
    private static function typesOf(string $table): array
    {
        if (! array_key_exists($table, self::$types)) {
            $types = [];

            try {
                foreach (Schema::getColumns($table) as $column) {
                    $types[(string) $column['name']] = (string) ($column['type_name'] ?? $column['type'] ?? '');
                }
            } catch (Throwable) {
                $types = [];
            }

            self::$types[$table] = $types;
        }

        return self::$types[$table];
    }

    /** @return list<string> */
    private static function columns(string $table): array
    {
        return Schema::hasTable($table) ? Schema::getColumnListing($table) : [];
    }

    private static function orderColumn(string $table): string
    {
        foreach (['created_at', 'entry_date', 'id'] as $column) {
            if (Schema::hasColumn($table, $column)) {
                return $column;
            }
        }

        return 'id';
    }

    /** "vouchers as v" → "v"; a plain table → null. */
    private static function alias(Builder $q): ?string
    {
        $from = (string) $q->from;

        return preg_match('/\s+as\s+(\w+)$/i', $from, $m) ? $m[1] : null;
    }
}
