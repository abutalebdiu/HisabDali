<?php

namespace App\Modules\EduDays\Tests;

use App\Models\Business;
use App\Models\User;
use App\Modules\EduBatches\Models\EduBatch;
use App\Modules\EduBatches\Support\Batches;
use App\Modules\EduBatches\Support\Lessons;
use App\Modules\EduBatches\Tests\BatchSetup;
use App\Modules\EduDays\Models\EduSession;
use App\Modules\EduDays\Support\DayException;
use App\Modules\EduDays\Support\Sessions;
use App\Modules\EduMessages\Support\EduMessageException;
use App\Modules\EduStudents\Support\Houses;
use App\Support\Access\CurrentBusiness;
use Carbon\Carbon;
use Closure;
use Illuminate\Support\Str;

/** M74.03, M75.03 The coaching centre of BatchSetup with a running batch, and a tutor. Tuesday 12 January 2027, 11:00 in Dhaka. Added by hand (batch 44). */
trait DaySetup
{
    use BatchSetup;

    protected function clock(string $time): void
    {
        Carbon::setTestNow(Carbon::parse($time, 'Asia/Dhaka')->utc());
    }

    /** @param array<string, mixed> $more */
    protected function writeDay(EduBatch $batch, string $day, array $more = [], ?Business $b = null, string $house = Houses::COACHING): EduSession
    {
        return Sessions::write($b ?? $this->coaching, $house, $more + ['group' => (string) $batch->group_id, 'day' => $day, 'from' => '17:00', 'state' => 'held', 'form_key' => (string) Str::uuid()], (string) auth()->id());
    }

    /** What the form of a lesson sends. @param array<string, mixed> $more @return array<string, mixed> */
    protected function dayForm(EduBatch $batch, string $day, array $more = []): array
    {
        return $more + ['form_key' => (string) Str::uuid(), 'group' => (string) $batch->group_id, 'day' => $day, 'from' => '17:00', 'until' => '18:30', 'state' => 'held'];
    }

    protected function refusedDay(Closure $do): ?string
    {
        try {
            $do();
        } catch (DayException|EduMessageException $e) {
            $this->assertStringNotContainsString('.errors.', $e->userMessage());

            return $e->reason;
        }

        return null;
    }

    /** @return array{0: Business, 1: User, 2: EduBatch} a tutor who has a place on Sunday and Tuesday from 17:00 to 18:30; he is signed in */
    protected function tutor(): array
    {
        ['user' => $user, 'business' => $b] = $this->signInOwner('tutor');
        $place = Batches::create($b, ['form_key' => (string) Str::uuid(), 'name' => 'Class seven, Mathematics', 'starts_on' => '2027-01-02', 'ends_on' => null, 'seats' => null], (string) $user->getKey(), Houses::TUTOR);
        Lessons::write($place, ['weekdays' => ['sun', 'tue'], 'from' => '17:00', 'until' => '18:30', 'starts_on' => '2027-01-02', 'ends_on' => null], (string) $user->getKey());
        $this->actingAs($user)->withSession([CurrentBusiness::SESSION_KEY => $b->getKey()]);
        $this->freshAccess();
        $this->openBusinessAs($user, $b);

        return [$b, $user, $place];
    }

    /** The page in English: opens, no word is missing. */
    protected function whole(string $url, string $lang = 'en'): string
    {
        $html = (string) $this->withSession(['locale' => $lang])->get($url)->assertOk()->getContent();
        preg_match_all('/\b(edu_days|edu_messages|edu_students|coaching_batches)\.[a-z_]+(\.[a-z_0-9]+)*\b(?!["\/])/', strip_tags((string) preg_replace('/<(script|style).*?<\/\1>/s', '', $html)), $keys);
        $this->assertSame([], $keys[0], $url);

        return $html;
    }
}
