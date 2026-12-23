<?php

namespace App\Modules\FarmCases\Tests;

use App\Modules\FarmCases\Support\CaseWords;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** M27.04 A dose typed in words is found, everyday numbers are not; mobile numbers and e-mails are cut out. Added by hand (batch 25). */
class CaseWordsTest extends TestCase
{
    /** @return array<string, array{0: string}> */
    public static function doses(): array
    {
        return array_map(fn (string $s) => [$s], array_combine($all = [
            '২ মিলি প্রতি লিটার পানিতে', 'প্রতি লিটার পানিতে ২ গ্রাম', '2 ml per litre', '10gm/16L water', '০.৫ গ্রাম', 'দুই মিলি', 'আধা চামচ', 'বিঘায় ৫ কেজি ইউরিয়া', '5 kg per bigha', 'এক লিটার পানিতে দুই গ্রাম মেশান',
            '৭৫ ডব্লিউপি', '80 WP', '৫ ইসি', '১০ সিসি', '1-2 ml', '২ ছিপি',
        ], $all));
    }

    #[DataProvider('doses')]
    public function test_a_dose_in_words_is_found(string $text): void
    {
        $this->assertTrue(CaseWords::hasDose('আগে দেখুন, '.$text.'।'));
    }

    /** @return array<string, array{0: string}> */
    public static function harmless(): array
    {
        return array_map(fn (string $s) => [$s], array_combine($all = [
            'আক্রান্ত পাতা তুলে পুড়িয়ে ফেলুন', 'জমিতে ৩ দিন পানি রাখবেন না', 'কয়টা গাছে হয়েছে? ১০টার বেশি?', '৫০% পাতায় দাগ থাকলে জানান', 'নিচের তথ্যে মাত্রা আছে, ২১ দিন অপেক্ষা করুন', 'গ্রামের অন্য জমিতেও আছে?', '২ গ্রামের কৃষক একই কথা বলেছেন',
        ], $all));
    }

    #[DataProvider('harmless')]
    public function test_everyday_words_pass(string $text): void
    {
        $this->assertFalse(CaseWords::hasDose($text));
    }

    public function test_mobile_numbers_and_emails_are_cut_out(): void
    {
        foreach (['01711223344', '০১৭১১-২২৩৩৪৪', '+880 1711 223344', '০১৭ ১১২২ ৩৩৪৪', '8801711223344', 'a.b@example.com'] as $contact) {
            $this->assertSame('ফোন (নম্বর বা ঠিকানা বাদ দেওয়া হয়েছে) দিন', CaseWords::withoutContacts('ফোন '.$contact.' দিন'), $contact);
        }
        $this->assertSame('জমি ৩৩ শতাংশ, 12-11-2026 তারিখে লাগানো', CaseWords::withoutContacts(' জমি ৩৩ শতাংশ, 12-11-2026 তারিখে লাগানো '));
        $this->assertSame('', CaseWords::withoutContacts(null));
    }
}
