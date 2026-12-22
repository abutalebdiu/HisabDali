<?php

namespace App\Modules\AdReview\Database\Seeders;

use App\Modules\AdReview\Models\AdRejectReason;
use Illuminate\Database\Seeder;

/** M80.07 The twelve starting reasons of Plan 07 §7. Runs again safely: one that is there is left as the admin set it. Added by hand (batch 20). */
class AdRejectReasonSeeder extends Seeder
{
    public function run(): void
    {
        $rows = [
            ['wrong_category', 'ভুল ক্যাটাগরি', 'Wrong category', 'জিনিসটা যে ক্যাটাগরিতে পড়ে সেটা বাছুন।', 'Pick the category the thing belongs to.', 'fix'],
            ['many_things', 'এক বিজ্ঞাপনে অনেক জিনিস', 'Many things in one ad', 'একটা বিজ্ঞাপনে একটা জিনিস রাখুন। বাকিগুলোর জন্য আলাদা বিজ্ঞাপন দিন।', 'Keep one thing in this ad. Post the others as ads of their own.', 'fix'],
            ['same_again', 'একই বিজ্ঞাপন আবার', 'The same ad again', 'একই জিনিসের বিজ্ঞাপন একবারই দিন। আগেরটা উপরে আনতে "আমার বিজ্ঞাপন" থেকে নবায়ন করুন।', 'Post a thing only once. To bring the earlier ad up, renew it under "My ads".', 'reject'],
            ['internet_photo', 'ইন্টারনেট থেকে নেওয়া ছবি', 'A photo from the internet', 'নিজের জিনিসটার ছবি নিজে তুলে দিন।', 'Use photos you took yourself of the thing you sell.', 'fix'],
            ['marked_photo', 'ছবিতে নম্বর, লোগো বা অন্য সাইটের ছাপ', 'A number, a logo or the mark of another site in a photo', 'নম্বর, লোগো বা ছাপ নেই এমন ছবি দিন।', 'Use photos without a number, a logo or a mark.', 'fix'],
            ['unclear_photo', 'ছবি ঝাপসা বা screenshot', 'A blurred photo or a screenshot', 'আলোতে দাঁড়িয়ে পরিষ্কার ছবি তুলে দিন।', 'Take a clear photo in good light.', 'fix'],
            ['unclear_title', 'শিরোনাম পরিষ্কার নয়', 'The title is not clear', 'কী জিনিস, কোন ব্র্যান্ড আর কেমন আছে, শিরোনামে লিখুন।', 'Say in the title what it is, which brand, and how it is.', 'fix'],
            ['wrong_field', 'কোনো তথ্য ভুল', 'Something filled in is wrong', 'মডেল, সাল, কিমি, রং, এগুলো মিলিয়ে ঠিক করুন।', 'Check the model, year, km and colour, and put them right.', 'fix'],
            ['unreal_price', 'অবাস্তব দাম', 'Not a real price', 'যে দামে সত্যিই দেবেন, সেটা লিখুন।', 'Write the price you would really take.', 'fix'],
            ['forbidden', 'নিষিদ্ধ জিনিস', 'A forbidden thing', 'এই জিনিসের বিজ্ঞাপন HisabDali-তে দেওয়া যায় না। নিয়মের পাতায় তালিকা আছে।', 'Ads for this are not allowed on HisabDali. The list is on the page of the rules.', 'reject'],
            ['abroad', 'বাংলাদেশের বাইরের জিনিস', 'The thing is not in Bangladesh', 'শুধু বাংলাদেশে আছে এমন জিনিসের বিজ্ঞাপন দিন।', 'Post ads only for things that are in Bangladesh.', 'reject'],
            ['offensive', 'আপত্তিকর লেখা বা ছবি', 'Offensive words or photos', 'কাউকে ছোট করে বা খারাপ ভাষায় লেখা চলবে না।', 'No words or photos that insult or offend.', 'reject'],
        ];

        foreach ($rows as $i => [$key, $bn, $en, $todoBn, $todoEn, $outcome]) {
            AdRejectReason::query()->firstOrCreate(['key' => $key], [
                'name_bn' => $bn, 'name_en' => $en, 'todo_bn' => $todoBn, 'todo_en' => $todoEn, 'outcome' => $outcome, 'starts_ladder' => $key === 'same_again', 'sort' => ($i + 1) * 10, 'is_active' => true,
            ]);
        }
    }
}
