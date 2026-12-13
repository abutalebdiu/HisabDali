<?php

namespace App\Modules\Help\Database\Seeders;

use App\Models\User;
use App\Modules\Help\Models\AppHelpArticle;
use App\Modules\Help\Models\Feedback;
use App\Modules\Help\Support\HelpVersion;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * M01.07 Starting in-app help: published Bangla/English articles for the
 * pages people ask about most (selling on credit, part payment, collecting
 * dues, expenses, buying on credit, parties, stock, harvest, wages, sync,
 * login), the five-step "first_run" welcome tour of BR-M01.07-03, and — when
 * a user account already exists (local demo) — a few sample feedback
 * messages and one article vote for the admin inbox. Added by hand.
 *
 * Rows are matched by their key, so running it again changes nothing that
 * is already there; help.version moves on once when anything was added.
 */
class HelpSeeder extends Seeder
{
    public function run(): void
    {
        $added = 0;

        foreach ([...self::articles(), ...self::tour()] as $row) {
            if (AppHelpArticle::query()->where('key', $row['key'])->exists()) {
                continue;
            }

            $article = new AppHelpArticle($row);
            $article->forceFill([
                'status' => AppHelpArticle::PUBLISHED,
                'first_published_at' => now(),
            ])->save();
            $added++;
        }

        if ($added > 0) {
            HelpVersion::bump();
        }

        $this->sampleFeedback();
    }

    /** @return list<array<string, mixed>> */
    public static function articles(): array
    {
        $a = fn (string $key, string $screen, ?string $module, int $sort, string $titleBn, string $titleEn, string $bodyBn, string $bodyEn, ?string $video = null, ?int $seconds = null) => [
            'key' => $key, 'kind' => AppHelpArticle::ARTICLE, 'screen_key' => $screen, 'module_key' => $module, 'sort' => $sort,
            'title_bn' => $titleBn, 'title_en' => $titleEn, 'body_bn' => $bodyBn, 'body_en' => $bodyEn,
            'video_url' => $video, 'video_seconds' => $seconds,
        ];

        return [
            $a('sale.credit_or_part', 'PG-A39', 'core.sales', 10,
                'বাকিতে বা আংশিক টাকায় বিক্রি লিখবেন কীভাবে',
                'How to record a sale on credit or with part payment',
                "## ধাপগুলো\n\n1. নিচের **+** বোতাম চেপে **বিক্রি** বাছুন।\n2. ক্রেতা বাছুন। বাকিতে বিক্রি করলে ক্রেতার নাম দিতেই হবে।\n3. পণ্য, পরিমাণ আর দর লিখুন। মোট টাকা নিজে থেকে হিসাব হবে।\n4. **টাকা পেলাম** ঘরে যত টাকা এখন পেয়েছেন শুধু ততটুকু লিখুন। পুরো বাকি হলে ঘরটা খালি রাখুন।\n5. **সংরক্ষণ** চাপুন।\n\nযে টাকা পাননি সেটা ক্রেতার বাকি খাতায় যোগ হয়ে যায়। পরে টাকা পেলে **টাকা পেলাম** দিয়ে লিখুন।",
                "## Steps\n\n1. Tap the **+** button and choose **Sale**.\n2. Pick the customer. A sale on credit needs a customer.\n3. Enter the items, quantity and rate. The total is worked out for you.\n4. In **Amount received**, enter only what you got now. Leave it empty for a full credit sale.\n5. Tap **Save**.\n\nWhat you did not get is added to the customer's dues. When they pay later, record it with **Collection**."),
            $a('sale.collection', 'PG-A40', 'core.sales', 20,
                'বাকির টাকা পেলে কীভাবে লিখবেন',
                'How to record money received against dues',
                "ক্রেতা আগের বাকির টাকা দিলে **টাকা পেলাম** খুলুন।\n\n- ক্রেতা বাছুন। তার এখনকার বাকি উপরে দেখাবে।\n- যত টাকা পেলেন লিখুন। পুরো বাকি না দিলেও চলবে।\n- নগদ, বিকাশ বা ব্যাংক — কোথায় টাকা এলো বাছুন।\n\nসংরক্ষণ করলে বাকি কমে যায় আর ক্যাশবুকে টাকা যোগ হয়।",
                "When a customer pays old dues, open **Collection**.\n\n- Pick the customer. Their current dues show at the top.\n- Enter the amount you got. It need not be the full dues.\n- Choose where the money came in: cash, bKash or bank.\n\nSaving lowers the dues and adds the money to the cash book."),
            $a('ledger.expense', 'PG-A46', 'core.ledger', 10,
                'খরচ লিখবেন কীভাবে',
                'How to add an expense',
                "দোকান ভাড়া, বিদ্যুৎ বিল, গাড়ি ভাড়ার মতো খরচ লিখতে **+** চেপে **খরচ** বাছুন।\n\n1. খরচের খাত বাছুন, যেমন **ভাড়া** বা **পরিবহন**।\n2. টাকার পরিমাণ আর তারিখ দিন।\n3. কোথা থেকে টাকা গেল — নগদ না বিকাশ — বাছুন।\n4. চাইলে একটা ছোট নোট লিখুন।\n\nখাত না পেলে **নতুন খাত** দিয়ে বানিয়ে নিন। মাসের শেষে রিপোর্টে খাত অনুযায়ী খরচ দেখবেন।",
                "To record costs like shop rent, electricity or transport, tap **+** and choose **Expense**.\n\n1. Pick the expense head, such as **Rent** or **Transport**.\n2. Enter the amount and the date.\n3. Choose where the money went from: cash or bKash.\n4. Add a short note if you like.\n\nIf the head is missing, make one with **New head**. At month end the report shows costs by head."),
            $a('purchase.on_credit', 'PG-A43', 'core.purchase', 10,
                'বাকিতে মাল কিনলে কী লিখবেন',
                'Recording a purchase on credit',
                "মহাজন বা পাইকারের কাছ থেকে বাকিতে কিনলে **কেনা** খুলুন।\n\n- বিক্রেতা বাছুন। নতুন হলে সেখান থেকেই যোগ করুন।\n- পণ্য, পরিমাণ আর দর লিখুন। মজুদ নিজে থেকে বাড়বে।\n- **টাকা দিলাম** ঘরে যা এখন দিলেন সেটুকু লিখুন, বাকিটা বিক্রেতার পাওনা হিসেবে থাকবে।",
                "When you buy on credit from a wholesaler, open **Purchase**.\n\n- Pick the supplier, or add a new one from there.\n- Enter the items, quantity and rate. Stock goes up by itself.\n- In **Amount paid**, enter what you paid now; the rest stays as owed to the supplier."),
            $a('party.add', 'PG-A37', 'core.party', 10,
                'নতুন ক্রেতা বা বিক্রেতা যোগ করবেন কীভাবে',
                'How to add a customer or supplier',
                "**পার্টি** পাতায় **নতুন পার্টি** চাপুন।\n\n- নাম আর ধরন (ক্রেতা, বিক্রেতা বা দুটোই) দিন।\n- মোবাইল নম্বর দিলে মেমো আর বাকির কথা পাঠানো সহজ হয়।\n- আগের বাকি থাকলে **শুরুর বাকি** ঘরে লিখুন।",
                "On the **Parties** page tap **New party**.\n\n- Give a name and type (customer, supplier or both).\n- A mobile number makes sending memos and reminders easy.\n- If they already owe you, enter it under **Opening dues**."),
            $a('inventory.adjust', 'PG-A33', 'core.inventory', 10,
                'মজুদ গুনে মিল না পেলে',
                'When the counted stock does not match',
                "দোকানের মাল গুনে অ্যাপের মজুদের সাথে না মিললে **মজুদ সমন্বয়** খুলুন। পণ্য বাছুন, গুনে যা পেলেন সেটা লিখুন আর কারণ বাছুন — নষ্ট, হারানো বা গোনায় ভুল। অ্যাপ বাকি হিসাব নিজে করবে।",
                "If your count does not match the app, open **Stock movement**. Pick the item, enter what you counted and choose a reason: damaged, lost or counting error. The app works out the rest."),
            $a('harvest.entry', 'PG-A29', 'agri.harvest', 10,
                'ফসল তোলার হিসাব লিখবেন কীভাবে',
                'How to record a harvest',
                "ফসল তুললে **খামার** থেকে চক্রটি খুলে **ফসল তোলা** চাপুন।\n\n- কোন জমি আর কোন দিন তুললেন বাছুন।\n- কত মণ বা কেজি পেলেন লিখুন।\n- গুদামে রাখলে লট হিসেবে মজুদে যোগ হবে, পরে সেখান থেকে বিক্রি করতে পারবেন।",
                "After a harvest, open the crop cycle under **Farm** and tap **Harvest**.\n\n- Pick the plot and the day.\n- Enter how many maunds or kilograms you got.\n- If you store it, it is added to stock as a lot you can sell from later."),
            $a('labor.wages', 'PG-A26', 'agri.labor', 10,
                'শ্রমিকের হাজিরা আর মজুরি',
                'Worker attendance and wages',
                "প্রতিদিন **হাজিরা** পাতায় কে কাজে এলো টিক দিন। সপ্তাহ বা মাস শেষে **মজুরি দিন** চাপলে কার কত পাওনা দেখাবে। যা দিলেন লিখুন; বাকি থাকলে পরের বার যোগ হবে।",
                "Tick who came to work each day on **Attendance**. At week or month end, **Pay wages** shows what each worker is owed. Enter what you paid; anything left carries over."),
            $a('sync.not_sent', 'PG-A66', null, 10,
                'এন্ট্রি “পাঠানো হয়নি” দেখালে কী করবেন',
                'What to do when entries show "Not sent"',
                "ইন্টারনেট না থাকলেও অ্যাপে লেখা যায়। লেখাগুলো ফোনে জমা থাকে আর ইন্টারনেট পেলে নিজে থেকেই সার্ভারে যায়।\n\n- উপরের সংখ্যাটা দেখায় কতগুলো এখনো যায়নি।\n- অনেকক্ষণ আটকে থাকলে **সিঙ্ক অবস্থা** খুলে **আবার চেষ্টা** চাপুন।\n- অ্যাপ মুছে ফেলবেন না — না পাঠানো লেখা হারিয়ে যাবে।",
                "You can write entries without internet. They are kept on the phone and go to the server by themselves when internet returns.\n\n- The number at the top shows how many have not gone yet.\n- If they stay stuck, open **Sync status** and tap **Try again**.\n- Do not uninstall the app: unsent entries would be lost."),
            $a('account.login', 'PG-A07', 'core.account', 10,
                'লগইন করতে না পারলে',
                'If you cannot log in',
                "- মোবাইল নম্বরটা ঠিক আছে কিনা দেখুন, শুরুতে ০১ দিয়ে।\n- পাসওয়ার্ড ভুলে গেলে **পাসওয়ার্ড ভুলে গেছি** চাপুন, নম্বরে কোড আসবে।\n- কয়েকবার ভুল হলে কিছুক্ষণ অপেক্ষা করে আবার চেষ্টা করুন।",
                "- Check the mobile number, starting with 01.\n- If you forgot the password, tap **Forgot password**; a code comes to your number.\n- After several wrong tries, wait a little and try again."),
        ];
    }

    /** The "first_run" welcome tour of BR-M01.07-03. @return list<array<string, mixed>> */
    public static function tour(): array
    {
        $steps = [
            [10, 'home.quick_entry_fab', 'নতুন এন্ট্রি', 'New entry', 'বিক্রি, কেনা, খরচ বা কাজ লিখতে এই + বোতাম চাপুন', 'Tap this + button to record a sale, purchase, expense or task'],
            [20, 'nav.transactions', 'লেনদেন', 'Transactions', 'সব বিক্রি-কেনা, বাকি খাতা আর ক্যাশবুক এখানে', 'All sales, purchases, dues and the cash book are here'],
            [30, 'nav.farm', 'খামার', 'Farm', 'জমি, ফসলের চক্র, শ্রমিক আর ফসল তোলা এখানে', 'Plots, crop cycles, workers and harvests are here'],
            [40, 'nav.reports', 'রিপোর্ট', 'Reports', 'খরচ, লাভ আর বাকির হিসাব এখানে দেখবেন', 'See costs, profit and dues here'],
            [50, 'app_bar.sync_state', 'পাঠানো হয়নি এমন এন্ট্রি', 'Entries not sent', 'সংখ্যাটি দেখায় কতগুলো এন্ট্রি এখনো সার্ভারে যায়নি। ইন্টারনেট পেলে নিজে থেকেই যাবে।', 'This number shows entries not yet on the server. They go by themselves when internet returns.'],
        ];

        return array_map(fn (array $s) => [
            'key' => 'tour.first_run.'.str_replace('.', '_', $s[1]),
            'kind' => AppHelpArticle::TOUR_STEP,
            'screen_key' => 'PG-A13',
            'module_key' => null,
            'tour_key' => 'first_run',
            'anchor_key' => $s[1],
            'sort' => $s[0],
            'title_bn' => $s[2],
            'title_en' => $s[3],
            'body_bn' => $s[4],
            'body_en' => $s[5],
        ], $steps);
    }

    /** A few messages for the admin inbox, only where accounts already exist (local demo). */
    private function sampleFeedback(): void
    {
        if (Feedback::query()->exists()) {
            return;
        }

        $users = User::query()->orderBy('created_at')->limit(3)->get();

        if ($users->isEmpty()) {
            return;
        }

        $first = $users[0];
        $second = $users[1] ?? $first;
        $third = $users[2] ?? $first;

        DB::transaction(function () use ($first, $second, $third) {
            $bug = new Feedback([
                'category' => Feedback::BUG,
                'message' => 'মেমো শেয়ার করতে গেলে অ্যাপ আটকে যায়, হোয়াটসঅ্যাপ খোলে না। দুইবার চেষ্টা করেছি।',
                'screen_key' => 'PG-A42',
                'module_key' => 'core.sales',
                'app_build' => 121,
                'device_time' => now()->subDays(2),
                'diagnostics' => ['app_build' => 121, 'os_version' => 'Android 12', 'device_model' => 'Symphony Z60', 'locale' => 'bn', 'unsent_count' => 0, 'free_storage_mb' => 840],
            ]);
            $bug->forceFill(['user_id' => $first->getKey(), 'status' => Feedback::NEW, 'created_at' => now()->subDays(2)])->save();

            $idea = new Feedback([
                'category' => Feedback::IDEA,
                'message' => 'বাকির তালিকায় কোন ক্রেতা কত দিন ধরে টাকা দেয়নি সেটা দেখালে ভালো হয়।',
                'rating' => 4,
                'screen_key' => 'PG-A38',
                'module_key' => 'core.party',
                'app_build' => 121,
                'device_time' => now()->subDay(),
            ]);
            $idea->forceFill(['user_id' => $second->getKey(), 'status' => Feedback::SEEN, 'created_at' => now()->subDay()])->save();

            $question = new Feedback([
                'category' => Feedback::QUESTION,
                'message' => 'একটা বিক্রি ভুল করে দুইবার লিখে ফেলেছি। একটা কীভাবে মুছব?',
                'callback_requested' => true,
                'screen_key' => 'PG-A41',
                'module_key' => 'core.sales',
                'app_build' => 118,
                'device_time' => now()->subDays(4),
            ]);
            $question->forceFill([
                'user_id' => $third->getKey(),
                'status' => Feedback::ANSWERED,
                'reply_text' => 'বিক্রির তালিকা থেকে ভুল এন্ট্রিটা খুলে উপরের ⋮ মেনু থেকে "বাতিল করুন" চাপুন। কারণ লিখলে সেটা বাতিল হয়ে যাবে, হিসাব ঠিক থাকবে।',
                'replied_at' => now()->subDays(3),
                'created_at' => now()->subDays(4),
            ])->save();

            $article = AppHelpArticle::query()->where('key', 'sale.credit_or_part')->first();

            if ($article) {
                $vote = new Feedback(['category' => Feedback::VOTE, 'help_article_id' => $article->getKey(), 'helpful' => true, 'screen_key' => 'PG-A39']);
                $vote->forceFill(['user_id' => $second->getKey(), 'status' => null])->save();
            }
        });
    }
}
