<?php

namespace App\Modules\Ledger\Support;

use App\Models\Account;
use App\Models\Business;
use App\Support\Audit\Audit;
use Illuminate\Support\Facades\DB;

/**
 * System accounts that only some businesses need: made the first time a
 * module asks for one, the same way BusinessBooks makes a template row. They
 * are left out of the chart templates (ChartTemplates), so a business that
 * never buys in instalments or keeps no vehicles has no empty account.
 *
 *     SystemAccounts::ensure($business, '2120');   // the Account
 *
 *   2120 কিস্তির দেনা        what is still owed on things bought in instalments (M13.10), by party
 *   4950 গাড়ির দৈনিক জমা   income from the daily deposit of drivers (M38), by vehicle
 *   4960 গাড়ির জমায় ছাড়    what drivers are let off: income goes down on a line of its own (M38.04)
 *   5950 অনাদায়ী পাওনা      dues of drivers that will never come: an expense (M38.04)
 *   2130 HisabDali-র পাওনা    the fee buyers of a service paid to the provider for HisabDali: never the provider's income (M81.11, batch 23)
 *   4970 সেবার বিলে ছাড়       what buyers of a service are let off, by job card (M81.11, batch 23)
 *
 *   2140 জামানত (ফেরত দিতে হবে) security deposits of who rented a vehicle: owed back, never income (M39.01, batch 24), by party
 *   4951 গাড়ি ভাড়ার আয়     bills of rented vehicles (M39.03), by vehicle and booking
 *   4952 ট্রিপের ভাড়া         freight and fares of trips (M39.04), by vehicle and trip
 *   5955 দুর্ঘটনা ও জরিমানা   what an accident, a fine or a case costs (M37.06), by vehicle
 *   5960 দুর্ঘটনার টাকা ফেরত   the part a driver, an insurer or the other side bears: that cost goes down on a line of its own (M37.06), by vehicle
 *
 *   1490 জমা অবচয়             what assets have lost in value since they were bought; stands below zero beside the cost (M33.05, batch 25), by asset
 *   5970 অবচয়                 the loss in value of a period (M33.05), by asset
 *   4980, 5975 সম্পদ বিক্রির লাভ, ক্ষতি   the price against the value left in the books (M33.05), by asset
 *   4985 পশু ও মাছ বিক্রি, 4986 দুধ, ডিম ও অন্যান্য উৎপাদন   income of animals and fish (M30.02), by animal or pond and batch
 *   5980 পশু ও মাছ কেনা, 5981 পশু ও মাছের খাবার, 5982 পশু ও মাছের চিকিৎসা   their costs (M30.02); headings of the expense form too
 *
 * 4950 to 4999 and 5950 to 5999 lie outside the ranges of own headings and of the admin's default
 * headings, so they can never meet one. [To confirm with the accountant, G4.]
 * Added by hand (batch 21).
 */
final class SystemAccounts
{
    /** code => [name bn, name en, type, subtype, needs a party, after which account it is listed, is it a heading of the income or expense form] */
    private const ROWS = [
        '2120' => ['কিস্তির দেনা', 'Instalments payable', 'liability', 'loan', true, '2100'],
        '2130' => ['HisabDali-র পাওনা (ক্রেতার সার্ভিস ফি)', 'Owed to HisabDali (fee of service buyers)', 'liability', 'payable', false, '2120'],
        '2140' => ['জামানত (ফেরত দিতে হবে)', 'Security deposits held', 'liability', 'payable', true, '2130'],
        '1490' => ['জমা অবচয়', 'Accumulated depreciation', 'asset', 'fixed_asset', false, '1400'],
        '4950' => ['গাড়ির দৈনিক জমা', 'Daily deposits of vehicles', 'income', 'income', false, '4090'],
        '4951' => ['গাড়ি ভাড়ার আয়', 'Vehicle rent', 'income', 'income', false, '4950'],
        '4952' => ['ট্রিপের ভাড়া', 'Freight and fares of trips', 'income', 'income', false, '4951'],
        '4960' => ['গাড়ির জমায় ছাড়', 'Daily deposits let off', 'income', 'contra_income', false, '4900'],
        '4970' => ['সেবার বিলে ছাড়', 'Service bills let off', 'income', 'contra_income', false, '4900'],
        '4980' => ['সম্পদ বিক্রির লাভ', 'Gain on sale of assets', 'income', 'income', false, '4090'],
        '4985' => ['পশু, মুরগি ও মাছ বিক্রি', 'Sale of animals, poultry and fish', 'income', 'income', false, '4020', true],
        '4986' => ['দুধ, ডিম ও অন্যান্য উৎপাদন বিক্রি', 'Sale of milk, eggs and other produce', 'income', 'income', false, '4020', true],
        '5950' => ['অনাদায়ী পাওনা (আদায়-অযোগ্য)', 'Bad debts', 'expense', 'expense', false, '5220'],
        '5955' => ['গাড়ির দুর্ঘটনা ও জরিমানা', 'Vehicle accidents and fines', 'expense', 'expense', false, '5220'],
        '5960' => ['দুর্ঘটনা ও জরিমানার টাকা আদায়', 'Accident costs recovered', 'expense', 'contra_expense', false, '5955'],
        '5970' => ['অবচয়', 'Depreciation', 'expense', 'expense', false, '5290'],
        '5975' => ['সম্পদ বিক্রির ক্ষতি', 'Loss on sale of assets', 'expense', 'expense', false, '5970'],
        '5980' => ['পশু, বাচ্চা ও পোনা কেনা', 'Animals, chicks and fry bought', 'expense', 'expense', false, '5100', true],
        '5981' => ['পশু ও মাছের খাবার', 'Feed of animals and fish', 'expense', 'expense', false, '5100', true],
        '5982' => ['পশু ও মাছের চিকিৎসা', 'Medicine and treatment of animals and fish', 'expense', 'expense', false, '5100', true],
    ];

    public static function ensure(Business|string $business, string $code): Account
    {
        $id = $business instanceof Business ? (string) $business->getKey() : $business;
        $find = fn () => Account::withoutGlobalScope('business')->where('business_id', $id)->where('code', $code)->first();

        return $find() ?? DB::transaction(function () use ($id, $code, $find) {
            $business = Business::query()->whereKey($id)->lockForUpdate()->firstOrFail();

            if (! Account::withoutGlobalScope('business')->where('business_id', $id)->exists()) {
                BusinessBooks::setUp($business);
            }

            if ($have = $find()) {
                return $have;
            }

            [$bn, $en, $type, $subtype, $party, $after, $heading] = (self::ROWS[$code] ?? throw new \InvalidArgumentException("No system account {$code}")) + [6 => false];
            $like = Account::withoutGlobalScope('business')->where('business_id', $id)->where('code', $after)->first();

            $account = new Account(['name_bn' => $bn, 'name_en' => $en]);
            $account->forceFill([
                'business_id' => $id,
                'code' => $code,
                'account_type' => $type,
                'subtype' => $subtype,
                'parent_id' => null,
                'normal_balance' => Account::normalBalanceFor($type, $subtype),
                'is_payment_account' => false,
                'is_category' => $heading,
                'is_system' => true,
                'requires_party' => $party,
                'template_code' => $code,
                'template_key' => $like?->template_key,
                'sort' => (int) $like?->sort + 5,
            ])->save();

            Audit::record('core.ledger.account.created', $account,
                summary: __('ledger.audit.system_account', ['code' => $code, 'name' => $bn], 'bn'), meta: ['source' => 'system', 'code' => $code], business: $business);

            return $account;
        });
    }
}
