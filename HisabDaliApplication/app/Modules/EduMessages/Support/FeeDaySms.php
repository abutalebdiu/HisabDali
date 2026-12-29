<?php

namespace App\Modules\EduMessages\Support;

use App\Models\Business;
use App\Modules\EduFees\Support\Charges;
use App\Modules\EduMessages\Models\EduMessage;
use App\Modules\EduStudents\Models\EduStudent;
use App\Modules\EduStudents\Support\Consents;
use App\Modules\EduStudents\Support\Houses;
use App\Modules\EduStudents\Support\Students;
use App\Modules\FlatCharges\Support\Rates;
use App\Modules\Sms\Support\SmsText;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * M75.04 A private tutor is shy to ask: on the fee date of a place an SMS says
 * it for him, once, and once more after as many days as he chose while the
 * month is still owed. Off at the start; a switch for all (MessageSettings
 * "remind") and one for each place (edu_batches.remind); only with the yes to
 * SMS; never before the fee date, never more than two for a month of a
 * student, one written by hand after the fee date counted too; nothing once it
 * is paid, since what is owed is read when it goes. Everything else (hours,
 * balance, once a day, the row taken first) is GuardianSms. Added by hand
 * (batch 44).
 */
final class FeeDaySms
{
    /** After how many days once more; 0 = not again. */
    public const AGAIN = [0, 3, 5, 7];

    private const HOUSE = Houses::TUTOR;

    /**
     * The words, gentle and without name or number of the child: whose fee,
     * which month, how much.
     *
     * @param  Collection<int, EduStudent>  $students
     * @param  ?string  $month  a day of it; null = no month to name
     * @param  bool  $until  what is owed up to this month, not only of it
     */
    public static function text(Business $business, Collection $students, int $owed, ?string $month, bool $until = false): string
    {
        // Somebody who learns for himself is not told of his child.
        $whose = $students->isNotEmpty() && $students->every(fn (EduStudent $s) => $s->relation === 'self') ? 'self' : 'child';

        return GuardianSms::words($business, fn () => __('edu_messages.text.tutor.dues', ['business' => GuardianSms::from($business), 'whose' => __('edu_messages.text.tutor.'.$whose),
            'month' => $month === null ? '' : __('edu_messages.text.tutor.'.($until ? 'until' : 'month'), ['month' => Rates::month($month)]), 'sum' => GuardianSms::sum($owed)]).' '.(MessageSettings::of($business, self::HOUSE)['words'] ?? ''));
    }

    /** What one could look like, with an invented sum. @return array{text: string, segments: int} */
    public static function example(Business $business): array
    {
        $text = self::text($business, new Collection, 100000, MessageSettings::today());

        return ['text' => $text, 'segments' => SmsText::segments($text)];
    }

    /**
     * Who is reminded today, by month: rows as GuardianSms::plan() takes them.
     *
     * @return array<string, Collection<string, object{party: \App\Modules\Parties\Models\Party, students: list<string>, sms_ok: bool, body: string}>> "m:2026-12" => party id => row
     */
    public static function rows(Business $business): array
    {
        $today = MessageSettings::today();
        [$again, $tries] = [(int) MessageSettings::of($business, self::HOUSE)['again'], (int) MessageSettings::get('tries')];
        $places = DB::table('edu_batches')->where('business_id', $business->getKey())->whereNotNull('due_day')->where('remind', true)->pluck('group_id')->flip();
        $due = [];

        foreach ($places->isEmpty() ? [] : Charges::state($business, self::HOUSE) as $state) {
            foreach ($state['rows'] as $r) {
                $r['month'] !== null && $r['owed'] > 0 && (string) $r['due_on'] <= $today && $places->has((string) $r['group_id']) && $due[] = $r;
            }
        }

        // What is long past is for the tutor to speak of, not for a machine.
        $reach = CarbonImmutable::parse($today)->subDays(max(self::AGAIN) + 2 * $tries)->toDateString();
        $due = array_values(array_filter($due, fn (array $r) => (string) $r['due_on'] > $reach));

        if ($due === []) {
            return [];
        }

        $ids = array_values(array_unique(array_column($due, 'student_id')));
        $sent = EduMessage::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('house', self::HOUSE)->where('kind', EduMessage::DUES)->where('day', '>', $reach)->where('state', '<>', EduMessage::FAILED)->toBase()->get(['students', 'ref_id', 'day']);
        $go = [];

        foreach ($due as $r) {
            $ref = 'm:'.substr((string) $r['month'], 0, 7);
            $had = $sent->filter(fn (object $m) => in_array($r['student_id'], (array) json_decode((string) $m->students, true), true) && ($m->ref_id === $ref || ($m->ref_id === '' && substr((string) $m->day, 0, 10) >= (string) $r['due_on'])));
            $since = (int) CarbonImmutable::parse($r['due_on'])->diffInDays(CarbonImmutable::parse($today));
            $first = $had->isEmpty() && $since < $tries;
            $second = $again > 0 && $had->count() === 1 && $since >= $again && $since < $again + 2 * $tries && CarbonImmutable::parse((string) $had->first()->day)->diffInDays(CarbonImmutable::parse($today)) >= $again;
            ($first || $second) && $go[$ref][$r['student_id']] = ['owed' => ($go[$ref][$r['student_id']]['owed'] ?? 0) + (int) $r['owed'], 'month' => (string) $r['month']];
        }

        $students = Students::query($business, self::HOUSE)->whereIn('edu_students.id', $ids)->with('party')->orderBy('edu_students.number')->get()->toBase()->filter(fn (EduStudent $s) => $s->party !== null);
        $yes = Consents::sms($business, self::HOUSE, $ids);

        // Only children for whom he said yes to SMS are spoken of at all.
        return array_filter(array_map(fn (array $of) => $students->filter(fn (EduStudent $s) => isset($of[(string) $s->getKey()]) && ($yes[(string) $s->getKey()] ?? false))->groupBy(fn (EduStudent $s) => (string) $s->party_id)
            ->map(fn (Collection $own) => (object) ['party' => $own->first()->party, 'students' => $own->map(fn (EduStudent $s) => (string) $s->getKey())->values()->all(), 'sms_ok' => true,
                'body' => self::text($business, $own, (int) $own->sum(fn (EduStudent $s) => $of[(string) $s->getKey()]['owed']), $of[(string) $own->first()->getKey()]['month'])]), $go), fn (Collection $rows) => $rows->isNotEmpty());
    }

    /** The job: every hour in which SMS go, for tutors who switched it on. @return int how many were sent */
    public static function run(): int
    {
        $sent = 0;

        if (! GuardianSms::open()) {
            return 0;
        }

        Business::query()->whereNotIn('status', ['suspended', 'closed'])->whereRaw("COALESCE(settings->'edu_messages'->'tutor'->>'dues', 'false') = 'true' AND COALESCE(settings->'edu_messages'->'tutor'->>'remind', 'false') = 'true'")
            ->whereExists(fn ($q) => $q->selectRaw('1')->from('business_modules')->whereColumn('business_modules.business_id', 'businesses.id')->where('module', Houses::get(self::HOUSE)['module'])->where('enabled', true))
            ->orderBy('id')->each(function (Business $business) use (&$sent) {
                try {
                    foreach (self::rows($business) as $ref => $rows) {
                        $plan = GuardianSms::plan($business, self::HOUSE, EduMessage::DUES, $ref, $rows);
                        $done = $plan['ready'] === [] ? null : GuardianSms::send($business, self::HOUSE, EduMessage::DUES, $ref, $plan, null, true);
                        $sent += $done['sent'] ?? 0;

                        if ($done['empty'] ?? false) {
                            break;
                        }
                    }
                } catch (Throwable $e) {
                    // One tutor never stops the others.
                    Log::warning('edu_messages.fee_day failed', ['business' => (string) $business->getKey(), 'error' => $e::class]);
                }
            });

        return $sent;
    }
}
