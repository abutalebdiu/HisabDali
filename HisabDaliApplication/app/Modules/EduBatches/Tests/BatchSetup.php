<?php

namespace App\Modules\EduBatches\Tests;

use App\Modules\EduBatches\Models\EduBatch;
use App\Modules\EduBatches\Models\EduTeacher;
use App\Modules\EduBatches\Support\Batches;
use App\Modules\EduBatches\Support\BatchException;
use App\Modules\EduBatches\Support\Lessons;
use App\Modules\EduBatches\Support\Teachers;
use App\Modules\EduStudents\Support\EduException;
use App\Modules\EduStudents\Tests\EduSetup;
use Closure;
use Illuminate\Support\Str;

/** M74.01 The coaching centre of EduSetup, open: Tuesday 12 January 2027, 11:00 in Dhaka. Added by hand (batch 43). */
trait BatchSetup
{
    use EduSetup;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpEdu('coaching');
    }

    /** @param array<string, mixed> $more */
    protected function batch(string $name = 'Batch A', array $more = []): EduBatch
    {
        return Batches::create($this->coaching, $more + ['form_key' => (string) Str::uuid(), 'name' => $name, 'subject' => 'Mathematics', 'starts_on' => '2027-01-02', 'ends_on' => null, 'seats' => null], $this->eduUserId());
    }

    protected function teacher(string $name = 'Teacher One'): EduTeacher
    {
        return Teachers::add($this->coaching, ['name' => $name], $this->eduUserId());
    }

    /** @param list<string> $days @param array<string, mixed> $more */
    protected function lesson(EduBatch $batch, array $days = ['sat', 'mon', 'wed'], string $from = '17:00', string $until = '18:30', array $more = [], bool $same = false): \App\Models\Schedule
    {
        return Lessons::write($batch, $more + ['weekdays' => $days, 'from' => $from, 'until' => $until, 'room' => null, 'teacher' => null, 'starts_on' => '2027-01-02', 'ends_on' => null], $this->eduUserId(), $same);
    }

    protected function refusal(Closure $do): ?string
    {
        try {
            $do();
        } catch (BatchException|EduException $e) {
            $this->assertStringNotContainsString('.errors.', $e->userMessage());

            return $e->reason;
        }

        return null;
    }

    /** "17:00 Batch A" of a day; "-" in front when it is off. @return list<string> */
    protected function dayList(string $day): array
    {
        return Lessons::on($this->coaching, $day)->map(fn (object $l) => ($l->off ? '-' : '').$l->from.' '.$l->group->label())->all();
    }

    /** The page in English: opens, no missing word, no Bangla left. */
    protected function english(string $url): string
    {
        $html = strstr((string) $this->withSession(['locale' => 'en'])->get($url)->assertOk()->getContent(), '<h1') ?: '';
        $this->assertSame(0, preg_match('/(?<![\w.\/])(coaching_batches|coaching_teachers|edu_students|edu_fees|ui)\.[a-z_]+(\.[a-z_0-9]+)*(?![\w(\/])/', $html, $m), $url.': '.($m[0] ?? ''));
        $html = str_replace([$this->coaching->name, $this->coachingOwner->name], '', (string) preg_replace('/<(script|style|header|aside|footer)\b.*?<\/\1>/su', '', $html));
        $this->assertSame(0, preg_match('/.{0,60}[ক-হ]+.{0,40}/u', $html, $m), $url.': '.($m[0] ?? ''));

        return $html;
    }
}
