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
use App\Modules\Parties\Models\Party;
use App\Modules\Sms\Support\BusinessSms;
use App\Modules\Sms\Support\SmsText;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * M73.03 A kind word by SMS about fees that are owed: one message to a
 * guardian with the sum of all his children, each told by class and roll,
 * never by name. Only about children for whom he said yes to SMS. What is to
 * be paid after this month is not called owed. By hand while the switch is
 * on; once a month by itself only while the second one is on too. Pattern:
 * FlatNotices\Support\Reminders. Added by hand (batch 43).
 */
final class DuesSms
{
    /**
     * Guardians of students who owe something, the oldest dues first.
     *
     * @return Collection<string, object{party: Party, list: Collection<int, EduStudent>, students: list<string>, without: int, sms_ok: bool, owed: int, since: string, until: string, body: string}> party id => row; owed: of the children the SMS is about (of all, when there was no yes)
     */
    public static function rows(Business $business, string $house, ?string $group = null): Collection
    {
        // A tutor asks nobody before the fee date (M75.04); an institution speaks of the whole month.
        $last = $house === Houses::TUTOR ? MessageSettings::today() : CarbonImmutable::now('Asia/Dhaka')->endOfMonth()->toDateString();
        $owed = [];

        foreach (Charges::state($business, $house) as $id => $state) {
            $due = array_values(array_filter($state['rows'], fn (array $r) => (int) $r['owed'] > 0 && (string) $r['due_on'] <= $last));

            if ($due !== []) {
                $days = array_map(fn (array $r) => (string) ($r['month'] ?? $r['due_on']), $due);
                $owed[(string) $id] = ['sum' => (int) array_sum(array_column($due, 'owed')), 'since' => min(array_map(strval(...), array_column($due, 'due_on'))), 'until' => max($days), 'months' => count(array_unique($days))];
            }
        }

        $students = self::students($business, $house, array_keys($owed));
        $yes = Consents::sms($business, $house, array_keys($owed));

        return $students->groupBy(fn (EduStudent $s) => (string) $s->party_id)->map(function (Collection $own) use ($business, $owed, $yes) {
            $agreed = $own->filter(fn (EduStudent $s) => $yes[(string) $s->getKey()] ?? false)->values();
            $about = $agreed->isEmpty() ? $own->values() : $agreed;
            $of = $about->map(fn (EduStudent $s) => $owed[(string) $s->getKey()]);
            [$sum, $until] = [(int) $of->sum('sum'), (string) $of->max('until')];
            $body = $own->first()->house === Houses::TUTOR ? FeeDaySms::text($business, $about, $sum, $until, $of->max('months') > 1 || $of->pluck('until')->unique()->count() > 1) : self::text($business, (string) $own->first()->house, $about, $sum, $until);

            return (object) ['party' => $own->first()->party, 'list' => $about, 'students' => $about->map(fn (EduStudent $s) => (string) $s->getKey())->all(), 'without' => $agreed->isEmpty() ? 0 : $own->count() - $agreed->count(), 'sms_ok' => $agreed->isNotEmpty(),
                'owed' => $sum, 'since' => (string) $of->min('since'), 'until' => $until, 'body' => $body];
        })->when($group !== null, fn (Collection $rows) => $rows->filter(fn (object $r) => $r->list->contains(fn (EduStudent $s) => $s->current->contains('group_id', $group))))
            ->sortBy(fn (object $r) => [$r->since, -$r->owed]);
    }

    /** @param Collection<int, EduStudent> $students */
    public static function text(Business $business, string $house, Collection $students, int $owed, string $until): string
    {
        return GuardianSms::words($business, fn () => __('edu_messages.text.dues', ['business' => GuardianSms::from($business), 'who' => GuardianSms::who($students->map(fn (EduStudent $s) => $s->plain())->all()), 'sum' => GuardianSms::sum($owed), 'until' => Rates::month($until)]).' '.(MessageSettings::of($business, $house)['words'] ?? ''));
    }

    /** What one could look like, with an invented sum, and how many SMS it takes. @return array{text: string, segments: int} */
    public static function example(Business $business, string $house): array
    {
        if ($house === Houses::TUTOR) {
            return FeeDaySms::example($business);
        }

        $text = GuardianSms::words($business, fn () => __('edu_messages.text.dues', ['business' => GuardianSms::from($business), 'who' => (string) __('edu_messages.text.somebody.'.$house), 'sum' => GuardianSms::sum(100000), 'until' => Rates::month(MessageSettings::today())]).' '.(MessageSettings::of($business, $house)['words'] ?? ''));

        return ['text' => $text, 'segments' => SmsText::segments($text)];
    }

    /**
     * Students of now whose guardian gets no SMS: no yes (or taken back), or no mobile that takes SMS. Whoever needs the paper is on this list.
     *
     * @return array{count: int, list: Collection<int, object{student: EduStudent, why: string}>} list: the first ones only
     */
    public static function without(Business $business, string $house, ?string $group = null): array
    {
        $all = Students::query($business, $house)->whereNull('edu_students.left_on')
            ->when($group !== null, fn ($q) => $q->whereHas('current', fn ($c) => $c->where('group_id', $group)))->with(['party', 'current.group'])->orderBy('edu_students.number')->get();
        $yes = Consents::sms($business, $house, $all->map(fn (EduStudent $s) => (string) $s->getKey())->all());
        $rows = $all->map(fn (EduStudent $s) => (object) ['student' => $s, 'why' => match (true) {
            ! ($yes[(string) $s->getKey()] ?? false) => 'not_agreed',
            BusinessSms::normalizeMobile($s->party?->mobile) === null || ! $s->party->canGetSms() => 'no_mobile',
            default => '',
        }])->filter(fn (object $r) => $r->why !== '')->values();

        return ['count' => $rows->count(), 'list' => $rows->take((int) MessageSettings::get('without_max'))];
    }

    /** The job: once a month, for institutions that switched it on. @return int how many were sent */
    public static function run(): int
    {
        $now = CarbonImmutable::now('Asia/Dhaka');
        $sent = 0;

        if (! GuardianSms::open()) {
            return 0;
        }

        foreach (Houses::keys() as $house) {
            Business::query()->whereNotIn('status', ['suspended', 'closed'])->whereRaw("COALESCE(settings->'edu_messages'->'{$house}'->>'dues', 'false') = 'true' AND COALESCE(settings->'edu_messages'->'{$house}'->>'monthly', 'false') = 'true'")
                ->whereExists(fn ($q) => $q->selectRaw('1')->from('business_modules')->whereColumn('business_modules.business_id', 'businesses.id')->where('module', Houses::get($house)['module'])->where('enabled', true))
                ->orderBy('id')->each(function (Business $business) use (&$sent, $house, $now) {
                    try {
                        $sent += self::ofMonth($business, $house, $now);
                    } catch (Throwable $e) {
                        // One institution never stops the others.
                        Log::warning('edu_messages.dues failed', ['business' => (string) $business->getKey(), 'error' => $e::class]);
                    }
                });
        }

        return $sent;
    }

    /** On the chosen day and a few days after it, so SMS that were used up can be bought. */
    private static function ofMonth(Business $business, string $house, CarbonImmutable $now): int
    {
        $first = MessageSettings::of($business, $house)['day'];

        if ($now->day < $first || $now->day >= $first + (int) MessageSettings::get('tries')) {
            return 0;
        }

        // Who had one this month, by itself or by hand, waits for the next.
        $had = EduMessage::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('house', $house)->where('kind', EduMessage::DUES)->where('day', '>=', $now->startOfMonth()->toDateString())->pluck('party_id')->map(strval(...))->all();
        $plan = GuardianSms::plan($business, $house, EduMessage::DUES, '', self::rows($business, $house)->except($had));

        return $plan['ready'] === [] ? 0 : GuardianSms::send($business, $house, EduMessage::DUES, '', $plan, null, true)['sent'];
    }

    /** @param list<string|int> $ids @return Collection<int, EduStudent> */
    private static function students(Business $business, string $house, array $ids): Collection
    {
        return $ids === [] ? new Collection : Students::query($business, $house)->whereIn('edu_students.id', array_map(strval(...), $ids))->with(['party', 'current.group'])->orderBy('edu_students.number')->get()->toBase()->filter(fn (EduStudent $s) => $s->party !== null)->values();
    }
}
