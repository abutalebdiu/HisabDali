<?php

namespace App\Modules\FarmKnowledge\Database\Seeders;

use App\Models\Crop;
use App\Models\User;
use App\Modules\FarmKnowledge\Models\KnowledgeEntry;
use App\Modules\FarmKnowledge\Support\Entries;
use Illuminate\Database\Seeder;

/**
 * M27.03 Three sample entries for the demo on the own computer, marked "নমুনা" and without any treatment or dose: one shown,
 * two drafts. No fact of theirs was checked; real entries are written by the farm experts. Added by hand (batch 25).
 */
class KnowledgeDemoSeeder extends Seeder
{
    public function run(): void
    {
        $writer = User::query()->where('mobile', '+8801711000009')->first();
        $checker = User::query()->where('mobile', '+8801711000010')->first();
        $crops = Crop::query()->whereIn('key', ['rice', 'potato'])->pluck('id', 'key');

        if ($writer === null || $checker === null || $crops->count() < 2 || KnowledgeEntry::query()->where('key', 'like', '%-sample')->exists()) {
            return;
        }

        $sample = 'নমুনা লেখা, যাচাই করা নয়। আসল পরামর্শ একজন কৃষি বিশেষজ্ঞ লিখবেন।';
        $rows = [
            ['rice', 'disease', 'ধানের ব্লাস্ট (নমুনা)', 'Rice blast (sample)', 'পাতা ব্লাস্ট, শীষ ব্লাস্ট', ['leaf' => 'পাতায় চোখের মতো লম্বাটে দাগ, মাঝখানটা ছাই রঙের, কিনারা বাদামি।', 'flower' => 'শীষের গোড়া কালচে হয়, শীষ ভেঙে পড়তে পারে।']],
            ['rice', 'pest', 'বাদামি গাছফড়িং (নমুনা)', 'Brown planthopper (sample)', 'কারেন্ট পোকা', ['stem' => 'গাছের গোড়ায় ছোট বাদামি পোকা দল বেঁধে থাকে।', 'whole' => 'জমির মাঝে মাঝে গোল হয়ে গাছ শুকিয়ে খড়ের মতো হয়।']],
            ['potato', 'disease', 'আলুর নাবি ধসা (নমুনা)', 'Late blight of potato (sample)', 'মড়ক, লেট ব্লাইট', ['leaf' => 'পাতার আগা বা কিনারায় ভেজা ভেজা কালচে দাগ, নিচের পিঠে সাদা আবরণ।', 'whole' => 'কুয়াশার দিনে দাগ তাড়াতাড়ি ছড়ায়।']],
        ];

        foreach ($rows as $i => [$crop, $kind, $bn, $en, $local, $signs]) {
            $entry = Entries::create([
                'subject' => 'crop', 'kind' => $kind, 'crop_ids' => [$crops[$crop]], 'name_bn' => $bn, 'name_en' => $en, 'local_names' => $local, 'signs' => $signs,
                'first_steps' => $sample, 'see_somebody' => 'লক্ষণ মিললে উপজেলা কৃষি অফিসে দেখান।',
                'sources' => [['org' => 'নমুনা', 'title' => 'শুধু দেখানোর জন্য, আসল সূত্র নয়', 'year' => now('Asia/Dhaka')->year, 'url' => null]],
            ], [], $writer);

            if ($i === 0) {
                Entries::publish(Entries::send($entry, $writer), 'নমুনা যাচাইকারী', 'শুধু দেখানোর জন্য', $checker);
            }
        }
    }
}
