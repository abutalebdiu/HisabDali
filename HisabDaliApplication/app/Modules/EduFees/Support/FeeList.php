<?php

namespace App\Modules\EduFees\Support;

use App\Models\Business;
use App\Modules\CommunityPeople\Support\People;
use App\Modules\EduStudents\Models\EduEnrolment;
use App\Modules\EduStudents\Models\EduGroup;
use App\Modules\EduStudents\Models\EduStudent;
use App\Modules\EduStudents\Support\Groups;
use App\Modules\EduStudents\Support\Houses;
use App\Modules\EduStudents\Support\Students;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/** M73.02, M74.02 Students with what they owe, for the pages of the fees. It only reads. Added by hand (batch 43). */
final class FeeList
{
    /**
     * Students found by class, roll, number, name of the child or the
     * guardian, or mobile. Names are encrypted, so they are looked at in PHP.
     *
     * @param  bool  $names  may who asks see students? Without it only class, roll and number count
     * @return Collection<int, EduStudent>
     */
    public static function find(Business $business, string $house, string $words, ?string $groupId, bool $names): Collection
    {
        $all = self::with(Students::query($business, $house))->whereNull('wiped_at')->when($groupId !== null, fn (Builder $q) => $q->whereHas('current', fn ($w) => $w->where('group_id', $groupId)))->orderByRaw('left_on is not null')->orderBy('number')->get();
        $roll = fn (EduStudent $s): int => (int) ($s->current->first(fn (EduEnrolment $e) => $groupId === null || (string) $e->group_id === $groupId)?->roll ?? PHP_INT_MAX);
        $w = trim(mb_strtolower($words));
        // "মোঃ রাফি" and "মো: রাফি" are the same.
        $plain = fn (string $name): string => People::flat((string) (\Normalizer::normalize($name) ?: $name));
        $flat = $plain($w);

        if ($w !== '') {
            $digits = (string) preg_replace('/\D/', '', $w);
            $number = ctype_digit($w) && strlen($w) <= 5;
            $all = $all->filter(fn (EduStudent $s) => $number ? ($s->number === (int) $w || $s->current->contains(fn (EduEnrolment $e) => $e->roll === (int) $w))
                : $names && (($flat !== '' && (str_contains($plain($s->label()), $flat) || str_contains($plain((string) $s->party?->name), $flat))) || (strlen($digits) >= 6 && str_contains((string) $s->party?->mobile, ltrim($digits, '0')))));
        }

        return $all->sortBy(fn (EduStudent $s) => [$s->isHere() ? 0 : 1, $roll($s), $s->number])->take((int) FeeSettings::get($words === '' ? 'ask_max' : 'found_max'))->values()->toBase();
    }

    /**
     * Who owes, by class: a school by the class a student is in now (or was
     * last), a coaching centre by the batch it was asked for. The oldest first.
     *
     * @return Collection<string, Collection<int, object{student: EduStudent, group: string, group_id: ?string, months: int, since: string, owed: int, late: int}>> by the name of the class
     */
    public static function dues(Business $business, string $house, ?string $groupId = null): Collection
    {
        $states = array_filter(Charges::state($business, $house), fn (array $s) => $s['owed'] > 0);
        $students = self::byId($business, $house, array_keys($states));
        $groups = Groups::all($business, $house)->keyBy(fn (EduGroup $g) => (string) $g->getKey());
        $order = array_flip($groups->keys()->all());
        $out = [];

        foreach ($states as $id => $state) {
            $rows = collect($state['rows'])->where('owed', '>', 0);
            $student = $students[$id] ?? null;

            if ($student === null) {
                continue;
            }

            $now = $student->current->first()?->group_id;

            foreach (Houses::batches($house) ? $rows->groupBy(fn (array $r) => (string) $r['group_id'])->all() : [(string) ($now ?? $rows->last()['group_id']) => $rows] as $group => $mine) {
                if ($groupId !== null && (string) $group !== $groupId) {
                    continue;
                }

                $out[] = (object) ['student' => $student, 'group' => $groups->get((string) $group)?->label() ?? (string) Houses::say($house, 'edu_fees.dues.no_group'), 'group_id' => $group === '' ? null : (string) $group, 'months' => $mine->pluck('month')->filter()->unique()->count(),
                    'since' => (string) $mine->map(fn (array $r) => $r['month'] ?? $r['due_on'])->min(), 'owed' => (int) $mine->sum('owed'), 'late' => (int) $mine->where('late', true)->sum('owed')];
            }
        }

        return collect($out)->sortBy(fn (object $r) => [$order[(string) $r->group_id] ?? PHP_INT_MAX, $r->since, $r->student->number])->groupBy('group');
    }

    /** Who has paid months that are still to come. @return Collection<int, object{student: EduStudent, paisa: int, until: string}> */
    public static function ahead(Business $business, string $house): Collection
    {
        $states = array_filter(Charges::state($business, $house), fn (array $s) => $s['ahead'] > 0);
        $students = self::byId($business, $house, array_keys($states));
        $now = Charges::thisMonth();

        return collect($states)->filter(fn (array $s, string $id) => isset($students[$id]))->map(fn (array $s, string $id) => (object) ['student' => $students[$id], 'paisa' => $s['ahead'], 'until' => (string) collect($s['rows'])->filter(fn (array $r) => $r['month'] !== null && $r['month'] > $now && $r['paid'] > 0)->max('month')])
            ->sortBy(fn (object $r) => $r->student->number)->values();
    }

    /** @param list<string> $ids @return Collection<string, EduStudent> */
    public static function byId(Business $business, string $house, array $ids): Collection
    {
        return collect(array_chunk($ids, 1000))->flatMap(fn (array $some) => self::with(Students::query($business, $house))->whereIn('edu_students.id', $some)->get())->keyBy(fn (EduStudent $s) => (string) $s->getKey());
    }

    private static function with(Builder $query): Builder
    {
        return $query->with(['party', 'current.group']);
    }
}
