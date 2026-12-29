<?php

namespace App\Modules\EduBatches\Support;

use App\Models\Business;
use App\Modules\EduBatches\Models\EduTeacher;
use App\Modules\Parties\Models\Party;
use App\Modules\TailorWages\Support\WagePeople;
use App\Modules\TailorWork\Support\Work;
use App\Support\Audit\Audit;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M74.01 The only writer of edu_teachers: who teaches here. A teacher is a
 * party of M10 without any role, as MosquePay\Support\Staff keeps the staff of
 * a mosque: never a worker (the owner's rule), a mobile that a party has
 * already means that party after a yes. While HR (M79) is on its employees can
 * be chosen too. What a teacher earns is not kept here (M74.04). Added by hand
 * (batch 43).
 */
final class Teachers
{
    /** @return Builder<EduTeacher> */
    public static function query(Business $b): Builder
    {
        return EduTeacher::query()->withoutGlobalScope('business')->where('edu_teachers.business_id', $b->getKey())->with('party');
    }

    public static function find(Business $b, string $id): EduTeacher
    {
        abort_unless(Str::isUuid($id), 404);

        return self::query($b)->findOrFail($id);
    }

    /** All of them by name, who is there first. @return Collection<int, EduTeacher> */
    public static function all(Business $b): Collection
    {
        return self::query($b)->get()->sortBy(fn (EduTeacher $t) => [$t->isActive() ? 0 : 1, mb_strtolower($t->name())])->values();
    }

    /** For a lesson: party id => name with the subject. @return array<string, string> */
    public static function options(Business $b, ?string $also = null): array
    {
        return self::all($b)->filter(fn (EduTeacher $t) => $t->isActive() || $t->party_id === $also)->mapWithKeys(fn (EduTeacher $t) => [(string) $t->party_id => $t->name().($t->subject ? ' ('.$t->subject.')' : '')])->all();
    }

    /** Employees of HR who are no teacher yet; empty while HR is off. @return array<string, string> party id => name */
    public static function employees(Business $b): array
    {
        return WagePeople::hrOn($b) ? array_diff_key(Work::staff((string) $b->getKey())->all(), self::query($b)->pluck('id', 'party_id')->all()) : [];
    }

    /**
     * @param  array{name?: ?string, mobile?: ?string, subject?: ?string, party_id?: ?string}  $data  party_id: an employee of HR
     *
     * @throws BatchException teacher_there, mobile_taken (asks), teacher_name, person
     */
    public static function add(Business $b, array $data, string $userId, bool $same = false): EduTeacher
    {
        return DB::transaction(function () use ($b, $data, $userId, $same) {
            Business::query()->whereKey($b->getKey())->lockForUpdate()->first();
            $id = (string) $b->getKey();

            if (filled($data['party_id'] ?? null)) {
                isset(self::employees($b)[strtolower((string) $data['party_id'])]) || throw new BatchException('person', [], 'party_id');
                $party = Party::query()->withoutGlobalScope('business')->where('business_id', $id)->findOrFail($data['party_id']);
            } else {
                filled($data['name'] ?? null) || throw new BatchException('teacher_name', [], 'name');
                $party = blank($data['mobile'] ?? null) ? null : Party::query()->withoutGlobalScope('business')->where('business_id', $id)->where('mobile', $data['mobile'])->where('status', Party::ACTIVE)->lockForUpdate()->first();
                // The same name again is nearly always the same form sent twice.
                $there = self::query($b)->get()->first(fn (EduTeacher $t) => ($party !== null && $t->party_id === $party->getKey()) || (blank($data['mobile'] ?? null) && $t->isActive() && self::plain($t->name()) === self::plain((string) $data['name'])));
                $there === null || throw new BatchException('teacher_there', ['name' => $there->name()], 'name');

                if ($party !== null) {
                    $same || throw new BatchException('mobile_taken', ['name' => $party->name], 'same', true);
                } else {
                    $party = new Party(['name' => $data['name'], 'mobile' => $data['mobile'] ?? null]);
                    $party->forceFill(['business_id' => $id])->save();
                    Audit::record('core.party.party.created', $party, summary: __('workers.audit_party_created', ['name' => $party->name], 'bn'), meta: ['roles' => []], business: $b);
                }
            }

            $teacher = new EduTeacher;
            $teacher->forceFill(['business_id' => $id, 'party_id' => $party->getKey(), 'subject' => $data['subject'] ?? null, 'state' => EduTeacher::ACTIVE, 'created_by' => $userId])->save();
            $teacher->setRelation('party', $party);
            Audit::record('education.coaching.batch.teacher_added', $teacher, summary: __('coaching_teachers.audit.added', ['name' => $party->name], 'bn'), business: $b);

            return $teacher;
        });
    }

    /** @param array{name: string, mobile?: ?string, subject?: ?string} $data @throws BatchException mobile_other */
    public static function change(EduTeacher $teacher, array $data): EduTeacher
    {
        return DB::transaction(function () use ($teacher, $data) {
            $teacher = self::lock($teacher);
            $party = Party::query()->withoutGlobalScope('business')->whereKey($teacher->party_id)->lockForUpdate()->firstOrFail();
            $other = blank($data['mobile'] ?? null) ? null : Party::query()->withoutGlobalScope('business')->where('business_id', $teacher->business_id)->where('mobile', $data['mobile'])->where('status', Party::ACTIVE)->whereKeyNot($party->getKey())->first();
            $other === null || throw new BatchException('mobile_other', ['name' => $other->name], 'mobile');
            $party->fill(['name' => $data['name'], 'mobile' => $data['mobile'] ?? null])->save();
            $party->wasChanged() && Audit::record('core.party.party.updated', $party, changes: Audit::diff($party), business: (string) $teacher->business_id);
            $teacher->forceFill(['subject' => $data['subject'] ?? null]);
            $changed = $teacher->isDirty();
            $teacher->save();
            $teacher->setRelation('party', $party);
            $changed && Audit::record('education.coaching.batch.teacher_changed', $teacher, summary: __('coaching_teachers.audit.changed', ['name' => $party->name], 'bn'), business: (string) $teacher->business_id);

            return $teacher;
        });
    }

    /** Gone, or here again. The lessons keep the name until somebody else is written there. */
    public static function here(EduTeacher $teacher, bool $here): EduTeacher
    {
        return DB::transaction(function () use ($teacher, $here) {
            $teacher = self::lock($teacher);

            if ($teacher->isActive() !== $here) {
                $teacher->forceFill(['state' => $here ? EduTeacher::ACTIVE : EduTeacher::LEFT])->save();
                Audit::record('education.coaching.batch.teacher_'.($here ? 'back' : 'left'), $teacher, summary: __('coaching_teachers.audit.'.($here ? 'back' : 'left'), ['name' => $teacher->name()], 'bn'), business: (string) $teacher->business_id);
            }

            return $teacher;
        });
    }

    private static function lock(EduTeacher $teacher): EduTeacher
    {
        return EduTeacher::query()->withoutGlobalScope('business')->whereKey($teacher->getKey())->with('party')->lockForUpdate()->firstOrFail();
    }

    private static function plain(string $name): string
    {
        return mb_strtolower((string) preg_replace('/\s+/u', ' ', trim($name)));
    }
}
