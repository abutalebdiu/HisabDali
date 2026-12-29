<?php

namespace App\Modules\EduStudents\Support;

use App\Models\Business;
use App\Modules\EduStudents\Models\EduEnrolment;
use App\Modules\EduStudents\Models\EduGroup;
use App\Support\Audit\Audit;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M73.01, M74.01 The only writer of edu_groups: the classes of a school or
 * madrasa, and the students' side of a batch of a coaching centre (the batch
 * itself is an operation: EduBatches gives its id). A class is never
 * deleted, only closed, so that old receipts still say where somebody was.
 * Added by hand (batch 43).
 */
final class Groups
{
    /** @return Builder<EduGroup> */
    public static function query(Business $business, string $house): Builder
    {
        return EduGroup::query()->withoutGlobalScope('business')->where('edu_groups.business_id', $business->getKey())->where('edu_groups.house', $house);
    }

    /** Classes in use, in the order of the office. @return Collection<int, EduGroup> */
    public static function open(Business $business, string $house): Collection
    {
        return self::sorted(self::query($business, $house)->where('state', EduGroup::OPEN)->get());
    }

    /** Also the closed ones, the ones in use first. @return Collection<int, EduGroup> */
    public static function all(Business $business, string $house): Collection
    {
        [$open, $closed] = self::query($business, $house)->get()->partition(fn (EduGroup $g) => $g->isOpen());

        return self::sorted($open)->concat(self::sorted($closed))->values();
    }

    /** For a picker: id => "পঞ্চম (ক)". @return array<string, string> */
    public static function options(Business $business, string $house): array
    {
        return self::open($business, $house)->mapWithKeys(fn (EduGroup $g) => [(string) $g->getKey() => $g->label()])->all();
    }

    public static function find(Business $business, string $house, ?string $id): ?EduGroup
    {
        return $id !== null && Str::isUuid($id) ? self::query($business, $house)->find($id) : null;
    }

    /** How many are in each class now, those who come later counted too. @return array<string, int> group id => number */
    public static function sizes(Business $business, string $house): array
    {
        return EduEnrolment::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('house', $house)->whereNull('until_on')
            ->groupBy('group_id')->selectRaw('group_id, count(distinct student_id) as n')->pluck('n', 'group_id')->map(fn ($n) => (int) $n)->all();
    }

    /**
     * @param  array{name: string, section?: ?string, sort?: ?int, seats?: ?int, operation_id?: ?string}  $data
     *
     * @throws EduException same_group, groups_max
     */
    public static function add(Business $business, string $house, array $data, string $userId): EduGroup
    {
        Houses::get($house);

        return DB::transaction(function () use ($business, $house, $data, $userId) {
            EduSettings::lock($business, $house);
            self::query($business, $house)->where('state', EduGroup::OPEN)->count() >= ($max = (int) EduSettings::get('groups_max')) && throw new EduException('groups_max', ['n' => EduSettings::num($max)], 'name');
            $row = new EduGroup;
            $row->forceFill([
                'business_id' => $business->getKey(), 'house' => $house, 'operation_id' => $data['operation_id'] ?? null, 'created_by' => $userId,
                'sort' => $data['sort'] ?? 1 + (int) self::query($business, $house)->max('sort'), 'seats' => $data['seats'] ?? null,
            ]);
            self::named($business, $row, (string) $data['name'], $data['section'] ?? null);
            $row->save();
            self::log('created', $row);

            return $row;
        });
    }

    /** @param array{name?: string, section?: ?string, sort?: ?int, seats?: ?int} $data @throws EduException same_group */
    public static function change(EduGroup $group, array $data): EduGroup
    {
        return DB::transaction(function () use ($group, $data) {
            [$business, $row] = self::fresh($group);
            self::named($business, $row, (string) ($data['name'] ?? $row->name), array_key_exists('section', $data) ? $data['section'] : $row->section);
            array_key_exists('seats', $data) && $row->seats = $data['seats'];
            ($data['sort'] ?? null) !== null && $row->sort = $data['sort'];
            $changed = $row->isDirty();
            $row->save();
            $changed && self::log('updated', $row);

            return $row;
        });
    }

    /** Not offered any more. @throws EduException group_used while somebody is in it */
    public static function close(EduGroup $group): EduGroup
    {
        return DB::transaction(function () use ($group) {
            [$business, $row] = self::fresh($group);

            if ($row->isOpen()) {
                $n = self::sizes($business, $row->house)[(string) $row->getKey()] ?? 0;
                $n > 0 && throw new EduException('group_used', ['class' => $row->label(), 'n' => EduSettings::num($n)]);
                $row->forceFill(['state' => EduGroup::CLOSED])->save();
                self::log('closed', $row);
            }

            return $row;
        });
    }

    /** In use again. @throws EduException same_group */
    public static function reopen(EduGroup $group): EduGroup
    {
        return DB::transaction(function () use ($group) {
            [$business, $row] = self::fresh($group);

            if (! $row->isOpen()) {
                $row->state = EduGroup::OPEN;
                self::named($business, $row, $row->name, $row->section);
                $row->save();
                self::log('opened', $row);
            }

            return $row;
        });
    }

    /** The usual classes of a school that are not there yet: names only, no seats. @return int how many were written */
    public static function usual(Business $business, string $userId): int
    {
        return DB::transaction(function () use ($business, $userId) {
            EduSettings::lock($business, Houses::SCHOOL);
            $there = self::open($business, Houses::SCHOOL)->map(fn (EduGroup $g) => mb_strtolower($g->name))->flip();
            $n = 0;

            foreach ((array) EduSettings::get('usual') as $i => $key) {
                $name = (string) __('edu_students.usual.'.$key);

                if (! $there->has(mb_strtolower($name))) {
                    self::add($business, Houses::SCHOOL, ['name' => $name, 'sort' => $i + 1], $userId);
                    $n++;
                }
            }

            return $n;
        });
    }

    // ------------------------------------------------------------------ steps

    private static function named(Business $business, EduGroup $row, string $name, ?string $section): void
    {
        [$name, $section] = [trim($name), blank($section) ? null : trim((string) $section)];
        $name === '' && throw new EduException('group_name', [], 'name');

        if ($row->isOpen()) {
            $taken = self::query($business, $row->house)->where('state', EduGroup::OPEN)->when($row->exists, fn (Builder $q) => $q->whereKeyNot($row->getKey()))
                ->whereRaw('lower(name) = lower(?)', [$name])->whereRaw("lower(coalesce(section, '')) = lower(?)", [(string) $section])->exists();
            $taken && throw new EduException('same_group', ['class' => $name.($section === null ? '' : ' ('.$section.')')], 'name');
        }

        $row->forceFill(['name' => $name, 'section' => $section]);
    }

    /** @param Collection<int, EduGroup> $groups @return Collection<int, EduGroup> */
    private static function sorted(Collection $groups): Collection
    {
        return $groups->sort(fn (EduGroup $a, EduGroup $b) => $a->sort <=> $b->sort ?: strnatcasecmp($a->label(), $b->label()))->values();
    }

    /** @return array{0: Business, 1: EduGroup} */
    private static function fresh(EduGroup $group): array
    {
        EduSettings::lock((string) $group->business_id, $group->house);

        return [Business::query()->findOrFail($group->business_id), EduGroup::query()->withoutGlobalScope('business')->whereKey($group->getKey())->lockForUpdate()->firstOrFail()];
    }

    private static function log(string $what, EduGroup $row): void
    {
        Audit::record(Houses::key($row->house, 'class.'.$what), $row, summary: __('edu_students.audit.class_'.$what, ['class' => $row->label()], 'bn'), business: (string) $row->business_id);
    }
}
