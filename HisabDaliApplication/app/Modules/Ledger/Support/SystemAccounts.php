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
 *   2150 অন্য মালিকের আয়ের ভাগ   what the other owners of a bus are owed of its income (M40.03, batch 26), by party; 5985 is that share as a cost of the business
 *   2160 আগাম নেওয়া টাকা        packages paid before the service was given (M42.03), by party; not income yet
 *   2170 বেতন থেকে কাটা কর, 2175 ভবিষ্য তহবিল, 2180 গ্র্যাচুইটি   kept back or set aside for employees (M79.10); the last two by party
 *   5986, 5987, 5988            the business's part of the provident fund, gratuity, and what is paid when somebody leaves (M79.10, M79.11)
 *   4953 বাসের টিকিট বিক্রি, 4954 ব্যাটারি চার্জের আয়   (M40.03, M40.04)
 *   4957 প্যাকেজের মেয়াদ শেষের আয়, 4958 মেম্বারশিপ কার্ডের ফি   (M42.03)
 *   5989 সেবায় ব্যবহার করা মাল   cosmetics out of the stock used on customers (M42.05)
 *   2160 also holds what customers of a travel agency pay before their journey (M44.03, batch 27)
 *   4955 ট্রাভেল প্যাকেজ বিক্রি, 4956 এয়ার টিকিট থেকে আয়, 4959 বুকিং ও টিকিট বাতিলের চার্জ   (M44.03, M44.04); 5990 টিকিটে লোকসান: sold below what the airline took
 *   5991 কাপড়ের ক্ষতিপূরণ      clothes a laundry lost or spoilt (M43.05, batch 27)
 *   1160 যাত্রার আগাম খরচ        what a travel agency pays for a group before it leaves (M44.05, batch 28), by group; 5961 to 5963 are those costs once the group travels, 5964 what is lost on a cancelled package
 *   1170 আটকে রাখা জামানত (পাওনা), 1175 টেন্ডার ও কাজের জামানত (ফেরত পাব)   kept back from a contractor's bills, and given as security (M45.05, batch 28), by party and project
 *   1180, 1185                  VAT and income tax that a client took off a contractor's bill; the accountant decides whether they stand here or at 5996 (M45.05)
 *   2190 কাজের আগাম (ক্লায়েন্টের টাকা)   paid by a client before the work, taken off the running bills (M45.05), by party
 *   4961 ঠিকাদারি কাজের বিল      running bills (M45.05), by project
 *   5992 সাইটের মালামাল, 5993 সাইটের যন্ত্র ও গাড়ি ভাড়া, 5994 সাইটের অন্যান্য খরচ   (M45.02, M45.04), by project; headings of the expense form too. Wages of a site stay on 5140.
 *   5995 ফেরত না পাওয়া জামানত, 5996 বিল থেকে কাটা VAT ও কর   (M45.05), by project
 *   1190 মার্কেটপ্লেস ও অনলাইন ওয়ালেটের টাকা   money standing at Upwork, Fiverr, Payoneer and the like, in taka at the rate it was booked with (M47.02, M47.03, batch 29); no payment account: what each wallet holds in its own money is kept by App\Modules\FreeMoney
 *   4962 প্রকল্প ও ফ্রিল্যান্স কাজের আয়   invoices of a freelancer or an IT agency (M47.02), by project
 *   4963, 5997                  gained and lost on the rate of foreign money (M47.02)
 *   4964 রপ্তানি আয়ের প্রণোদনা     cash incentive on foreign earnings, a heading of the income form (M47.02)
 *   5998 মার্কেটপ্লেসের ফি, 5999 টাকা তোলার ও পাঠানোর ফি   apart from each other (M47.03), by project where there is one
 *   5976 টিম ও সাব-কন্ট্রাক্টরের পারিশ্রমিক   (M47.04), by project; 5977 ডোমেইন, হোস্টিং ও সফটওয়্যার   a heading of the expense form too (M47.05)
 *   5965 বাইরে করানো ছাপার কাজ (M46.05), 5966 ছাপায় লাগা কাগজ ও কালি (M46.04)   by job
 *   3050 ফান্ডের মধ্যে টাকা সরানো   between two funds of a mosque (M48.05, batch 30): both sides stand here, each with its fund, so the whole is always 0 and no cash account moves
 *   4971 দান, 4972 মাসিক চাঁদা, 4973 দানবাক্স, 4974 যাকাত ও ফিতরা   given to a mosque (M48.02), by fund; 4975 ওয়াকফ সম্পত্তির আয়   a heading of the income form (M48.07)
 *   5978 যাকাত ও সাহায্য দেওয়া, 5979 মসজিদ নির্মাণ ও সংস্কার, 5984 মাহফিল ও অনুষ্ঠান   headings of the expense form (M48.04). Pay of the imam, muazzin and khadem stays on 5140 and 2020 (M48.03).
 *   2200 সদস্যদের সঞ্চয়   what an association owes its members (M49.02), by party; 3060 সদস্যদের শেয়ার   their shares (M49.01), by party
 *   4976 সদস্যদের ঋণের সার্ভিস চার্জ (M49.03), 4977 ভর্তি ফি (M49.01), 4978 জরিমানা (M49.02)
 *   2210 লভ্যাংশ দেওয়ার বাকি   profit shared out to members and not paid yet (M49.05, batch 31), by party; 2220 সমবায় উন্নয়ন তহবিলে জমা দিতে হবে   the part a registered cooperative owes that fund
 *   3070 সংরক্ষিত তহবিল, 3080 কুঋণের তহবিল, 3090 উপ-আইনের অন্য তহবিল   parts of the profit an association keeps back (M49.05)
 *   4979 ফ্ল্যাটের সার্ভিস চার্জ, 4981 ফ্ল্যাট থেকে অন্য আদায়, 4982 রিজার্ভ ফান্ডের চাঁদা   what flats pay (M50.02, M50.04), with the flat as asset
 *   4983 অনুদান, 4984 বিদেশি অনুদান   grants to a club, NGO or trust (M51.02); its gifts and subscriptions stand on 4971 and 4972
 *   5967 গার্ড ও পরিচ্ছন্নতা, 5968 লিফট ও জেনারেটর, 5969 ভবনের বড় মেরামত (M50.03, M50.04), 5971 অনুষ্ঠান ও কর্মসূচি, 5972 কর্মসূচিতে দেওয়া সাহায্য ও উপকরণ (M51.03)   headings of the expense form
 *   5980 পশু ও মাছ কেনা, 5981 পশু ও মাছের খাবার, 5982 পশু ও মাছের চিকিৎসা   their costs (M30.02); headings of the expense form too
 *
 *   1510 জমানো টাকা (DPS, FDR, সঞ্চয়পত্র)   what a person or family has put away (M52.03, batch 32), by operation; 4987 সঞ্চয়ের মুনাফা   what it earned; 5973 আয়কর ও উৎসে কর   tax kept back from it or paid
 *   4988 পরিবারের সদস্যের দেওয়া টাকা   what a member of a family put into the common purse, or paid from the own pocket (M53.02), by party when known
 *   4989 মাফ পাওয়া ধার, 5974 ফেরত না পাওয়া ধার   money borrowed that need not be given back, money lent that will not come back (M52.04)
 *
 *   2230 মেসের সদস্যদের হিসাব   the one account of each member with the mess (M54.04, batch 33), by party: what he put in or paid from his own pocket stands to his credit,
 *        his part of the month is taken off; below zero he owes the mess. 4991 সদস্যদের ভাগ   the other side of those parts: as large as the costs of the month, so a mess has no profit
 *
 *   4992 ভাড়াটিয়ার কাছ থেকে বিলের টাকা   electricity, gas, water, service charge and other lines on the bill of a tenant (M55.04, batch 34), by unit; the rent itself is 4050.
 *        2140 holds the advance of a tenant too (M55.05), by party and unit: owed back, never income. 5950 is also a rent that will never come
 *   5954 অনলাইন ট্রাভেল এজেন্টের কমিশন   a heading of the expense form too (M69.05, batch 41); the agent stands on 2010 with it, and on 1100 when it took the money of a guest
 *   5901 ইটের খরচ মজুদে গেল   the cost of bricks taken into the stock, with the season (M72.04, batch 43); goes back as cost of goods sold (5010) when they are sold
 *   4995 ছাত্রদের মাসিক বেতন ও ফি, 4996 পরীক্ষার ফি, 4997 ছাত্রদের অন্যান্য ফি   fees that came in at a school or a coaching centre (M73.02, M74.02), by guardian
 *   4998 রোগী দেখার ফি   visit fees of a doctor's chamber (M76.02, batch 44), without a name
 *   5944 কাজের জন্য বাইরে থেকে আনা পার্টস (M84.03, batch 47), by job card (operation): cost of goods, beside 5010 for parts out of the own stock
 *   4949 সার্ভিস চার্জ, 5945 রান্নায় লাগা কাঁচামাল (M82, batch 46): food that is thrown away goes to 5230; 1195 কোম্পানির কাছে ফেরত দেওয়া ওষুধ (M83.04, batch 46), by party, until the company gives money, goods or a no
 *   4999 টেস্টের আয়, 4990 পশু চিকিৎসার ফি, 5948 রেফার করা ডাক্তারের টাকা, 5949 ব্যবহৃত রিএজেন্ট ও কিট (M77, M78, batch 45)
 *   5946 বোর্ডিং ও খাবার, 5947 পরীক্ষা, বই ও পড়ার জিনিস   headings of the expense form of a school (M73.05)
 *   5951 কয়লা ও ভাটার জ্বালানি, 5952 ইটের মাটি   headings of the expense form too (M72.02, batch 42); coal out of the stock goes to 5951 by the voucher brick_use
 *   5956 বস্তা, সুতা ও প্যাকেট   a heading of the expense form too (M61.05, batch 37): sacks and thread of a rice mill or cold storage
 *   5983 হোল্ডিং ট্যাক্স ও খাজনা   a heading of the expense form too (M55.06, batch 34), by house
 *
 *   4993 কোম্পানির কমিশন ও বোনাস   what a company gives its dealer for the goods bought (M60.03, batch 36), by nobody; the company stands on the other side
 *
 *   4994 এজেন্ট ও রিচার্জের কমিশন   what bKash, Nagad and the like and the phone companies give an agent (M65.03, M65.04, batch 39). What customers put in or take out is never income: float and cash only change places
 *
 *   2240 ঋণদাতার টাকা (হাতে আছে)   money of a licensed lender that a cold storage only passes on to a farmer, or back to the lender (M61.04, batch 37), by party (the lender): never the storage's own loan or income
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
        '2150' => ['অন্য মালিকের আয়ের ভাগ (দিতে হবে)', 'Owed to other owners of vehicles', 'liability', 'payable', true, '2140'],
        '2160' => ['প্যাকেজের আগাম নেওয়া টাকা', 'Packages paid in advance', 'liability', 'payable', true, '2150'],
        '2170' => ['বেতন থেকে কাটা কর (জমা দিতে হবে)', 'Salary tax to be deposited', 'liability', 'payable', false, '2160'],
        '2175' => ['ভবিষ্য তহবিল (কর্মীদের পাওনা)', 'Provident fund of employees', 'liability', 'payable', true, '2170'],
        '2180' => ['গ্র্যাচুইটির জন্য রাখা', 'Gratuity set aside', 'liability', 'payable', true, '2175'],
        '1160' => ['যাত্রার আগাম খরচ', 'Paid ahead for journeys', 'asset', 'advance', false, '1130'],
        '1170' => ['বিল থেকে আটকে রাখা জামানত (পাব)', 'Retention held by clients', 'asset', 'advance', true, '1160'],
        '1175' => ['টেন্ডার ও কাজের জামানত (ফেরত পাব)', 'Security money given', 'asset', 'advance', true, '1170'],
        '1180' => ['বিল থেকে কাটা VAT', 'VAT taken off bills', 'asset', 'advance', false, '1175'],
        '1185' => ['বিল থেকে কাটা আয়কর (AIT)', 'Income tax taken off bills (AIT)', 'asset', 'advance', false, '1180'],
        '1190' => ['মার্কেটপ্লেস ও অনলাইন ওয়ালেটের টাকা', 'Money at marketplaces and online wallets', 'asset', 'advance', false, '1185'],
        '2190' => ['কাজের আগাম (ক্লায়েন্টের টাকা)', 'Advances of clients for work', 'liability', 'payable', true, '2180'],
        '2200' => ['সদস্যদের সঞ্চয়', 'Savings of members', 'liability', 'payable', true, '2190'],
        '2210' => ['লভ্যাংশ দেওয়ার বাকি', 'Shared profit to be paid', 'liability', 'payable', true, '2200'],
        '2220' => ['সমবায় উন্নয়ন তহবিলে জমা দিতে হবে', 'Owed to the cooperative development fund', 'liability', 'payable', false, '2210'],
        '3070' => ['সংরক্ষিত তহবিল', 'Reserve fund of the association', 'equity', 'equity', false, '3060'],
        '3080' => ['কুঋণের তহবিল', 'Fund for bad debts', 'equity', 'equity', false, '3070'],
        '3090' => ['উপ-আইনের অন্য তহবিল', 'Other funds of the bye-laws', 'equity', 'equity', false, '3080'],
        '3050' => ['ফান্ডের মধ্যে টাকা সরানো', 'Moved between funds', 'equity', 'equity', false, '3040'],
        '3060' => ['সদস্যদের শেয়ার', 'Shares of members', 'equity', 'equity', true, '3050'],
        '1490' => ['জমা অবচয়', 'Accumulated depreciation', 'asset', 'fixed_asset', false, '1400'],
        '4950' => ['গাড়ির দৈনিক জমা', 'Daily deposits of vehicles', 'income', 'income', false, '4090'],
        '4951' => ['গাড়ি ভাড়ার আয়', 'Vehicle rent', 'income', 'income', false, '4950'],
        '4952' => ['ট্রিপের ভাড়া', 'Freight and fares of trips', 'income', 'income', false, '4951'],
        '4953' => ['বাসের টিকিট বিক্রি', 'Bus tickets', 'income', 'income', false, '4952'],
        '4954' => ['ব্যাটারি চার্জের আয়', 'Battery charging', 'income', 'income', false, '4953'],
        '4957' => ['মেয়াদ শেষ প্যাকেজের আয়', 'Packages not used in time', 'income', 'income', false, '4090'],
        '4958' => ['মেম্বারশিপ কার্ডের ফি', 'Membership card fees', 'income', 'income', false, '4957'],
        '4955' => ['ট্রাভেল প্যাকেজ বিক্রি', 'Travel packages', 'income', 'income', false, '4090'],
        '4956' => ['এয়ার টিকিট থেকে আয়', 'Earned on air tickets', 'income', 'income', false, '4955'],
        '4959' => ['বুকিং ও টিকিট বাতিলের চার্জ', 'Charges for cancelled bookings and tickets', 'income', 'income', false, '4956'],
        '4961' => ['ঠিকাদারি কাজের বিল', 'Contract work', 'income', 'income', false, '4090'],
        '4962' => ['প্রকল্প ও ফ্রিল্যান্স কাজের আয়', 'Projects and freelance work', 'income', 'income', false, '4090'],
        '4963' => ['ডলারের দরে লাভ', 'Gained on exchange rates', 'income', 'income', false, '4962'],
        '4964' => ['বিদেশি আয়ের প্রণোদনা', 'Cash incentive on foreign earnings', 'income', 'income', false, '4963', true],
        '4971' => ['দান', 'Donations', 'income', 'income', false, '4020'],
        '4972' => ['মাসিক চাঁদা', 'Monthly subscriptions', 'income', 'income', false, '4971'],
        '4973' => ['দানবাক্স', 'Donation boxes', 'income', 'income', false, '4972'],
        '4974' => ['যাকাত ও ফিতরা', 'Zakat and fitra received', 'income', 'income', false, '4973'],
        '4975' => ['ওয়াকফ সম্পত্তির আয়', 'Income of waqf property', 'income', 'income', false, '4974', true],
        '4976' => ['সদস্যদের ঋণের সার্ভিস চার্জ', 'Service charge on loans of members', 'income', 'income', false, '4090'],
        '4977' => ['ভর্তি ফি', 'Admission fees', 'income', 'income', false, '4976'],
        '4978' => ['জরিমানা', 'Fines', 'income', 'income', false, '4977'],
        '4979' => ['ফ্ল্যাটের সার্ভিস চার্জ', 'Service charge of flats', 'income', 'income', false, '4978'],
        '4981' => ['ফ্ল্যাট থেকে অন্য আদায়', 'Other dues of flats', 'income', 'income', false, '4979'],
        '4982' => ['রিজার্ভ ফান্ডের চাঁদা', 'Paid into the reserve fund', 'income', 'income', false, '4981'],
        '4983' => ['অনুদান', 'Grants', 'income', 'income', false, '4982'],
        '4984' => ['বিদেশি অনুদান', 'Foreign grants', 'income', 'income', false, '4983'],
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
        '5985' => ['অন্য মালিকের আয়ের ভাগ', 'Income shared with other owners', 'expense', 'expense', false, '5290'],
        '5986' => ['ভবিষ্য তহবিলে মালিকের ভাগ', 'Provident fund, the business\'s part', 'expense', 'expense', false, '5140'],
        '5987' => ['গ্র্যাচুইটি', 'Gratuity', 'expense', 'expense', false, '5986'],
        '5988' => ['চাকরি শেষের পাওনা', 'Dues at the end of a job', 'expense', 'expense', false, '5987'],
        '5989' => ['সেবায় ব্যবহার করা মাল', 'Supplies used on customers', 'expense', 'expense', false, '5130'],
        '5990' => ['টিকিটে লোকসান', 'Loss on air tickets', 'expense', 'expense', false, '5290'],
        '5991' => ['হারানো বা নষ্ট কাপড়ের ক্ষতিপূরণ', 'Compensation for lost or spoilt clothes', 'expense', 'expense', false, '5290'],
        '5961' => ['প্যাকেজের টিকিট ও যাতায়াত', 'Packages: tickets and transport', 'expense', 'expense', false, '5130'],
        '5962' => ['প্যাকেজের হোটেল ও খাবার', 'Packages: hotels and food', 'expense', 'expense', false, '5961'],
        '5963' => ['প্যাকেজের ভিসা, গাইড ও অন্যান্য', 'Packages: visas, guides and other', 'expense', 'expense', false, '5962'],
        '5964' => ['বাতিল প্যাকেজে লোকসান', 'Lost on cancelled packages', 'expense', 'expense', false, '5963'],
        '5992' => ['সাইটের মালামাল', 'Materials for sites', 'expense', 'expense', false, '5130', true],
        '5993' => ['সাইটের যন্ত্র ও গাড়ি ভাড়া', 'Machines and transport hired for sites', 'expense', 'expense', false, '5992', true],
        '5994' => ['সাইটের অন্যান্য খরচ', 'Other costs of sites', 'expense', 'expense', false, '5993', true],
        '5995' => ['ফেরত না পাওয়া জামানত', 'Security money not returned', 'expense', 'expense', false, '5290'],
        '5996' => ['বিল থেকে কাটা VAT ও কর', 'VAT and tax taken off bills', 'expense', 'expense', false, '5995'],
        '5997' => ['ডলারের দরে ক্ষতি', 'Lost on exchange rates', 'expense', 'expense', false, '5996'],
        '5998' => ['মার্কেটপ্লেসের ফি', 'Marketplace fees', 'expense', 'expense', false, '5997'],
        '5999' => ['টাকা তোলা ও পাঠানোর ফি', 'Withdrawal and transfer fees', 'expense', 'expense', false, '5998'],
        '5976' => ['টিম ও সাব-কন্ট্রাক্টরের পারিশ্রমিক', 'Paid to team and subcontractors', 'expense', 'expense', false, '5140'],
        '5977' => ['ডোমেইন, হোস্টিং ও সফটওয়্যার', 'Domains, hosting and software', 'expense', 'expense', false, '5976', true],
        '5978' => ['যাকাত ও সাহায্য দেওয়া', 'Zakat and help given', 'expense', 'expense', false, '5160', true],
        '5979' => ['মসজিদ নির্মাণ ও সংস্কার', 'Building and repair of the mosque', 'expense', 'expense', false, '5978', true],
        '5984' => ['মাহফিল ও অনুষ্ঠান', 'Gatherings and events', 'expense', 'expense', false, '5979', true],
        '5967' => ['গার্ড ও পরিচ্ছন্নতা', 'Guards and cleaning', 'expense', 'expense', false, '5984', true],
        '5968' => ['লিফট ও জেনারেটর', 'Lift and generator', 'expense', 'expense', false, '5967', true],
        '5969' => ['ভবনের বড় মেরামত', 'Big repairs of the building', 'expense', 'expense', false, '5968', true],
        '5971' => ['অনুষ্ঠান ও কর্মসূচি', 'Events and programmes', 'expense', 'expense', false, '5969', true],
        '5972' => ['কর্মসূচিতে দেওয়া সাহায্য ও উপকরণ', 'Help and goods given in programmes', 'expense', 'expense', false, '5971', true],
        '1510' => ['জমানো টাকা (DPS, FDR, সঞ্চয়পত্র)', 'Savings (DPS, FDR, savings certificates)', 'asset', 'advance', false, '1400'],
        '4987' => ['সঞ্চয়ের মুনাফা', 'Profit on savings', 'income', 'income', false, '4090', true],
        '4988' => ['পরিবারের সদস্যের দেওয়া টাকা', 'Given by members of the family', 'income', 'income', false, '4987', true],
        '4989' => ['মাফ পাওয়া ধার', 'Borrowed money let off', 'income', 'income', false, '4988'],
        '5973' => ['আয়কর ও উৎসে কর', 'Income tax and tax at source', 'expense', 'expense', false, '5290', true],
        '5974' => ['ফেরত না পাওয়া ধার', 'Money lent that will not come back', 'expense', 'expense', false, '5973'],
        '2230' => ['মেসের সদস্যদের হিসাব', 'Accounts of the members of the mess', 'liability', 'payable', true, '2220'],
        '4991' => ['মেসের খরচে সদস্যদের ভাগ', 'Parts of members in the costs of the mess', 'income', 'income', false, '4989'],
        '4992' => ['ভাড়াটিয়ার কাছ থেকে বিলের টাকা', 'Bills collected from tenants', 'income', 'income', false, '4050'],
        '4993' => ['কোম্পানির কমিশন ও বোনাস', 'Commission and bonus of companies', 'income', 'income', false, '4020', true],
        '4994' => ['এজেন্ট ও রিচার্জের কমিশন', 'Commission of an agent and on recharge', 'income', 'income', false, '4090'],
        // Batch 40 (M68.04): what an event costs. Own people stay on 5140, the van on 5120.
        '5957' => ['অনুষ্ঠানের বাজার', 'Bazar for events', 'expense', 'expense', false, '5130', true],
        '5953' => ['বাবুর্চি ও ভাড়া করা দল', 'Cooks and hired teams', 'expense', 'expense', false, '5957', true],
        '5958' => ['অনুষ্ঠানে ভাড়া করা জিনিস', 'Things hired for events', 'expense', 'expense', false, '5953', true],
        '5959' => ['অনুষ্ঠানের অন্যান্য খরচ', 'Other costs of events', 'expense', 'expense', false, '5958', true],
        // Batch 41 (M69.05): what an online travel agent keeps of the price of a room.
        '5954' => ['অনলাইন ট্রাভেল এজেন্টের কমিশন', 'Commission of online travel agents', 'expense', 'expense', false, '5290', true],
        // Batch 42 (M72.02): what a brick kiln burns and digs. Wages stay on 5140, trucks on 5120.
        '5951' => ['কয়লা ও ভাটার জ্বালানি', 'Coal and fuel of a kiln', 'expense', 'expense', false, '5130', true],
        '5952' => ['ইটের মাটি', 'Soil for bricks', 'expense', 'expense', false, '5951', true],
        // Batch 43 (M72.04): what the bricks taken into the stock cost leaves the costs of the season, like 5900 for a crop. (M73, M74): fees; admission fees stand on 4977, donations on 4971, zakat on 4974, grants on 4983.
        '5901' => ['ইটের খরচ মজুদে গেল', 'Cost of bricks moved to stock', 'expense', 'contra_expense', false, '5900'],
        '4995' => ['ছাত্রদের মাসিক বেতন ও ফি', 'Monthly fees of students', 'income', 'income', false, '4090'],
        '4996' => ['পরীক্ষার ফি', 'Exam fees', 'income', 'income', false, '4995'],
        '4997' => ['ছাত্রদের অন্যান্য ফি', 'Other fees of students', 'income', 'income', false, '4996'],
        '4998' => ['রোগী দেখার ফি', 'Visit fees of a chamber', 'income', 'income', false, '4997'], // batch 44 (M76.02)
        '4999' => ['টেস্টের আয়', 'Income from tests', 'income', 'income', false, '4998'], // batch 45 (M77.02)
        '4990' => ['পশু চিকিৎসার ফি', 'Fees of a vet clinic', 'income', 'income', false, '4090'], // batch 45 (M78.02, M78.04)
        '5948' => ['রেফার করা ডাক্তারের টাকা', 'Money of referring doctors', 'expense', 'expense', false, '5290'], // batch 45 (M77.03)
        '5949' => ['ব্যবহৃত রিএজেন্ট ও কিট', 'Reagents and kits used', 'expense', 'expense', false, '5130'], // batch 45 (M77.04)
        '4949' => ['সার্ভিস চার্জ', 'Service charge', 'income', 'income', false, '4020'], // batch 46 (M82.05): on the bills of a restaurant
        '5945' => ['রান্নায় লাগা কাঁচামাল', 'Raw material of food sold', 'expense', 'cogs', false, '5010'], // batch 46 (M82.03)
        '5944' => ['কাজের জন্য বাইরে থেকে আনা পার্টস', 'Parts bought elsewhere for a job', 'expense', 'cogs', false, '5945', true], // batch 47 (M84.03): of a garage, by job card
        '1195' => ['কোম্পানির কাছে ফেরত দেওয়া ওষুধ', 'Medicine given back, waiting for the company', 'asset', 'advance', true, '1185'], // batch 46 (M83.04), by party
        '5946' => ['বোর্ডিং ও খাবার', 'Boarding and food', 'expense', 'expense', false, '5130', true],
        '5947' => ['পরীক্ষা, বই ও পড়ার জিনিস', 'Exams, books and things for lessons', 'expense', 'expense', false, '5946', true],
        '2240' => ['ঋণদাতার টাকা (হাতে আছে)', 'Money of lenders held', 'liability', 'payable', true, '2220'],
        '5956' => ['বস্তা, সুতা ও প্যাকেট', 'Sacks, thread and packing', 'expense', 'expense', false, '5160', true],
        '5983' => ['হোল্ডিং ট্যাক্স ও খাজনা', 'Holding tax and land tax', 'expense', 'expense', false, '5160', true],
        '5965' => ['বাইরে করানো ছাপার কাজ', 'Printing work done outside', 'expense', 'expense', false, '5130'],
        '5966' => ['ছাপায় লাগা কাগজ ও কালি', 'Paper and ink used in printing', 'expense', 'expense', false, '5965'],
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
