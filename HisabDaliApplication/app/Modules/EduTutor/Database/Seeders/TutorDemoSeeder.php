<?php

namespace App\Modules\EduTutor\Database\Seeders;

use App\Models\Business;
use App\Modules\EduBatches\Database\Seeders\EduDemo;
use App\Modules\EduDays\Database\Seeders\EduDaysDemo;
use App\Modules\EduFees\Support\Charges;
use App\Modules\EduFees\Support\Receipts;
use App\Modules\EduStudents\Support\Houses;
use App\Modules\EduStudents\Support\Students;
use App\Modules\EduTutor\Support\Tuitions;
use App\Modules\Ledger\Support\SystemAccounts;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/**
 * Local demo for M75: "নমুনা গৃহশিক্ষক" of রহিম উদ্দিন: three places, four
 * students (one pays his own sum, one is a grown-up who learns for himself),
 * two months of fees, one still owed, two weeks in the book of days. No SMS is
 * switched on or sent. Every name, number and sum is invented and marked
 * নমুনা. Safe to run again. Added by hand (batch 44).
 */
class TutorDemoSeeder extends Seeder
{
    public const BUSINESS = 'নমুনা গৃহশিক্ষক';

    public function run(): void
    {
        EduDemo::once(self::BUSINESS, Houses::TUTOR, 'M75', self::fill(...));
    }

    public static function business(): ?Business
    {
        return EduDemo::business(self::BUSINESS);
    }

    private static function fill(Business $b, string $by): void
    {
        $first = CarbonImmutable::parse(Charges::thisMonth())->subMonth()->toDateString();
        $who = fn (string $name, string $relation, string $guardian, int $mobile, bool $sms) => ['name' => $name, 'relation' => $relation, 'adult' => $relation === 'self', 'guardian_name' => $guardian, 'guardian_mobile' => '+88017110044'.$mobile, 'consent' => ['how' => 'paper', 'sms' => $sms], 'on' => $first, 'first_month' => $first, 'form_key' => (string) Str::uuid()];
        $place = fn (string $name, array $days, string $from, string $until, int $taka, int $day, string $pays, array $student) => Tuitions::create($b, ['place' => $name, 'weekdays' => $days, 'from' => $from, 'until' => $until, 'fee' => $taka * 100, 'due_day' => $day, 'pays' => $pays] + $student, $by);
        $seven = $place('নমুনা সপ্তম শ্রেণি, গণিত', ['sat', 'mon', 'wed'], '17:00', '18:30', 2000, 5, 'after', $who('নমুনা রাফি', 'mother', 'নমুনা অভিভাবক সালমা', 31, true));
        Tuitions::addStudent($seven, ['fee' => 150000] + $who('নমুনা তাসনিম', 'father', 'নমুনা অভিভাবক কামাল', 32, false), $by);
        $place('নমুনা নবম শ্রেণি, ইংরেজি', ['sun', 'tue'], '17:00', '18:30', 2500, 1, 'ahead', $who('নমুনা মেহেদী', 'father', 'নমুনা অভিভাবক আলম', 33, true));
        $place('নমুনা স্পোকেন ইংরেজি', ['fri'], '10:00', '11:30', 1500, 10, 'ahead', $who('নমুনা জাহিদ', 'self', 'নমুনা জাহিদ', 34, true));
        $till = (string) SystemAccounts::ensure($b, '1010')->getKey();

        // The month before is paid by all but the last one.
        foreach (Students::query($b, Houses::TUTOR)->with('party')->orderBy('number')->limit(3)->get() as $s) {
            $row = collect(Charges::state($b, Houses::TUTOR, [(string) $s->getKey()])[(string) $s->getKey()]['rows'])->firstWhere('month', $first);
            $row === null || Receipts::take($b, Houses::TUTOR, $s->party, [$row['id'] => $row['owed']], ['account_id' => $till, 'day' => Charges::today(), 'key' => (string) Str::uuid()], $by);
        }

        EduDaysDemo::fill($b, Houses::TUTOR, $by);
    }
}
