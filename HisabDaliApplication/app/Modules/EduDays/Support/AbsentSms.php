<?php

namespace App\Modules\EduDays\Support;

use App\Models\Business;
use App\Modules\EduBatches\Support\Lessons;
use App\Modules\EduDays\Models\EduPresence;
use App\Modules\EduDays\Models\EduSession;
use App\Modules\EduMessages\Models\EduMessage;
use App\Modules\EduMessages\Support\EduMessageException;
use App\Modules\EduMessages\Support\GuardianSms;
use App\Modules\EduMessages\Support\MessageSettings;
use App\Modules\EduStudents\Models\EduConsent;
use App\Modules\EduStudents\Models\EduStudent;
use App\Modules\EduStudents\Support\Consents;
use App\Modules\EduStudents\Support\EduSettings;
use App\Modules\EduStudents\Support\Houses;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * M74.03 A few kind words by SMS to the guardian of who was not in a lesson:
 * centre, batch, day and "ছাত্র নং ১২", never a name. Only for "did not come",
 * not for who was late or said it before; only with a yes to SMS; once for a
 * student and a day, however many batches he has. By hand from the page of the
 * lesson while the switch is on; by itself, a while after the attendance was
 * saved so that a slip can be put right, only while the second one is on too.
 * Everything else is EduMessages\Support\GuardianSms. Added by hand (batch 44).
 */
final class AbsentSms
{
    /**
     * How it stands for a lesson.
     *
     * @return array{absent: int, block: ?string, plan: ?array<string, mixed>, sent: int} block: off, old; null = can be looked at. absent: how many are "did not come"
     */
    public static function state(Business $b, EduSession $s): array
    {
        $rows = self::rows($b, $s);
        $sent = $rows->isEmpty() ? 0 : EduMessage::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->where('kind', EduMessage::ABSENT)->whereIn('ref_id', $rows->pluck('ref')->all())->where('state', EduMessage::SENT)->count();
        $block = match (true) {
            ! MessageSettings::of($b, (string) $s->house)['absent'] => 'off',
            self::isOld($s) => 'old',
            default => null,
        };

        return ['absent' => $rows->count(), 'block' => $block, 'plan' => $block !== null || $rows->isEmpty() ? null : GuardianSms::plan($b, (string) $s->house, EduMessage::ABSENT, '', $rows), 'sent' => $sent];
    }

    /**
     * Who did not come, each student for himself.
     *
     * @return Collection<string, object{key: string, ref: string, party: \App\Modules\Parties\Models\Party, student: EduStudent, students: list<string>, sms_ok: bool, older: bool, body: string}> student id => row; older: said yes to a text that did not speak of this yet
     */
    public static function rows(Business $b, EduSession $s): Collection
    {
        $students = EduPresence::query()->withoutGlobalScope('business')->where('session_id', $s->getKey())->where('state', EduPresence::ABSENT)->with(['student.party', 'student.current.group'])->get()
            ->map(fn (EduPresence $p) => $p->student)->filter(fn (?EduStudent $x) => $x?->party !== null && $x->wiped_at === null)->sortBy('number');
        $now = Consents::now($b, (string) $s->house, $students->map(fn (EduStudent $x) => (string) $x->getKey())->values()->all());
        // A yes to an older text was one to SMS on dues and receipts only.
        $yes = fn (string $id) => ($now[$id][EduConsent::DATA] ?? null)?->given === true && Consents::covers($now[$id][EduConsent::SMS] ?? null, Sessions::CONSENT);
        $older = fn (string $id) => ! $yes($id) && ($now[$id][EduConsent::DATA] ?? null)?->given === true && ($now[$id][EduConsent::SMS] ?? null)?->given === true;
        $day = $s->day->toDateString();

        return $students->mapWithKeys(fn (EduStudent $x) => [(string) $x->getKey() => (object) ['key' => (string) $x->getKey(), 'ref' => self::ref((string) $x->getKey(), $day), 'party' => $x->party, 'student' => $x, 'students' => [(string) $x->getKey()], 'sms_ok' => $yes((string) $x->getKey()), 'older' => $older((string) $x->getKey()), 'body' => self::text($b, $s, $x)]]);
    }

    /** By hand. @param list<string>|null $pick ids of students @return array{sent: int, failed: int, empty: bool} @throws EduMessageException absent_off, absent_old, hours, nobody, balance */
    public static function send(Business $b, EduSession $s, ?array $pick, string $userId): array
    {
        $plan = self::plan($b, $s, $pick);

        return GuardianSms::send($b, (string) $s->house, EduMessage::ABSENT, '', $plan, $userId);
    }

    /** @param list<string>|null $pick @return array<string, mixed> as GuardianSms::plan() @throws EduMessageException absent_off, absent_old */
    public static function plan(Business $b, EduSession $s, ?array $pick = null): array
    {
        MessageSettings::of($b, (string) $s->house)['absent'] || throw new EduMessageException('absent_off');
        self::isOld($s) && throw new EduMessageException('absent_old');

        return GuardianSms::plan($b, (string) $s->house, EduMessage::ABSENT, '', self::rows($b, $s), $pick);
    }

    /** What one could look like. */
    public static function example(Business $b): string
    {
        return GuardianSms::words($b, fn () => __('edu_days.sms.text', ['business' => GuardianSms::from($b), 'batch' => (string) __('edu_days.sms.batch'), 'day' => Display::date(CarbonImmutable::parse(Lessons::today())), 'who' => (string) __('edu_students.student_no', ['n' => Display::number(12)])]));
    }

    /** The job: lessons whose attendance was saved some minutes ago; one of the evening goes the next morning. @return int how many were sent */
    public static function run(): int
    {
        if (! GuardianSms::open()) {
            return 0;
        }

        $sent = 0;
        $now = CarbonImmutable::now();

        Business::query()->whereNotIn('status', ['suspended', 'closed'])->whereRaw("COALESCE(settings->'edu_messages'->'coaching'->>'absent', 'false') = 'true' AND COALESCE(settings->'edu_messages'->'coaching'->>'absent_self', 'false') = 'true'")
            ->whereExists(fn ($q) => $q->selectRaw('1')->from('business_modules')->whereColumn('business_modules.business_id', 'businesses.id')->where('module', Houses::get(Houses::COACHING)['module'])->where('enabled', true))
            ->orderBy('id')->each(function (Business $b) use (&$sent, $now) {
                $since = max($now->subDay(), CarbonImmutable::parse(MessageSettings::of($b, Houses::COACHING)['absent_since'] ?? 'now'));

                foreach (Sessions::query($b, Houses::COACHING)->where('state', EduSession::HELD)->where('taken_at', '>=', $since)->where('taken_at', '<=', $now->subMinutes(DaySettings::get('sms_after')))
                    ->where('day', '>=', self::firstDay())->with('group')->orderBy('taken_at')->get() as $s) {
                    try {
                        $plan = self::plan($b, $s);

                        if ($plan['ready'] === []) {
                            continue;
                        }

                        $done = GuardianSms::send($b, Houses::COACHING, EduMessage::ABSENT, '', $plan, null, true);
                        $sent += $done['sent'];

                        if ($done['empty']) {
                            break;
                        }
                    } catch (Throwable $e) {
                        // One lesson never stops the others.
                        Log::warning('edu_days.absent failed', ['session' => (string) $s->getKey(), 'error' => $e::class]);
                    }
                }
            });

        return $sent;
    }

    /** The attendance of a student is taken off: the SMS that told of it say it too, so neither the row, nor the words, nor to whom it went stays. That one was paid for does. */
    public static function wipe(string $studentId): void
    {
        $rows = DB::table('edu_messages')->where('kind', EduMessage::ABSENT)->whereJsonContains('students', $studentId)->pluck('id')->map(strval(...))->all();

        if ($rows !== []) {
            self::silence(DB::table('sms_messages')->where('ref_type', (new EduMessage)->getMorphClass())->whereIn('ref_id', $rows));
            DB::table('edu_messages')->whereIn('id', $rows)->delete();
        }
    }

    /** M01.05: called by Sessions::forget for the closed businesses of a deleted account. @param list<string> $businesses */
    public static function forget(array $businesses): void
    {
        self::silence(DB::table('sms_messages')->whereIn('business_id', $businesses)->where('purpose', GuardianSms::ABSENT));
    }

    private static function silence(Builder $sms): void
    {
        $sms->update(['mobile' => '', 'party_id' => null, 'body' => '']);
    }

    /** Older than yesterday: an SMS about it would only surprise. */
    private static function isOld(EduSession $s): bool
    {
        return $s->day->toDateString() < self::firstDay();
    }

    private static function firstDay(): string
    {
        return CarbonImmutable::parse(Lessons::today())->subDay()->toDateString();
    }

    /** One for a student and a day of lessons: 36 signs that say nothing by themselves. */
    private static function ref(string $studentId, string $day): string
    {
        return substr(hash('sha256', $studentId.'|'.$day), 0, 36);
    }

    private static function text(Business $b, EduSession $s, EduStudent $x): string
    {
        return GuardianSms::words($b, fn () => __('edu_days.sms.'.($x->relation === 'self' ? 'text_self' : 'text'), ['business' => GuardianSms::from($b), 'batch' => $s->group->label(), 'day' => Display::date($s->day), 'who' => (string) __('edu_students.student_no', ['n' => EduSettings::num($x->number)])]));
    }
}
