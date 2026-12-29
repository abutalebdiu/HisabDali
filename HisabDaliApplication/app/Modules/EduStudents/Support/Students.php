<?php

namespace App\Modules\EduStudents\Support;

use App\Models\Business;
use App\Modules\CommunityPeople\Support\People;
use App\Modules\EduDays\Support\Sessions;
use App\Modules\EduFees\Support\Charges;
use App\Modules\EduStudents\Models\EduConsent;
use App\Modules\EduStudents\Models\EduEnrolment;
use App\Modules\EduStudents\Models\EduGroup;
use App\Modules\EduStudents\Models\EduStudent;
use App\Modules\Parties\Models\Party;
use App\Modules\Parties\Support\PartyRoles;
use App\Support\Audit\Audit;
use App\Support\BanglaInput;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M73.01, M74.02 The only writer of edu_students and edu_enrolments:
 * somebody is admitted, changes class or batch, leaves, comes back, and his
 * name is taken off. The guardian is a party of M10 with the role guardian,
 * one for a mobile, so brothers and sisters stand under one person.
 *
 * Most students are children: the change log holds the number, never a name,
 * and nobody is written without the consent of the guardian (Consents).
 * After each step the fees are told (EduFees\Support\Charges::follow). Added
 * by hand (batch 43).
 */
final class Students
{
    /** @return Builder<EduStudent> */
    public static function query(Business $business, string $house): Builder
    {
        return EduStudent::query()->withoutGlobalScope('business')->where('edu_students.business_id', $business->getKey())->where('edu_students.house', $house);
    }

    public static function find(Business $business, string $house, ?string $id): ?EduStudent
    {
        return $id !== null && Str::isUuid($id) ? self::query($business, $house)->with(['party', 'current.group'])->find($id) : null;
    }

    /**
     * Who is in a class, by roll: today and later, or on one day.
     *
     * @return Collection<int, EduEnrolment> with student, party and group
     */
    public static function inGroup(Business $business, string $house, string $groupId, ?string $day = null): Collection
    {
        return EduEnrolment::query()->withoutGlobalScope('business')->where('edu_enrolments.business_id', $business->getKey())->where('edu_enrolments.house', $house)->where('edu_enrolments.group_id', $groupId)
            ->join('edu_students', 'edu_students.id', '=', 'edu_enrolments.student_id')->select('edu_enrolments.*')
            ->when($day === null, fn (Builder $q) => $q->whereNull('edu_enrolments.until_on'))
            ->when($day !== null, fn (Builder $q) => $q->where('edu_enrolments.from_on', '<=', $day)->where(fn (Builder $w) => $w->whereNull('edu_enrolments.until_on')->orWhere('edu_enrolments.until_on', '>=', $day)))
            ->with(['student.party', 'student.current.group', 'group'])->orderByRaw('edu_enrolments.roll asc nulls last')->orderBy('edu_students.number')->get();
    }

    /** The children of a guardian, those of now first. @return Collection<int, EduStudent> */
    public static function of(Party $guardian, string $house): Collection
    {
        return EduStudent::query()->withoutGlobalScope('business')->where('business_id', $guardian->business_id)->where('house', $house)->where('party_id', $guardian->getKey())
            ->with('current.group')->orderByRaw('left_on is not null')->orderBy('number')->get()->each(fn (EduStudent $s) => $s->setRelation('party', $guardian));
    }

    /** What is still owed. @param list<string> $ids @return array<string, int> student id => paisa */
    public static function owed(Business $business, string $house, array $ids): array
    {
        if ($ids === [] || ! class_exists(Charges::class)) {
            return array_fill_keys($ids, 0);
        }

        return array_map(fn (array $s) => (int) $s['owed'], Charges::state($business, $house, $ids)) + array_fill_keys($ids, 0);
    }

    // ------------------------------------------------------------------ writing

    /**
     * Somebody is admitted. A form sent twice (form_key) does it once.
     *
     * @param  array<string, mixed>  $data  name, relation, party_id or guardian_name and guardian_mobile, same (the mobile or name is that person), again (another person of that name), adult (self: 18 or older),
     *                                      groups: list<string>, year, roll or rolls (group id => roll), on, over (a full class all the same), consent: {how, sms}, form_key
     *
     * @throws EduException consent, name, relation, adult, party, guardian, mobile_other, same_name, groups, group, one_class, full, roll_used, on
     */
    public static function admit(Business $business, string $house, array $data, string $userId): EduStudent
    {
        return DB::transaction(function () use ($business, $house, $data, $userId) {
            EduSettings::lock($business, $house);
            $key = $data['form_key'] ?? null;

            if ($key !== null && ($done = EduStudent::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('form_key', $key)->first()) !== null) {
                return $done;
            }

            $consent = (array) ($data['consent'] ?? []);
            in_array($consent['how'] ?? null, EduConsent::HOWS, true) || throw new EduException('consent', [], 'consent_how');
            $name = trim((string) ($data['name'] ?? ''));
            $name === '' && throw new EduException('name', [], 'name');
            $on = (string) ($data['on'] ?? EduSettings::today());
            self::dayFits($on, 'on');
            $party = self::guardian($business, $house, $data);
            $student = new EduStudent;
            $student->forceFill([
                'business_id' => $business->getKey(), 'house' => $house, 'number' => 1 + (int) self::query($business, $house)->max('number'), 'party_id' => $party->getKey(),
                'relation' => self::relation($house, $data), 'admitted_on' => $on, 'form_key' => $key, 'created_by' => $userId,
            ]);
            $student->name = $name;
            $student->save();
            PartyRoles::open($party, 'guardian');
            self::intoGroups($business, $student, $data, $on, $userId);
            self::consent($student, $consent, min($on, EduSettings::today()), $userId);
            self::log('admitted', $student);

            return self::done($student);
        });
    }

    /**
     * Name, relation, first day and rolls put right.
     *
     * @param  array{name?: string, relation?: string, adult?: bool, on?: string, rolls?: array<string, ?int>, year?: ?int}  $data
     *
     * @throws EduException name, relation, adult, on_first, roll_used, wiped
     */
    public static function change(EduStudent $student, array $data): EduStudent
    {
        return DB::transaction(function () use ($student, $data) {
            [, $row] = self::fresh($student);
            $row->wiped_at === null || throw new EduException('wiped');
            $fields = [];

            if (array_key_exists('name', $data) && trim((string) $data['name']) !== (string) $row->name) {
                trim((string) $data['name']) === '' && throw new EduException('name', [], 'name');
                $row->name = trim((string) $data['name']);
                $fields[] = 'name';
            }

            if (array_key_exists('relation', $data) && $data['relation'] !== $row->relation) {
                $row->relation = self::relation($row->house, $data);
                $fields[] = 'relation';
            }

            if (filled($data['on'] ?? null) && $data['on'] !== $row->admitted_on->toDateString()) {
                self::firstDay($row, (string) $data['on']);
                $fields[] = 'on';
            }

            foreach ($row->current()->get() as $e) {
                $id = (string) $e->group_id;
                $new = ['roll' => array_key_exists($id, $data['rolls'] ?? []) ? $data['rolls'][$id] : $e->roll, 'year' => $row->house === Houses::SCHOOL && filled($data['year'] ?? null) ? (int) $data['year'] : $e->year];

                if ($new['roll'] !== $e->roll || $new['year'] !== $e->year) {
                    self::rollFree($e->group, $new['roll'], $new['year'], $row);
                    $e->forceFill($new)->save();
                    $fields[] = 'roll';
                }
            }

            $row->save();
            $fields === [] || self::log('changed', $row, ['fields' => array_values(array_unique($fields))]);

            return self::done($row);
        });
    }

    /**
     * Another guardian from now on. His own yes is needed: that of the one
     * before does not count for him.
     *
     * @param  array<string, mixed>  $data  as admit(): party_id or guardian_name, guardian_mobile, same, again; relation, consent
     *
     * @throws EduException consent, same_guardian and as admit()
     */
    public static function guardianChange(EduStudent $student, array $data, string $userId): EduStudent
    {
        return DB::transaction(function () use ($student, $data, $userId) {
            [$business, $row] = self::fresh($student);
            $row->wiped_at === null || throw new EduException('wiped');
            $consent = (array) ($data['consent'] ?? []);
            in_array($consent['how'] ?? null, EduConsent::HOWS, true) || throw new EduException('consent', [], 'consent_how');
            $party = self::guardian($business, $row->house, $data);
            (string) $party->getKey() === (string) $row->party_id && throw new EduException('same_guardian', ['name' => (string) $party->name], 'guardian_name');
            $row->forceFill(['party_id' => $party->getKey(), 'relation' => self::relation($row->house, $data)])->save();
            $row->setRelation('party', $party);
            PartyRoles::open($party, 'guardian');
            self::consent($row, $consent, EduSettings::today(), $userId);
            self::log('guardian', $row);

            return self::done($row);
        });
    }

    /**
     * To another class or section, or the same class in a new year: the old
     * one ends the day before.
     *
     * @throws EduException not_in, group, same_place, day_later, day_first, full, roll_used
     */
    public static function move(EduStudent $student, string $fromGroup, string $toGroup, string $day, ?int $roll, ?int $year, string $userId, bool $over = false): EduStudent
    {
        return DB::transaction(function () use ($student, $fromGroup, $toGroup, $day, $roll, $year, $userId, $over) {
            [$business, $row] = self::fresh($student);
            $old = $row->current->first(fn (EduEnrolment $e) => (string) $e->group_id === strtolower($fromGroup)) ?? throw new EduException('not_in');
            $year = $row->house === Houses::SCHOOL ? ($year ?? $old->year) : null;
            strtolower($toGroup) === (string) $old->group_id && $year === $old->year && throw new EduException('same_place', [], 'group');
            self::pastDay($day);
            $day < $old->from_on->toDateString() && throw new EduException('day_first', ['date' => Display::date($old->from_on)], 'day');
            self::end($old, CarbonImmutable::parse($day)->subDay()->toDateString(), 'moved');
            self::put($business, $row, $toGroup, $day, $roll, $year, $userId, $over);
            self::log('moved', $row);

            return self::done($row);
        });
    }

    /** One more batch of a coaching centre. @throws EduException one_class, group, there, full, roll_used */
    public static function join(EduStudent $student, string $groupId, string $day, ?int $roll, string $userId, bool $over = false): EduStudent
    {
        return DB::transaction(function () use ($student, $groupId, $day, $roll, $userId, $over) {
            [$business, $row] = self::fresh($student);
            $row->isHere() || throw new EduException('left_already');
            self::dayFits($day, 'day');
            $day < $row->admitted_on->toDateString() && throw new EduException('day_first', ['date' => Display::date($row->admitted_on)], 'day');
            self::put($business, $row, $groupId, $day, $roll, $row->house === Houses::SCHOOL ? (int) substr($day, 0, 4) : null, $userId, $over);
            self::log('joined', $row);

            return self::done($row);
        });
    }

    /** One batch less; the last day is $day. @throws EduException not_in, day_later */
    public static function part(EduStudent $student, string $groupId, string $day, string $userId): EduStudent
    {
        return DB::transaction(function () use ($student, $groupId, $day) {
            [, $row] = self::fresh($student);
            $old = $row->current->first(fn (EduEnrolment $e) => (string) $e->group_id === strtolower($groupId)) ?? throw new EduException('not_in');
            self::pastDay($day);
            self::end($old, $day, 'parted');
            self::log('parted', $row);

            return self::done($row);
        });
    }

    /** A batch is over: its students are in it until that day. @return int how many */
    public static function endGroup(Business $business, string $house, string $groupId, string $day): int
    {
        return DB::transaction(function () use ($business, $house, $groupId, $day) {
            EduSettings::lock($business, $house);
            $rows = self::inGroup($business, $house, $groupId);

            foreach ($rows as $e) {
                self::end($e, $day, 'ended');
                self::done($e->student);
            }

            return $rows->count();
        });
    }

    /** Somebody leaves; $day is the last one. What is owed stays owed. @throws EduException left_already, left_why, day_later, day_first */
    public static function leave(EduStudent $student, string $day, string $why, string $userId): EduStudent
    {
        return DB::transaction(function () use ($student, $day, $why) {
            [, $row] = self::fresh($student);
            $row->isHere() || throw new EduException('left_already');
            in_array($why, EduStudent::LEFT, true) || throw new EduException('left_why', [], 'why');
            self::pastDay($day);
            $row->isComing() || $day >= $row->admitted_on->toDateString() || throw new EduException('day_first', ['date' => Display::date($row->admitted_on)], 'day');

            foreach ($row->current as $e) {
                self::end($e, $day, 'left');
            }

            $row->forceFill(['left_on' => $day, 'left_why' => $why])->save();
            self::log('left', $row);

            return self::done($row);
        });
    }

    /**
     * Here again. Without "groups" the leaving was a mistake and the classes of
     * that day go on; with them he comes anew, from a day on.
     *
     * @param  array<string, mixed>|null  $data  groups, year, roll or rolls, on, over, consent (needed when the one before was taken back)
     *
     * @throws EduException not_left, wiped, consent, groups, group, on_after, full, roll_used
     */
    public static function back(EduStudent $student, string $userId, ?array $data = null): EduStudent
    {
        return DB::transaction(function () use ($student, $userId, $data) {
            [$business, $row] = self::fresh($student);
            $row->isHere() && throw new EduException('not_left');
            $row->wiped_at === null || throw new EduException('wiped');
            $left = $row->left_on->toDateString();
            $yes = (Consents::now($business, $row->house, [(string) $row->getKey()])[(string) $row->getKey()][EduConsent::DATA] ?? null)?->given === true;
            $consent = (array) ($data['consent'] ?? []);
            $yes || in_array($consent['how'] ?? null, EduConsent::HOWS, true) || throw new EduException('consent', [], 'consent_how');
            $row->forceFill(['left_on' => null, 'left_why' => null])->save();

            if (! isset($data['groups'])) {
                foreach ($row->enrolments()->with('group')->where('why', 'left')->get() as $e) {
                    if ($e->until_on->toDateString() !== $left && ! $e->isEmpty()) {
                        continue;
                    }

                    $e->group->isOpen() || throw new EduException('group', [], 'group');
                    $free = $e->roll === null || self::rollHolder($e->group, $e->roll, $e->year, $row) === null;
                    $e->forceFill(['until_on' => null, 'why' => null, 'roll' => $free ? $e->roll : null])->save();
                }
            } else {
                $on = (string) ($data['on'] ?? EduSettings::today());
                self::dayFits($on, 'on');
                $on > $left || throw new EduException('on_after', ['date' => Display::date(CarbonImmutable::parse($left))], 'on');
                // He comes anew: what an earlier leaving ended before it began is no part of the next one.
                $row->enrolments()->where('why', 'left')->whereColumn('until_on', '<', 'from_on')->update(['why' => 'parted']);
                self::intoGroups($business, $row, $data, $on, $userId);
            }

            filled($consent['how'] ?? null) && self::consent($row, $consent, EduSettings::today(), $userId);
            PartyRoles::open($row->party, 'guardian');
            self::log('back', $row);

            return self::done($row);
        });
    }

    /**
     * A guardian takes a consent back (section 13). SMS: none goes out any
     * more. Data: the student leaves, no SMS either, and the name is taken
     * off now or as soon as nothing is owed any more (Wiping). Money stays in
     * the books with the number.
     *
     * @throws EduException consent_how, consent_day, day_first
     */
    public static function refuse(EduStudent $student, string $kind, string $how, string $day, string $userId): EduStudent
    {
        return DB::transaction(function () use ($student, $kind, $how, $day, $userId) {
            [$business, $row] = self::fresh($student);
            Consents::back($row, $kind, $how, $day, $userId);

            if ($kind !== EduConsent::DATA) {
                return $row;
            }

            Consents::back($row, EduConsent::SMS, $how, $day, $userId);
            class_exists(Sessions::class) && Sessions::wipe((string) $row->getKey());
            $row = $row->isHere() ? self::leave($row, max($day, min($row->admitted_on->toDateString(), EduSettings::today())), 'other', $userId) : $row;

            return self::owed($business, $row->house, [(string) $row->getKey()])[(string) $row->getKey()] > 0 ? $row : self::wipe($row, 'consent', $userId);
        });
    }

    /**
     * The name is taken off for good; number, classes, days and money stay.
     *
     * @param  string  $why  consent | asked | old
     *
     * @throws EduException wipe_here, wipe_owed
     */
    public static function wipe(EduStudent $student, string $why, ?string $userId = null): EduStudent
    {
        return DB::transaction(function () use ($student, $why) {
            [$business, $row] = self::fresh($student);

            if ($row->wiped_at !== null) {
                return $row;
            }

            $row->isHere() && throw new EduException('wipe_here');
            $owed = self::owed($business, $row->house, [(string) $row->getKey()])[(string) $row->getKey()];
            $owed > 0 && throw new EduException('wipe_owed');
            $row->name = null;
            class_exists(Sessions::class) && Sessions::wipe((string) $row->getKey());
            $row->forceFill(['wiped_at' => now(), 'form_key' => null])->save();
            self::log('wiped', $row, ['why' => $why]);

            return $row;
        });
    }

    /** For PartyRoles::openUses(): the students a guardian has here now, never their names. @return list<string> */
    public static function holding(string $businessId, string $partyId): array
    {
        return EduStudent::query()->withoutGlobalScope('business')->where('business_id', $businessId)->where('party_id', $partyId)->whereNull('left_on')->with('current.group')->orderBy('number')->limit(5)->get()
            ->map(fn (EduStudent $s) => $s->plain())->all();
    }

    /** M01.05: the owner's account is deleted and the business closed with it: students, classes and consents go. */
    public static function forget(string $userId): void
    {
        DB::transaction(function () use ($userId) {
            $closed = DB::table('businesses')->where('owner_id', $userId)->where('status', 'closed')->pluck('id')->all();
            DB::select("select set_config('hisabdali.edu_forget', 'on', true)");
            DB::table('edu_consents')->whereIn('business_id', $closed)->delete();
            DB::select("select set_config('hisabdali.edu_forget', '', true)");
            DB::table('edu_enrolments')->whereIn('business_id', $closed)->delete();
            DB::table('edu_students')->whereIn('business_id', $closed)->delete();
            DB::table('party_roles')->whereIn('party_id', DB::table('parties')->whereIn('business_id', $closed)->select('id'))->where('role_key', 'guardian')->delete();
        });
    }

    // ------------------------------------------------------------------ steps

    /** The guardian of the form: one party for a mobile. @param array<string, mixed> $data @throws EduException party, guardian, mobile_other, same_name */
    private static function guardian(Business $business, string $house, array $data): Party
    {
        $all = fn () => Party::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('status', Party::ACTIVE);
        $known = fn () => $all()->whereIn('id', self::query($business, $house)->select('party_id'));

        if (filled($data['party_id'] ?? null)) {
            // Only guardians of this house are offered by name; everybody else is found by the mobile.
            return (Str::isUuid($data['party_id']) ? $known()->find($data['party_id']) : null) ?? throw new EduException('party', [], 'party_id');
        }

        $self = ($data['relation'] ?? null) === 'self';
        $name = trim((string) ($data['guardian_name'] ?? ''));
        $name === '' && $self && $name = trim((string) ($data['name'] ?? ''));
        $name === '' && throw new EduException('guardian', [], 'guardian_name');
        $mobile = blank($data['guardian_mobile'] ?? null) ? null : (string) BanglaInput::mobile($data['guardian_mobile']);

        if ($mobile !== null && ($there = $all()->where('mobile', $mobile)->first()) !== null) {
            if (People::flat($name) !== People::flat((string) $there->name) && ! ($data['same'] ?? false)) {
                throw new EduException('mobile_other', ['name' => (string) $there->name], 'same');
            }

            return $there;
        }

        if (! ($data['again'] ?? false)) {
            // Without a mobile on one side only the person who writes can tell two people of one name apart.
            $twin = $known()->when($mobile !== null, fn ($q) => $q->whereNull('mobile'))->get(['id', 'name'])->first(fn (Party $p) => People::flat((string) $p->name) === People::flat($name));

            if ($twin !== null) {
                return ($data['same'] ?? false) ? $all()->findOrFail($twin->getKey()) : throw new EduException('same_name', ['name' => (string) $twin->name], 'again');
            }
        }

        $party = new Party(['name' => $name, 'mobile' => $mobile]);
        $party->forceFill(['business_id' => $business->getKey()])->save();

        return $party;
    }

    /** @param array<string, mixed> $data */
    private static function relation(string $house, array $data): string
    {
        $relation = (string) ($data['relation'] ?? '');
        in_array($relation, EduStudent::RELATIONS, true) && ($relation !== 'self' || Houses::batches($house)) || throw new EduException('relation', [], 'relation');
        $relation === 'self' && ! ($data['adult'] ?? false) && throw new EduException('adult', [], 'adult');

        return $relation;
    }

    /** @param array{how: string, sms?: bool} $consent */
    private static function consent(EduStudent $student, array $consent, string $day, string $userId): void
    {
        Consents::take($student, EduConsent::DATA, (string) $consent['how'], $day, $userId);
        ($consent['sms'] ?? false) && Consents::take($student, EduConsent::SMS, (string) $consent['how'], $day, $userId);
    }

    /** @param array<string, mixed> $data groups, year, roll or rolls, over */
    private static function intoGroups(Business $business, EduStudent $student, array $data, string $on, string $userId): void
    {
        $groups = array_values(array_unique(array_map('strtolower', array_filter((array) ($data['groups'] ?? []), 'is_string'))));
        $groups === [] && throw new EduException('groups', [], 'groups');
        $student->house === Houses::SCHOOL && count($groups) > 1 && throw new EduException('one_class', [], 'groups');
        count($groups) > ($max = (int) EduSettings::get('join_max')) && throw new EduException('join_max', ['n' => EduSettings::num($max)], 'groups');

        foreach ($groups as $id) {
            $roll = $data['rolls'][$id] ?? (count($groups) === 1 ? ($data['roll'] ?? null) : null);
            self::put($business, $student, $id, $on, $roll === null ? null : (int) $roll, $student->house === Houses::SCHOOL ? (int) ($data['year'] ?? substr($on, 0, 4)) : null, $userId, (bool) ($data['over'] ?? false));
        }
    }

    /** One row of a student in a class. */
    private static function put(Business $business, EduStudent $student, string $groupId, string $from, ?int $roll, ?int $year, string $userId, bool $over): EduEnrolment
    {
        $group = (Str::isUuid($groupId) ? Groups::query($business, $student->house)->whereKey($groupId)->lockForUpdate()->first() : null) ?? throw new EduException('group', [], 'group');
        $group->isOpen() || throw new EduException('group', [], 'group');
        $now = EduEnrolment::query()->withoutGlobalScope('business')->where('student_id', $student->getKey())->whereNull('until_on')->pluck('group_id');
        $student->house === Houses::SCHOOL && $now->isNotEmpty() && throw new EduException('one_class', [], 'group');
        $now->contains((string) $group->getKey()) && throw new EduException('there', ['class' => $group->label()], 'group');

        if ($group->seats !== null && ! $over) {
            $in = EduEnrolment::query()->withoutGlobalScope('business')->where('group_id', $group->getKey())->whereNull('until_on')->count();
            $in >= $group->seats && throw new EduException('full', ['class' => $group->label(), 'n' => EduSettings::num($group->seats)], 'over');
        }

        self::rollFree($group, $roll, $year, $student);
        $row = new EduEnrolment;
        $row->forceFill(['business_id' => $business->getKey(), 'house' => $student->house, 'student_id' => $student->getKey(), 'group_id' => $group->getKey(), 'year' => $year, 'roll' => $roll, 'from_on' => $from, 'created_by' => $userId])->save();

        return $row->setRelation('group', $group);
    }

    /** @throws EduException roll_used */
    private static function rollFree(EduGroup $group, ?int $roll, ?int $year, EduStudent $student): void
    {
        $holder = $roll === null ? null : self::rollHolder($group, $roll, $year, $student);
        $holder === null || throw new EduException('roll_used', ['roll' => EduSettings::num($roll), 'class' => $group->label(), 'n' => EduSettings::num($holder->student->number)], 'roll');
    }

    /** Who else has this roll in this class and year now? */
    private static function rollHolder(EduGroup $group, int $roll, ?int $year, EduStudent $student): ?EduEnrolment
    {
        return EduEnrolment::query()->withoutGlobalScope('business')->where('group_id', $group->getKey())->whereNull('until_on')->where('roll', $roll)->when($year === null, fn (Builder $q) => $q->whereNull('year'), fn (Builder $q) => $q->where('year', $year))
            ->where('student_id', '!=', $student->getKey())->with('student')->first();
    }

    /** The last day of a row; never before the day in front of the first one, which means "never really there". */
    private static function end(EduEnrolment $row, string $day, string $why): void
    {
        $row->forceFill(['until_on' => max($day, $row->from_on->subDay()->toDateString()), 'why' => $why])->save();
    }

    /** The day of admission was written wrongly: the rows that began with it move along. */
    private static function firstDay(EduStudent $student, string $on): void
    {
        self::dayFits($on, 'on');
        $rows = $student->enrolments()->where('from_on', $student->admitted_on->toDateString())->get();
        $first = $rows->map(fn (EduEnrolment $e) => $e->until_on?->toDateString())->push($student->left_on?->toDateString())->filter()->min();
        $first !== null && $on > $first && throw new EduException('on_first', ['date' => Display::date(CarbonImmutable::parse($first))], 'on');
        $rows->each(fn (EduEnrolment $e) => $e->forceFill(['from_on' => $on])->save());
        $student->admitted_on = $on;
    }

    /** Not too far ahead or back: a guard against a slip of the finger. */
    private static function dayFits(string $day, string $field): void
    {
        $today = CarbonImmutable::parse(EduSettings::today());
        $day > $today->addDays((int) EduSettings::get('ahead_days'))->toDateString() && throw new EduException('on_far', ['n' => EduSettings::num(EduSettings::get('ahead_days'))], $field);
        $day < $today->subDays((int) EduSettings::get('back_days'))->toDateString() && throw new EduException('on_old', [], $field);
    }

    private static function pastDay(string $day): void
    {
        $day > EduSettings::today() && throw new EduException('day_later', [], 'day');
    }

    /** @return array{0: Business, 1: EduStudent} */
    private static function fresh(EduStudent $student): array
    {
        EduSettings::lock((string) $student->business_id, $student->house);

        return [Business::query()->findOrFail($student->business_id), EduStudent::query()->withoutGlobalScope('business')->with(['party', 'current.group'])->whereKey($student->getKey())->lockForUpdate()->firstOrFail()];
    }

    /** The fees are told, and the student is read anew. */
    private static function done(EduStudent $student): EduStudent
    {
        $student->refresh()->load(['party', 'current.group']);
        class_exists(Charges::class) && Charges::follow($student);

        return $student;
    }

    /** @param array<string, mixed> $meta */
    private static function log(string $what, EduStudent $row, array $meta = []): void
    {
        Audit::record(Houses::key($row->house, 'student.'.$what), $row, summary: __('edu_students.audit.'.$what, ['student' => $row->auditLabel()], 'bn'), meta: $meta, business: (string) $row->business_id);
    }
}
