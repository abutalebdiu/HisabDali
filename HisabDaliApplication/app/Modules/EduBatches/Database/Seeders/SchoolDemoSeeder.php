<?php

namespace App\Modules\EduBatches\Database\Seeders;

use App\Models\Business;
use App\Modules\EduFees\Database\Seeders\EduFeesDemo;
use App\Modules\EduStudents\Support\Groups;
use App\Modules\EduStudents\Support\Houses;
use App\Modules\SchoolGifts\Database\Seeders\SchoolMoneyDemo;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;

/**
 * Local demo for M73: "নমুনা আইডিয়াল মাদ্রাসা ও স্কুল" of রহিম উদ্দিন, without
 * HR: five classes, 14 students of 11 guardians with consents (some without a
 * yes for SMS), two months of fees; then a lillah fund, donations, costs and
 * two teachers with a month of pay. No SMS is sent. Every name, number and sum
 * is invented and marked নমুনা. Safe to run again. Added by hand (batch 43).
 */
class SchoolDemoSeeder extends Seeder
{
    public const BUSINESS = 'নমুনা আইডিয়াল মাদ্রাসা ও স্কুল';

    /** class (its place in the list), student, relation, guardian (his number below) */
    private const STUDENTS = [
        [0, 'নমুনা আয়ান', 'father', 1], [0, 'নমুনা মরিয়ম', 'mother', 2], [0, 'নমুনা সাদ', 'father', 3],
        [1, 'নমুনা তাসনিম', 'father', 1], [1, 'নমুনা রাইয়ান', 'father', 4], [1, 'নমুনা হুমায়রা', 'guardian', 5],
        [2, 'নমুনা ইমরান', 'mother', 2], [2, 'নমুনা জান্নাত', 'father', 6], [2, 'নমুনা নাবিল', 'father', 7],
        [3, 'নমুনা সুমাইয়া', 'father', 3], [3, 'নমুনা ফাহিম', 'mother', 8], [3, 'নমুনা আরিফা', 'father', 9],
        [4, 'নমুনা মাহির', 'father', 10], [4, 'নমুনা তানহা', 'guardian', 11],
    ];

    private const GUARDIANS = [
        1 => 'নমুনা অভিভাবক কামরুল', 'নমুনা অভিভাবক শিরিন', 'নমুনা অভিভাবক জাহাঙ্গীর', 'নমুনা অভিভাবক মোস্তফা', 'নমুনা অভিভাবক হাবিবা', 'নমুনা অভিভাবক আনোয়ার',
        'নমুনা অভিভাবক রফিক', 'নমুনা অভিভাবক সেলিনা', 'নমুনা অভিভাবক দেলোয়ার', 'নমুনা অভিভাবক বাবুল', 'নমুনা অভিভাবক নূরজাহান',
    ];

    public function run(): void
    {
        EduDemo::once(self::BUSINESS, Houses::SCHOOL, 'M73', self::fill(...));
    }

    public static function business(): ?Business
    {
        return EduDemo::business(self::BUSINESS);
    }

    private static function fill(Business $b, string $by): void
    {
        $today = CarbonImmutable::now('Asia/Dhaka');
        $on = $today->startOfMonth()->subMonths(2)->toDateString();
        $classes = array_map(fn (array $c) => (string) Groups::add($b, Houses::SCHOOL, ['name' => $c[0], 'section' => $c[1]], $by)->getKey(), [['প্রথম', null], ['তৃতীয়', null], ['পঞ্চম', 'ক'], ['পঞ্চম', 'খ'], ['অষ্টম', null]]);
        $rolls = [];

        foreach (self::STUDENTS as [$class, $name, $relation, $guardian]) {
            $rolls[$class] = ($rolls[$class] ?? 0) + 1;
            // Every fourth guardian did not agree to SMS.
            EduDemo::admit($b, Houses::SCHOOL, [$name, $relation, self::GUARDIANS[$guardian], '+88017110043'.sprintf('%02d', $guardian)], [$classes[$class]], $on, $guardian % 4 !== 0, $by, ['roll' => $rolls[$class], 'year' => $today->year]);
        }

        EduFeesDemo::fill($b, Houses::SCHOOL, $by);
        SchoolMoneyDemo::fill($b, $by);
    }
}
