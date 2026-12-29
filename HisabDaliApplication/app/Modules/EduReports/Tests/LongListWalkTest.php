<?php

namespace App\Modules\EduReports\Tests;

use App\Modules\EduFees\Support\Receipts;
use App\Modules\EduFees\Tests\FeeSetup;
use App\Modules\EduMessages\Support\MessageSettings;
use App\Modules\EduStudents\Models\EduStudent;
use App\Modules\SchoolGifts\Support\Gifts;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M73 Long lists of a school: more rows take no more questions to the database, and a page does not grow without end. Added by hand (batch 43). */
class LongListWalkTest extends TestCase
{
    use FeeSetup;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpEdu();
    }

    private function asks(string $url): int
    {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->get($url)->assertOk();
        $n = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $n;
    }

    public function test_the_pages_of_a_school_with_many_students(): void
    {
        [$five, $six] = [$this->group('পঞ্চম', 'ক'), $this->group('ষষ্ঠ')];
        $this->fee();
        $add = function (int $from, int $n) use ($five, $six): void {
            for ($i = $from; $i < $from + $n; $i++) {
                $s = $this->admit($i % 2 ? $five : $six, 'নমুনা '.$i, $i);
                $this->open();
                $i % 3 === 0 && Receipts::take($this->school, 'school', $this->guardianOf($s), Receipts::spread($this->school, 'school', $this->guardianOf($s), 20000), $this->paper(), $this->eduUserId());
                $i % 3 === 1 && Gifts::take($this->school, ['form_key' => (string) Str::uuid(), 'kind' => 'gift', 'paisa' => 10000, 'account_id' => $this->till(), 'day' => '2027-01-12', 'fund_id' => '', 'zakat_yes' => false, 'who' => 'new', 'name' => 'দাতা '.$i, 'mobile' => null, 'village' => null, 'party_id' => null, 'hide_name' => false, 'words' => null, 'nameless' => false], $this->eduUserId());
            }
        };
        $add(1, 6);
        $pages = [];
        foreach (['school_students.index', 'school_students.print', 'school_fees.index', 'school_fees.dues', 'school_fees.dues.print', 'school_fees.receipts', 'school_fees.month', 'school_fees.ask', 'school_messages.index', 'school_report.index', 'school_classes.index', 'school_gifts.index', 'school_gifts.reports', 'school_gifts.reports.donors', 'school_costs.index', 'home'] as $name) {
            $pages[$name] = route('panel.'.$name);
        }
        $pages['consent'] = route('panel.school_students.consent', ['group' => $five->id]);
        $pages['class'] = route('panel.school_classes.show', $five);
        $pages['up'] = route('panel.school_students.up', ['from' => $five->id, 'year' => 2027]);
        $pages['dues of class'] = route('panel.school_fees.dues', ['group' => $five->id]);
        $pages['report by class'] = route('panel.school_report.index', ['group' => $five->id]);
        array_map($this->asks(...), $pages); // warm
        $few = array_map($this->asks(...), $pages);
        $add(7, 60);
        $many = array_map($this->asks(...), $pages);
        $this->assertSame(66, EduStudent::query()->count());
        $grown = array_filter(array_map(fn (int $a, int $b) => $b > $a + 3 ? $a.' => '.$b : null, $few, $many));
        $this->assertSame([], array_combine(array_intersect_key(array_keys($pages), $grown), $grown));
        $this->assertSame([], array_filter($many, fn (int $n) => $n > 70));
        // One page of the list holds its share, the rest is on the next one.
        $first = $this->get($pages['school_students.index'])->assertOk();
        $this->assertSame([50, 66], [$first->viewData('students')->count(), $first->viewData('students')->total()]);
        $this->assertSame(16, $this->get($pages['school_students.index'].'?page=2')->assertOk()->viewData('students')->count());
    }
}
