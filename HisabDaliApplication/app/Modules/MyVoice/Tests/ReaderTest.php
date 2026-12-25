<?php

namespace App\Modules\MyVoice\Tests;

use App\Modules\MyVoice\Support\Reader;
use App\Modules\MyVoice\Support\Words;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * M56.05 What people say and what the rules make of it. It is Friday 25
 * December 2026, 11:00 in Dhaka. Added by hand (batch 34).
 */
class ReaderTest extends TestCase
{
    private function read(string $text, string $now = '2026-12-25 11:00'): array
    {
        return Reader::read($text, CarbonImmutable::parse($now, 'Asia/Dhaka'));
    }

    /** One item as short text: kind, title or heading, day, time or sum, repeating. */
    private static function short(array $i): string
    {
        $rule = $i['rule'] === null ? '' : ' '.$i['rule']['freq'].($i['rule']['interval'] > 1 ? $i['rule']['interval'] : '').(isset($i['rule']['by_weekday']) ? ':'.implode('+', $i['rule']['by_weekday']) : '');

        return $i['kind'] === Reader::TASK
            ? trim('task '.substr((string) $i['day'], 5).' '.($i['time'] ?? '')).$rule.rtrim(' | '.$i['title'])
            : $i['kind'].($i['sure'] ? '' : '?').' '.substr((string) $i['day'], 5).' '.($i['paisa'] === null ? '-' : $i['paisa'] / 100).' '.($i['heading'] ?? '-');
    }

    #[DataProvider('sentences')]
    public function test_what_people_say(string $said, string ...$means): void
    {
        $this->assertSame(array_map(Words::same(...), $means), array_map(fn (array $i) => Words::same(self::short($i)), $this->read($said)['items']), $said);
    }

    /** @return iterable<string, list<string>> */
    public static function sentences(): iterable
    {
        $rows = [
            // things to remember: days
            ['কাল বাবাকে ফোন করতে হবে', 'task 12-26 | বাবাকে ফোন করতে হবে'],
            ['আগামীকাল সকাল ১০টায় ডাক্তার দেখাতে হবে', 'task 12-26 10:00 | ডাক্তার দেখাতে হবে'],
            ['পরশু ব্যাংকে যেতে হবে', 'task 12-27 | ব্যাংকে যেতে হবে'],
            ['আগামী শুক্রবার মামার বাসায় দাওয়াত', 'task 01-01 | মামার বাসায় দাওয়াত'],
            ['এই শুক্রবার মিটিং আছে', 'task 12-25 | মিটিং আছে'],
            ['সোমবার বিকাল পাঁচটায় মিটিং', 'task 12-28 17:00 | মিটিং'],
            ['১০ তারিখে গ্যাসের বিল দিতে হবে', 'task 01-10 | গ্যাসের বিল দিতে হবে'],
            ['মাসের ৫ তারিখ বাড়িওয়ালাকে ফোন দিতে হবে', 'task 01-05 | বাড়িওয়ালাকে ফোন দিতে হবে'],
            ['আগামী মাসের ১৫ তারিখ পাসপোর্ট অফিসে যেতে হবে', 'task 01-15 | পাসপোর্ট অফিসে যেতে হবে'],
            ['২০ জানুয়ারি রিনার পরীক্ষা, মনে করিয়ে দিও', 'task 01-20 | রিনার পরীক্ষা'],
            ['জানুয়ারির ৭ তারিখ ট্রেনের টিকিট কাটতে হবে', 'task 01-07 | ট্রেনের টিকিট কাটতে হবে'],
            ['১০/০২ তারিখে কোর্টে হাজিরা', 'task 02-10 | তারিখে কোর্টে হাজিরা'],
            ['তিন দিন পর রিপোর্ট আনতে হবে', 'task 12-28 | রিপোর্ট আনতে হবে'],
            ['এক সপ্তাহ পরে ডাক্তারের কাছে যাবো', 'task 01-01 | ডাক্তারের কাছে যাবো'],
            ['মাসের শেষে বেতনের হিসাব করতে হবে', 'task 12-31 | বেতনের হিসাব করতে হবে'],
            ['পরের সপ্তাহে রবিবার স্কুলে মিটিং', 'task 12-27 | স্কুলে মিটিং'],
            ['গাছে পানি দিতে হবে', 'task | গাছে পানি দিতে হবে'],
            ['আজকে দোকানের চাবি নিতে হবে', 'task 12-25 | দোকানের চাবি নিতে হবে'],
            ['মায়ের ওষুধ শেষ হয়ে যাবে রবিবার, কিনতে হবে', 'task 12-27 | মায়ের ওষুধ শেষ হয়ে যাবে, কিনতে হবে'],
            ['বোনের জন্মদিন ৩ মে, আগের দিন মনে করিয়ে দিও', 'task 05-03 | বোনের জন্মদিন'],
            // times
            ['রাত সাড়ে আটটায় ওষুধ খেতে হবে', 'task 12-25 20:30 | ওষুধ খেতে হবে'],
            ['বিকেল ৪টায় মাঠে যাব', 'task 12-25 16:00 | মাঠে যাব'],
            ['দুপুর দুইটায় ফোন দিতে মনে করিয়ে দিও', 'task 12-25 14:00 | ফোন দিতে'],
            ['কাল ৫টায় জিম', 'task 12-26 17:00 | জিম'],
            ['কাল সকাল সোয়া নয়টায় ট্রেন', 'task 12-26 09:15 | ট্রেন'],
            ['কাল পৌনে আটটায় বাসা থেকে বের হতে হবে', 'task 12-26 07:45 | বাসা থেকে বের হতে হবে'],
            ['দেড়টায় মিটিং', 'task 12-25 13:30 | মিটিং'],
            ['কাল সকালে মাকে ফোন', 'task 12-26 09:00 | মাকে ফোন'],
            ['ভোর ৫টায় উঠতে হবে', 'task 12-26 05:00 | উঠতে হবে'],
            ['দুই ঘণ্টা পরে চুলা বন্ধ করতে হবে', 'task 12-25 13:00 | চুলা বন্ধ করতে হবে'],
            ['আধা ঘণ্টা পর মনে করিয়ে দিও ভাত নামাতে হবে', 'task 12-25 11:30 | ভাত নামাতে হবে'],
            ['৩০ মিনিট পরে ফোন করব', 'task 12-25 11:30 | ফোন করব'],
            ['৯টায় টিভির খবর দেখতে হবে', 'task 12-25 21:00 | টিভির খবর দেখতে হবে'],
            ['কাল ১০টা ৩০ মিনিটে উকিলের সাথে দেখা', 'task 12-26 10:30 | উকিলের সাথে দেখা'],
            ['kal 5:30 pm dentist', 'task 12-26 17:30 | dentist'],
            ['আজ রাত ১২টায় শুভেচ্ছা পাঠাতে হবে', 'task 12-26 00:00 | শুভেচ্ছা পাঠাতে হবে'],
            ['কাল মিটিং ১০টা', 'task 12-26 10:00 | মিটিং'],
            ['কাল ১০টা ডিম আনতে হবে', 'task 12-26 | ১০টা ডিম আনতে হবে'],
            // repeating
            ['প্রতিদিন সকাল ৮টায় প্রেসারের ওষুধ', 'task 12-25 08:00 daily | প্রেসারের ওষুধ'],
            ['রোজ রাত ১০টায় দরজা বন্ধ করতে হবে', 'task 12-25 22:00 daily | দরজা বন্ধ করতে হবে'],
            ['প্রতি শুক্রবার গাছে পানি', 'task 12-25 weekly:fri | গাছে পানি'],
            ['প্রতি সোম ও বুধবার বিকাল ৫টায় হাঁটতে যাব', 'task 12-28 17:00 weekly:mon+wed | হাঁটতে যাব'],
            ['প্রতি মাসের ৫ তারিখে বাসা ভাড়া দিতে হবে', 'task 01-05 monthly | বাসা ভাড়া দিতে হবে'],
            ['প্রতি মাসের ৭ তারিখ ১৫০০ টাকা কিস্তি', 'task 01-07 monthly | ১৫০০ টাকা কিস্তি'],
            ['৩ মাস পর পর পানির ট্যাংক পরিষ্কার', 'task 12-25 monthly3 | পানির ট্যাংক পরিষ্কার'],
            ['একদিন পর পর গাছে সার', 'task 12-25 daily2 | গাছে সার'],
            ['প্রতি বছর ১৬ ডিসেম্বর পতাকা কিনতে হবে', 'task 12-16 yearly | পতাকা কিনতে হবে'],
            // costs
            ['বাজারে ৫০০ টাকা', 'expense 12-25 500 5130'],
            ['৫০০ টাকার বাজার', 'expense 12-25 500 5130'],
            ['পাঁচশো বিশ টাকার বাজার করলাম', 'expense 12-25 520 5130'],
            ['ডাক্তারকে দেড় হাজার টাকা দিলাম', 'expense 12-25 1500 5170'],
            ['রিকশা ভাড়া ৬০', 'expense 12-25 60 5120'],
            ['গতকাল ওষুধ কিনলাম ৩৫০ টাকার', 'expense 12-24 350 5170'],
            ['কাল বাজার করলাম ৮০০ টাকা', 'expense 12-24 800 5130'],
            ['কাল বাজারে ৮০০ টাকা', 'expense 12-24 800 5130'],
            ['স্কুলের বেতন ১৫০০ টাকা দিয়েছি', 'expense 12-25 1500 5190'],
            ['বুয়ার বেতন ৩ হাজার টাকা দিলাম', 'expense 12-25 3000 5140'],
            ['মোবাইল রিচার্জ 100 tk', 'expense 12-25 100 5150'],
            ['কারেন্ট বিল ১,২৫০ টাকা', 'expense 12-25 1250 5110'],
            ['চাল ৫ কেজি ৩৫০ টাকা', 'expense 12-25 350 5130'],
            ['১০ তারিখে জুতা কিনেছি ২২০০ টাকা', 'expense 12-10 2200 5200'],
            ['গত সোমবার মসজিদে ১০০ টাকা দিলাম', 'expense 12-21 100 5270'],
            ['বাসা ভাড়া বারো হাজার টাকা', 'expense 12-25 12000 5100'],
            ['৳৪৫.৫০ চা', 'expense 12-25 45.5 5130'],
            // several
            ['বাজারে ৫০০ আর রিকশায় ৬০', 'expense 12-25 500 5130', 'expense 12-25 60 5120'],
            ['চাল, ডাল, তেল ১২০০ টাকা আর রিকশা ৫০ টাকা', 'expense 12-25 1200 5130', 'expense 12-25 50 5120'],
            ['গতকাল বাজার ৫০০ টাকা রিকশা ৬০ টাকা', 'expense 12-24 500 5130', 'expense 12-24 60 5120'],
            ['বাজারে ৫০০ আর রিকশায় ৬০ গতকাল', 'expense 12-24 500 5130', 'expense 12-24 60 5120'],
            ['বাজার ৫০০ টাকা, গতকাল রিকশা ৬০ টাকা', 'expense 12-25 500 5130', 'expense 12-24 60 5120'],
            ['বাজার ৫০০ টাকা, কাল ডাক্তারের কাছে যেতে হবে', 'expense 12-25 500 5130', 'task 12-26 | ডাক্তারের কাছে যেতে হবে'],
            ['কাল দুধ আর ডিম কিনতে হবে', 'task 12-26 | দুধ আর ডিম কিনতে হবে'],
            ['কাল মাকে ফোন, পরশু ব্যাংক', 'task 12-26 | মাকে ফোন', 'task 12-27 | ব্যাংক'],
            ['মাছ ৪৫০ মুরগি ৩২০ সবজি ১৫০', 'expense 12-25 450 5130', 'expense 12-25 320 5130', 'expense 12-25 150 5130'],
            ['গ্যাস সিলিন্ডার কিনলাম চৌদ্দশো পঞ্চাশ টাকা', 'expense 12-25 1450 5110'],
            // income
            ['বেতন পেলাম ৩০ হাজার টাকা', 'income 12-25 30000 4030'],
            ['ভাড়া পেয়েছি ৮০০০ টাকা', 'income 12-25 8000 4050'],
            ['বোনাস ৫ হাজার টাকা', 'income 12-25 5000 4030'],
            // unsure or wrong
            ['ফুস্কি ৮০ টাকা', 'expense? 12-25 80 -'],
            ['রহিমকে ৫০০ টাকা ধার দিলাম', 'expense? 12-25 500 -'],
            ['বাজার করলাম', 'expense? 12-25 - 5130'],
            ['বাজারে ৫০০ টাকা লাগেনি', 'expense? 12-25 500 5130'],
            ['বেতন ৩০ হাজার টাকা', 'expense? 12-25 30000 -'],
            ['৩২ তারিখে মিটিং আছে', 'task | ৩২ তারিখে মিটিং আছে'],
            ['২৫টায় ফোন', 'task | ২৫টায় ফোন'],
            ['কাল', 'task 12-26 |'],
        ];

        foreach ($rows as $row) {
            yield $row[0] => array_map(rtrim(...), $row);
        }
    }

    public function test_nothing_said_gives_nothing(): void
    {
        foreach (['', '   ', '।।', '?!', "\n"] as $text) {
            $this->assertSame(['items' => [], 'empty' => true], $this->read($text));
        }
    }

    public function test_what_is_not_understood_is_named(): void
    {
        $notes = fn (string $text) => array_map(fn (array $n) => rtrim(implode(' ', $n)), $this->read($text)['items'][0]['notes']);

        $this->assertSame(['heading'], $notes('ফুস্কি ৮০ টাকা'));
        $this->assertSame(['loan'], $notes('রহিমকে ৫০০ টাকা ধার দিলাম'));
        $this->assertSame(['which_day কাল'], $notes('কাল বাজারে ৮০০ টাকা'));
        $this->assertSame(['day ৩২ তারিখে'], $notes('৩২ তারিখে মিটিং আছে'));
        $this->assertSame([Words::same('time ২৫টায়')], array_map(Words::same(...), $notes('২৫টায় ফোন')));
        $this->assertSame(['guess'], $notes('কাল ৫টায় জিম'));
        $this->assertSame(['about'], $notes('কাল সকালে মাকে ফোন'));
        $this->assertSame(['no_sum'], $notes('বাজার করলাম'));
        $this->assertSame(['no_title'], $notes('কাল'));
        $this->assertSame(['bangla_month ১লা বৈশাখ'], $notes('১লা বৈশাখ মেলায় যেতে হবে'));
        $this->assertSame(['negative'], $notes('বাজারে ৫০০ টাকা লাগেনি'));
    }

    public function test_how_long_before(): void
    {
        $this->assertSame('at', $this->read('কাল ১০টায় মিটিং')['items'][0]['remind']);
        $this->assertSame('hour', $this->read('কাল সকাল ১০টায় মিটিং, এক ঘণ্টা আগে মনে করিয়ে দিও')['items'][0]['remind']);
        $this->assertSame('evening', $this->read('রবিবার পরীক্ষা, আগের দিন সন্ধ্যায় মনে করিয়ে দিও')['items'][0]['remind']);
        $this->assertNull($this->read('গাছে পানি দিতে হবে')['items'][0]['remind']);
    }

    public function test_letters_written_another_way_mean_the_same(): void
    {
        // য় and ড় as one sign or two, ো as two signs: phones differ.
        foreach (["বিকাল পাঁচটা\u{09DF} মিটিং", "বিকাল পাঁচটা\u{09AF}\u{09BC} মিটিং"] as $text) {
            $this->assertSame('17:00', $this->read($text)['items'][0]['time']);
        }
        foreach (["দে\u{09DC} হাজার টাকার বাজার", "দে\u{09A1}\u{09BC} হাজার টাকার বাজার"] as $text) {
            $this->assertSame(150000, $this->read($text)['items'][0]['paisa']);
        }
    }

    public function test_a_long_or_odd_text_does_not_break_it(): void
    {
        $this->assertCount(5, $this->read(implode(', ', array_fill(0, 12, 'বাজার ৫০ টাকা')))['items']);
        $this->assertLessThanOrEqual(120, mb_strlen($this->read(str_repeat('কথা ', 200))['items'][0]['title']));

        foreach (['৳', 'টাকা টাকা', '/-', '৫', '৯৯৯৯৯৯৯৯৯৯৯৯৯৯৯ টাকা বাজার', "'; drop table my_tasks; --", '<b>কাল</b>', '১২/১৩ মিটিং', 'সাড়ে', 'প্রতি', 'আগামী', 'মনে করিয়ে দিও'] as $text) {
            $this->assertIsArray($this->read($text)['items'], $text);
        }
    }
}
