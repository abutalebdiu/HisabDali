<?php

namespace App\Modules\Policies\Database\Seeders;

use App\Modules\Policies\Models\HelpArticle;
use Illuminate\Database\Seeder;

/**
 * The help articles the website's help page lists today (site.help.topics
 * in lang/bn|en/site.php): six topics, three articles each, same titles in
 * the same order, published, so HelpArticles::topics() gives the site the
 * same list. The texts are short starting texts for the HisabDali admin to
 * improve at /admin/help_articles. Running it again changes nothing already
 * there (matched by topic and Bangla title).
 */
class HelpArticleSeeder extends Seeder
{
    /** md5 of the Bangla and English text of articles that were corrected on 30 December 2026: password, trial, bKash, SMS packs. */
    private const OLD = ['af50bb1399e8f275045791a8f4a3ba5f', '22fa66c11361ec6688aeb257f30dc08a', '5d4eec6daf87643e34047c75d4e62bda', 'ed76d92b5dd21977db2b0068de806dc0'];

    public function run(): void
    {
        foreach (self::articles() as $row) {
            $exists = HelpArticle::query()
                ->where('category', $row['category'])
                ->where('title_bn', $row['title_bn'])
                ->exists();

            if (! $exists) {
                HelpArticle::create($row + ['status' => HelpArticle::PUBLISHED]);
            }

            // A first text that was not true, still as it was seeded: corrected in its place. What an admin wrote stays.
            HelpArticle::query()->where('category', $row['category'])->where('title_bn', $row['title_bn'])->whereNull('updated_by')->get()
                ->filter(fn (HelpArticle $a) => in_array(md5($a->body_bn.$a->body_en), self::OLD, true))
                ->each(fn (HelpArticle $a) => $a->update(['body_bn' => $row['body_bn'], 'body_en' => $row['body_en']]));
        }
    }

    /** @return list<array{category: string, sort: int, title_bn: string, title_en: string, body_bn: string, body_en: string}> */
    public static function articles(): array
    {
        $texts = [
            'getting_started' => [
                ['নিজের মোবাইল নম্বর দিয়ে অ্যাকাউন্ট খুলুন। নম্বরে একটা কোড আসবে, সেটা লিখে নম্বর যাচাই করুন, তারপর একটা পাসওয়ার্ড দিন।', 'Open an account with your own mobile number. A code comes to that number; enter it to confirm the number, then choose a password.'],
                ['অ্যাকাউন্ট খোলার পর ব্যবসার নাম আর ধরন দিন। একটা অ্যাকাউন্টে একাধিক ব্যবসা রাখা যায়, প্রতিটার হিসাব আলাদা থাকে।', 'After opening the account, give the business a name and type. One account can hold more than one business, each with its own books.'],
                ['পাতার উপরের ভাষা বোতাম দিয়ে বাংলা বা ইংরেজি বাছুন। আপনার লেখা হিসাব যেমন আছে তেমনই থাকে, শুধু পাতার লেখা বদলায়।', 'Use the language button at the top of the page to pick Bangla or English. Your records stay as they are; only the page text changes.'],
            ],
            'sales' => [
                ['নতুন বিক্রিতে পণ্য, পরিমাণ আর দাম দিন। নগদ না হলে পার্টি বাছুন, বাকি টাকা তার হিসাবে যোগ হবে।', 'In a new sale, enter the items, quantity and price. If it is not cash, pick the party and the unpaid amount is added to their account.'],
                ['পার্টির পাতায় গিয়ে টাকা পাওয়া লিখুন। কত টাকা পেলেন আর কীভাবে (নগদ, bKash বা অন্য) দিন; বাকি সঙ্গে সঙ্গে কমে যাবে।', 'Open the party and record the payment received: the amount and how it was paid (cash, bKash or other). The due goes down at once.'],
                ['পার্টির পাতা থেকে বাকির তাগাদা SMS পাঠানো যায়। SMS যায় আপনার ব্যবসার SMS প্যাক থেকে; প্যাকে SMS না থাকলে আগে প্যাক কিনুন।', 'You can send a due reminder SMS from the party page. It is taken from your business SMS pack; buy a pack first if it is empty.'],
            ],
            'stock' => [
                ['পণ্যের তালিকায় নতুন পণ্য যোগ করুন: নাম, একক, কেনা ও বেচার দাম। চাইলে শুরুর স্টকও দিন।', 'Add a new item to the item list: name, unit, buying and selling price. You can also give the opening stock.'],
                ['প্রতিটা পণ্যের একটা মূল একক থাকে, যেমন কেজি বা পিস। বস্তা বা ডজনের মতো বড় একক কত মূল এককের সমান, তা একবার বলে দিলে হিসাব নিজে থেকে হয়।', 'Each item has a base unit such as kg or piece. Say once how many base units a bigger unit such as a sack or dozen holds, and the counts follow.'],
                ['দোকানে গুনে দেখা পরিমাণ লিখে স্টক মেলান। খাতার সঙ্গে না মিললে পার্থক্যটা কারণসহ আলাদা লেখা হয়।', 'Enter the quantity you counted in the shop to match the stock. If it differs from the books, the difference is recorded with a reason.'],
            ],
            'agri' => [
                ['জমির নাম, পরিমাণ আর এলাকা দিয়ে জমি যোগ করুন। প্রতিটা জমির খরচ আর ফলন আলাদা দেখা যায়।', 'Add a plot with its name, size and area. Costs and harvest are shown for each plot separately.'],
                ['জমিতে কোন ফসল কবে লাগালেন, তা দিয়ে মৌসুম শুরু করুন। মৌসুম শেষে মোট খরচ, ফলন আর লাভ-ক্ষতি দেখা যায়।', 'Start a season with the crop and the planting date. At the end of the season you see the total cost, harvest and profit or loss.'],
                ['মৌসুমে কাজ করা লোকের মজুরি লিখুন: কতজন, কত দিন, দৈনিক কত টাকা। বাকি মজুরিও আলাদা দেখা যায়।', 'Record wages for the season: how many people, how many days and the daily rate. Unpaid wages are shown separately.'],
            ],
            'account' => [
                ['লগআউট করে লগইন পাতায় "পাসওয়ার্ড ভুলে গেছেন?" চাপুন। আপনার নম্বরে আসা কোড লিখে নতুন পাসওয়ার্ড দিন।', 'Log out and choose "Forgot your password?" on the log in page. Enter the code sent to your number and choose a new password.'],
                ['লগইন পাতায় পাসওয়ার্ড ভুলে গেছি চাপুন। নম্বরে আসা কোড লিখে নতুন পাসওয়ার্ড দিন। এই SMS-এর খরচ হিসাবডালির।', 'On the sign-in page choose forgot password. Enter the code sent to your number and choose a new password. HisabDali pays for this SMS.'],
                ['কর্মীর মোবাইল নম্বর আর ভূমিকা দিয়ে আমন্ত্রণ পাঠান। কর্মী শুধু সেই কাজগুলো করতে পারে, যার অনুমতি আপনি দেন।', 'Invite a staff member with their mobile number and a role. Staff can do only what you allow.'],
            ],
            'billing' => [
                ['মাসিক fee চালু থাকলে প্রতিটা ব্যবসা আগে Trial-এ বিনা খরচে চলে, এরপর fee দিতে হয়; না দিলে নতুন লেখা বন্ধ থাকে, কিন্তু তথ্য থাকে। Fee চালু না থাকলে কিছু দিতে হয় না। কোনটা চলছে, প্যানেলের "ট্রায়াল ও ফি" পাতায় দেখা যায়।', 'While monthly fees are on, every business starts with a free trial and pays the fee after it; without it new entries stop, but your data stays. While fees are off you pay nothing. The "Trial and fee" page of the panel shows which it is.'],
                ['প্যানেলের "ট্রায়াল ও ফি" পাতা থেকে বিল খুলুন, দেখানো bKash নম্বরে টাকা পাঠান আর লেনদেনের নম্বর (TrxID) লিখুন। আমাদের লোক মিলিয়ে দেখলে টাকা জমা ধরা হয়।', 'Open the bill from the "Trial and fee" page of the panel, send the amount to the bKash number shown and enter the transaction ID (TrxID). It counts once our team has checked it.'],
                ['SMS পাঠাতে হিসাবডালি থেকে SMS প্যাক কিনতে হয়। প্যাকের SMS শুধু সেই ব্যবসার কাজে লাগে। অ্যাকাউন্টের কোড (OTP) প্যাক থেকে কাটে না।', 'To send SMS you buy an SMS pack from HisabDali. Its SMS are used for that business only. Account codes (OTP) are not taken from the pack.'],
            ],
        ];

        $topicsBn = trans('site.help.topics', [], 'bn');
        $topicsEn = trans('site.help.topics', [], 'en');
        $rows = [];

        foreach (HelpArticle::CATEGORIES as $t => $category) {
            foreach ($texts[$category] as $a => [$bodyBn, $bodyEn]) {
                $rows[] = [
                    'category' => $category,
                    'sort' => ($a + 1) * 10,
                    'title_bn' => $topicsBn[$t]['articles'][$a] ?? '',
                    'title_en' => $topicsEn[$t]['articles'][$a] ?? '',
                    'body_bn' => $bodyBn,
                    'body_en' => $bodyEn,
                ];
            }
        }

        return array_values(array_filter($rows, fn (array $row) => $row['title_bn'] !== '' && $row['title_en'] !== ''));
    }
}
