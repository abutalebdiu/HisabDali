<?php

namespace App\Modules\EduBatches\Database\Seeders;

use App\Models\Business;
use App\Modules\CoachingCosts\Database\Seeders\CoachingCostsDemo;
use App\Modules\EduBatches\Support\Batches;
use App\Modules\EduBatches\Support\Lessons;
use App\Modules\EduBatches\Support\Teachers;
use App\Modules\EduDays\Database\Seeders\EduDaysDemo;
use App\Modules\EduFees\Database\Seeders\EduFeesDemo;
use App\Modules\EduPay\Database\Seeders\EduPayDemo;
use App\Modules\EduStudents\Support\Houses;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/**
 * Local demo for M74: "নমুনা কোচিং সেন্টার" of রহিম উদ্দিন, without HR: three
 * batches in two rooms, two teachers, a timetable with one day off and one
 * moved lesson ahead, nine students (one in two batches, one grown-up who pays
 * himself), two months of fees. No SMS is sent. Every name, number and sum is
 * invented and marked নমুনা. Safe to run again. Added by hand (batch 43).
 */
class CoachingDemoSeeder extends Seeder
{
    public const BUSINESS = 'নমুনা কোচিং সেন্টার';

    /** batches (their places in the list), student, relation, guardian, last two digits of the invented mobile */
    private const STUDENTS = [
        [[0], 'নমুনা রিফাত', 'father', 'নমুনা অভিভাবক মিজান', 21], [[0, 1], 'নমুনা সাবিহা', 'mother', 'নমুনা অভিভাবক রোকেয়া', 22], [[0], 'নমুনা তৌহিদ', 'father', 'নমুনা অভিভাবক হারুন', 23], [[0], 'নমুনা মিতু', 'father', 'নমুনা অভিভাবক মিজান', 21],
        [[1], 'নমুনা নাঈম', 'guardian', 'নমুনা অভিভাবক শাহানা', 24], [[1], 'নমুনা ঐশী', 'father', 'নমুনা অভিভাবক তপন', 25], [[1], 'নমুনা রাকিব', 'father', 'নমুনা অভিভাবক জলিল', 26],
        [[2], 'নমুনা সোহেল', 'self', 'নমুনা সোহেল', 27], [[2], 'নমুনা পিয়াল', 'mother', 'নমুনা অভিভাবক মালতী', 28],
    ];

    public function run(): void
    {
        EduDemo::once(self::BUSINESS, Houses::COACHING, 'M74', self::fill(...));
    }

    public static function business(): ?Business
    {
        return EduDemo::business(self::BUSINESS);
    }

    private static function fill(Business $b, string $by): void
    {
        $today = CarbonImmutable::now('Asia/Dhaka');
        $on = $today->startOfMonth()->subMonths(2)->toDateString();
        [$one, $two] = [Teachers::add($b, ['name' => 'নমুনা শিক্ষক আসিফ', 'subject' => 'গণিত'], $by), Teachers::add($b, ['name' => 'নমুনা শিক্ষক ফারহানা', 'subject' => 'ইংরেজি'], $by)];
        $batches = array_map(fn (array $x) => Batches::create($b, ['form_key' => (string) Str::uuid(), 'name' => $x[0], 'subject' => $x[1], 'starts_on' => $on, 'ends_on' => $today->addMonths(6)->endOfMonth()->toDateString(), 'seats' => $x[2]], $by),
            [['নমুনা SSC গণিত', 'গণিত, দশম শ্রেণি', 20], ['নমুনা HSC ইংরেজি', 'ইংরেজি, একাদশ শ্রেণি', 25], ['নমুনা চাকরির প্রস্তুতি', 'গণিত ও ইংরেজি', 3]]);
        $time = fn (int $i, array $days, string $from, string $until, string $room, $teacher) => Lessons::write($batches[$i], ['weekdays' => $days, 'from' => $from, 'until' => $until, 'room' => $room, 'teacher' => $teacher->party_id, 'starts_on' => $on], $by);
        $first = $time(0, ['sat', 'mon', 'wed'], '16:00', '17:30', 'রুম ১', $one);
        $second = $time(1, ['sun', 'tue', 'thu'], '16:00', '17:30', 'রুম ১', $two);
        $time(2, ['sat', 'mon'], '19:00', '20:30', 'রুম ২', $two);
        $time(2, ['wed'], '19:00', '20:30', 'রুম ২', $one);
        Lessons::off($first, Lessons::days($first, $today->addDays(3)->toDateString(), 8)[0], 'নমুনা: স্কুলের পরীক্ষা');
        $day = Lessons::days($second, $today->addDays(3)->toDateString(), 8)[0];
        Lessons::off($second, $day, 'নমুনা: শিক্ষক আসতে পারবেন না', ['day' => CarbonImmutable::parse($day)->addDay()->toDateString(), 'from' => '10:00', 'until' => '11:30', 'room' => 'রুম ২']);

        foreach (self::STUDENTS as $i => [$in, $name, $relation, $guardian, $mobile]) {
            EduDemo::admit($b, Houses::COACHING, [$name, $relation, $guardian, '+88017110043'.$mobile], array_map(fn (int $n) => (string) $batches[$n]->group_id, $in), $on, $i % 4 !== 2, $by, ['adult' => $relation === 'self']);
        }

        EduFeesDemo::fill($b, Houses::COACHING, $by);

        // Batch 44: two weeks of attendance, then the costs, then what the teachers earned by it (each by its own module).
        class_exists(EduDaysDemo::class) && EduDaysDemo::fill($b, Houses::COACHING, $by);
        CoachingCostsDemo::fill($b, $by);
        class_exists(EduPayDemo::class) && EduPayDemo::fill($b, $by);
    }
}
