<?php

namespace App\Modules\Sellers\Database\Seeders;

use App\Models\ProductCategory;
use App\Modules\Sellers\Models\ModerationRule;
use Illuminate\Database\Seeder;

/**
 * M24.05 The starting list of blocked and restricted products. It is our
 * own draft, not legal advice: every row starts with "checked by a lawyer"
 * off, and the admin edits, adds or removes rows from the page. Seeds only
 * an empty table, so a rule the admin changed or deleted never comes back.
 *
 * Words are chosen narrowly ("deer meat", not "deer"; no bare "gun" or
 * "wine", which would stop glue guns and wine-red saris).
 *
 * Run after ProductCategorySeeder: the licence rules point at categories.
 */
class ModerationRuleSeeder extends Seeder
{
    /** [title_bn, title_en, action, terms, reason_bn, reason_en] */
    private const WORDS = [
        ['অস্ত্র ও গুলি', 'Weapons and ammunition', 'block', 'আগ্নেয়াস্ত্র, পিস্তল, রিভলভার, বন্দুক, শটগান, রাইফেল, কার্তুজ, সুইচ গিয়ার, টেজার, firearm, pistol, revolver, handgun, shotgun, rifle, air gun, ammunition, switchblade, taser',
            'অস্ত্র, গুলি বা এর অংশ অনলাইনে বিক্রি করা যায় না।', 'Weapons, ammunition and their parts cannot be sold online.'],
        ['বিস্ফোরক ও আতশবাজি', 'Explosives and fireworks', 'block', 'বিস্ফোরক, বোমা, ডিনামাইট, গান পাউডার, আতশবাজি, পটকা, explosive, dynamite, gunpowder, detonator, firework, firecracker',
            'বিস্ফোরক ও আতশবাজি বিক্রি করা যায় না।', 'Explosives and fireworks cannot be sold.'],
        ['মাদক', 'Narcotic drugs', 'block', 'ইয়াবা, গাঁজা, হেরোইন, ফেনসিডিল, কোকেন, আফিম, ভাং, yaba, ganja, marijuana, cannabis, heroin, phensedyl, cocaine, opium',
            'মাদক বিক্রি করা অপরাধ।', 'Selling narcotic drugs is a crime.'],
        ['মদ ও বিয়ার', 'Alcohol', 'block', 'মদ, চোলাই, হুইস্কি, ভদকা, বিয়ার, রেড ওয়াইন, whisky, whiskey, vodka, beer, red wine, white wine, liquor',
            'মদ বা বিয়ার অনলাইনে বিক্রি করা যায় না।', 'Alcohol cannot be sold online.'],
        ['তামাক ও ই-সিগারেট', 'Tobacco and e-cigarettes', 'block', 'সিগারেট, ই-সিগারেট, বিড়ি, জর্দা, তামাক, গুল তামাক, ভেপ, cigarette, e-cigarette, tobacco, zarda, vape, hookah',
            'তামাক, সিগারেট বা ভেপ অনলাইনে বিক্রি করা যায় না।', 'Tobacco, cigarettes and vapes cannot be sold online.'],
        ['প্রেসক্রিপশনের ওষুধ', 'Prescription medicine', 'block', 'অ্যান্টিবায়োটিক, এন্টিবায়োটিক, ঘুমের ওষুধ, ট্রামাডল, ডায়াজিপাম, গর্ভপাতের ওষুধ, ভায়াগ্রা, antibiotic, sleeping pill, tramadol, diazepam, abortion pill, viagra',
            'প্রেসক্রিপশন লাগে এমন ওষুধ এখানে বিক্রি করা যায় না।', 'Medicine that needs a prescription cannot be sold here.'],
        ['বন্যপ্রাণী ও এর অংশ', 'Wildlife and wildlife parts', 'block', 'হাতির দাঁত, বাঘের চামড়া, হরিণের চামড়া, হরিণের মাংস, কচ্ছপের মাংস, বনরুই, তক্ষক, বন্য পাখি, বুনো পাখি, অতিথি পাখি, elephant tusk, elephant ivory, tiger skin, deer skin, deer meat, venison, turtle meat, pangolin, wild bird',
            'বন্যপ্রাণী বা এর কোনো অংশ বিক্রি করা যায় না।', 'Wild animals and their parts cannot be sold.'],
        ['নিষিদ্ধ মাছ', 'Banned fish', 'block', 'জাটকা, পিরানহা, আফ্রিকান মাগুর, কারেন্ট জাল, jatka, piranha, african magur, current jal',
            'এই মাছ বা জাল বিক্রি নিষিদ্ধ।', 'This fish or net is banned.'],
        ['জাল টাকা, কাগজ ও সনদ', 'Fake money, papers and certificates', 'block', 'জাল টাকা, জাল নোট, নকল টাকা, জাল সার্টিফিকেট, নকল সার্টিফিকেট, নকল এনআইডি, জাল এনআইডি, fake money, fake note, fake certificate, fake nid, fake passport',
            'জাল টাকা, পরিচয়পত্র বা সনদ বিক্রি করা অপরাধ।', 'Selling fake money, identity papers or certificates is a crime.'],
        ['নিবন্ধন করা সিম ও অ্যাকাউন্ট', 'Registered SIMs and accounts', 'block', 'রেজিস্ট্রেশন করা সিম, রেজিস্টার্ড সিম, চালু সিম, বিকাশ অ্যাকাউন্ট বিক্রি, নগদ অ্যাকাউন্ট বিক্রি, registered sim, active sim, bkash account, nagad account',
            'অন্যের নামে নিবন্ধন করা সিম বা অ্যাকাউন্ট বিক্রি করা যায় না।', 'SIMs or accounts registered to someone else cannot be sold.'],
        ['জুয়া, লটারি ও ক্রিপ্টো', 'Gambling, lottery and crypto', 'block', 'জুয়া, বেটিং আইডি, ক্যাসিনো, লটারির টিকিট, বিটকয়েন, ক্রিপ্টো, gambling, betting id, casino chip, lottery ticket, bitcoin, crypto, usdt',
            'জুয়া, লটারি বা ক্রিপ্টো এখানে চলে না।', 'Gambling, lottery and crypto are not allowed here.'],
        ['মানুষের অঙ্গ ও রক্ত', 'Human organs and blood', 'block', 'কিডনি বিক্রি, রক্ত বিক্রি, মানুষের অঙ্গ, human organ, human kidney, sell kidney, sell blood',
            'মানুষের অঙ্গ বা রক্ত বিক্রি করা অপরাধ।', 'Selling human organs or blood is a crime.'],
        ['প্রাপ্তবয়স্কদের পণ্য', 'Adult products', 'block', 'পর্নোগ্রাফি, পর্ন, সেক্স টয়, যৌনশক্তির ওষুধ, pornography, porn, sex toy, adult toy',
            'এই পণ্য এখানে দেওয়া যাবে না।', 'This product is not allowed here.'],
        ['সরকারি ত্রাণ ও ভর্তুকির পণ্য', 'Government relief and subsidised goods', 'block', 'সরকারি চাল, ত্রাণের চাল, ভিজিএফ চাল, টিসিবির তেল, টিসিবির পণ্য, সরকারি ওষুধ, বিক্রয়ের জন্য নহে, tcb oil, tcb product, relief rice, not for sale',
            'সরকারি ত্রাণ, ভর্তুকি বা বিনামূল্যের পণ্য বিক্রি করা যায় না।', 'Government relief, subsidised or free goods cannot be sold.'],
        ['ফরমালিন ও ফল পাকানোর কার্বাইড', 'Formalin and ripening carbide', 'block', 'ফরমালিন, ক্যালসিয়াম কার্বাইড, formalin, calcium carbide',
            'খাবারে মেশানো হয় এমন ক্ষতিকর রাসায়নিক বিক্রি করা যায় না।', 'Harmful chemicals mixed into food cannot be sold.'],
        ['কড়া এসিড', 'Strong acids', 'block', 'সালফিউরিক এসিড, সালফিউরিক অ্যাসিড, নাইট্রিক এসিড, নাইট্রিক অ্যাসিড, sulfuric acid, sulphuric acid, nitric acid',
            'কড়া এসিড অনলাইনে বিক্রি করা যায় না।', 'Strong acids cannot be sold online.'],
        ['নিষিদ্ধ বালাইনাশক', 'Banned pesticides', 'block', 'ডিডিটি, এনড্রিন, ডাইএলড্রিন, এলড্রিন, হেপ্টাক্লোর, ddt, endrin, dieldrin, aldrin, heptachlor',
            'এই বালাইনাশক নিষিদ্ধ।', 'This pesticide is banned.'],
        ['নকল বা কপি ব্র্যান্ড', 'Copied brands', 'review', 'মাস্টার কপি, ফার্স্ট কপি, রেপ্লিকা, master copy, first copy, replica',
            'ব্র্যান্ডের কপি মনে হচ্ছে, তাই আগে আমরা দেখব।', 'It looks like a copied brand, so we look at it first.'],
        ['প্রাচীন জিনিস', 'Antiques', 'review', 'প্রত্নবস্তু, প্রাচীন মূর্তি, প্রাচীন মুদ্রা, antiquity, old coin, ancient statue',
            'পুরোনো প্রত্নবস্তু বিক্রিতে অনুমতি লাগতে পারে, তাই আগে আমরা দেখব।', 'Selling antiquities may need permission, so we look at it first.'],
        ['রোগ সারানোর দাবি', 'Claims to cure illness', 'review', 'ক্যান্সার ভালো হয়, ডায়াবেটিস ভালো হয়, শতভাগ গ্যারান্টি, রোগমুক্তি, cures cancer, cures diabetes, 100% cure',
            'রোগ সারানোর দাবি আছে, তাই আগে আমরা দেখব।', 'It claims to cure an illness, so we look at it first.'],
    ];

    /** [category key, title_bn, title_en, licence type, reason_bn, reason_en] */
    private const LICENCES = [
        ['pesticide', 'বালাইনাশক', 'Pesticides', 'pesticide', 'এই পণ্য বিক্রিতে বালাইনাশকের লাইসেন্স লাগবে।', 'Selling this product needs a pesticide licence.'],
        ['seed', 'বীজ', 'Seeds', 'seed', 'বীজ বিক্রিতে বীজ ডিলারের নিবন্ধন লাগবে।', 'Selling seeds needs a seed dealer registration.'],
        ['fertilizer', 'সার', 'Fertiliser', 'fertilizer', 'সার বিক্রিতে সার ডিলারের নিবন্ধন লাগবে।', 'Selling fertiliser needs a fertiliser dealer registration.'],
        ['medicine', 'ওষুধ', 'Medicine', 'drug', 'ওষুধ বিক্রিতে ড্রাগ লাইসেন্স লাগবে।', 'Selling medicine needs a drug licence.'],
    ];

    public function run(): void
    {
        if (ModerationRule::query()->exists()) {
            return;
        }

        foreach (self::WORDS as [$bn, $en, $action, $terms, $reasonBn, $reasonEn]) {
            ModerationRule::query()->create([
                'title_bn' => $bn, 'title_en' => $en, 'match_type' => ModerationRule::WORDS, 'terms' => $terms,
                'action' => $action, 'reason_bn' => $reasonBn, 'reason_en' => $reasonEn,
            ]);
        }

        foreach (self::LICENCES as [$key, $bn, $en, $licence, $reasonBn, $reasonEn]) {
            $category = ProductCategory::query()->where('key', $key)->first();

            // Without the row the category still stays closed (config sellers.closed_categories).
            if ($category !== null) {
                ModerationRule::query()->create([
                    'title_bn' => $bn, 'title_en' => $en, 'match_type' => ModerationRule::CATEGORY, 'category_id' => $category->getKey(),
                    'action' => ModerationRule::LICENCE, 'licence_type' => $licence, 'reason_bn' => $reasonBn, 'reason_en' => $reasonEn,
                ]);
            }
        }
    }
}
