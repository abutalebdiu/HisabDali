<?php

namespace App\Modules\EduPay\Support;

use App\Models\Business;
use App\Modules\EduBatches\Models\EduTeacher;
use App\Modules\EduBatches\Support\Batches;
use App\Modules\EduBatches\Support\Teachers;
use App\Modules\EduPay\Models\EduPayLine;
use App\Modules\EduPay\Models\EduPayRate;
use App\Modules\EduStudents\Support\EduSettings;
use App\Modules\EduStudents\Support\Houses;
use App\Support\Audit\Audit;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M74.04 The only writer of edu_pay_rates: what a teacher gets for a class
 * that was held, or for each student a month. For a batch one rate counts at
 * a time, of whichever kind: one of the batch before one for every batch, then
 * the newest that has begun. ৳0: nothing from that day on. A rate that was
 * reckoned with is not changed any more: a new one from a new day takes its
 * place. By the student a rate begins on the 1st of a month; one by the class
 * that takes its place too, so that no month is paid both ways. The software
 * proposes no rate, and no sum goes into the change log. Lock:
 * EduSettings::lock of the coaching centre. Added by hand (batch 44).
 */
final class Rates
{
    /** @return Builder<EduPayRate> */
    public static function query(Business $b): Builder
    {
        return EduPayRate::query()->withoutGlobalScope('business')->where('edu_pay_rates.business_id', $b->getKey());
    }

    /** One of this centre, or 404. */
    public static function find(Business $b, string $id): EduPayRate
    {
        abort_unless(Str::isUuid($id), 404);

        return self::query($b)->with(['teacher.party', 'group'])->findOrFail($id);
    }

    /** By teacher, "every batch" first, the newest first. @return Collection<int, EduPayRate> */
    public static function of(Business $b, ?string $teacherId = null): Collection
    {
        $name = fn (EduPayRate $r) => [mb_strtolower((string) $r->teacher?->name()), (string) $r->teacher_id, $r->group_id !== null, mb_strtolower($r->place())];

        return self::query($b)->when($teacherId !== null, fn ($q) => $q->where('teacher_id', $teacherId))->with(['teacher.party', 'group'])->get()
            ->sort(fn ($x, $y) => [$name($x), $y->starts_on->toDateString()] <=> [$name($y), $x->starts_on->toDateString()])->values();
    }

    /** All rates ready to be asked. @return array<string, Collection<int, EduPayRate>> by teacher */
    public static function table(Business $b): array
    {
        return self::query($b)->get()->groupBy(fn (EduPayRate $r) => (string) $r->teacher_id)->all();
    }

    /** The rate that counts for a batch on a day, or null; one of ৳0 says "nothing". @param iterable<EduPayRate> $rates all of one teacher */
    public static function counting(iterable $rates, ?string $groupId, string $day): ?EduPayRate
    {
        $begun = collect($rates)->filter(fn (EduPayRate $r) => $r->starts_on->toDateString() <= $day);
        $newest = fn (?string $g) => $begun->filter(fn (EduPayRate $r) => $r->group_id === $g)->sortByDesc(fn (EduPayRate $r) => $r->starts_on->toDateString())->first();

        return ($groupId === null ? null : $newest($groupId)) ?? $newest(null);
    }

    /** "now", "later" or "old" (a newer one took its place) for each. @param Collection<int, EduPayRate> $rates @return array<string, string> */
    public static function states(Collection $rates): array
    {
        $today = Reckon::today();
        $of = $rates->groupBy(fn (EduPayRate $r) => (string) $r->teacher_id);

        return $rates->mapWithKeys(function (EduPayRate $r) use ($today, $of) {
            $newer = $of[(string) $r->teacher_id]->contains(fn (EduPayRate $x) => $x->group_id === $r->group_id && $x->starts_on->gt($r->starts_on) && $x->starts_on->toDateString() <= $today);

            return [(string) $r->getKey() => $r->starts_on->toDateString() > $today ? 'later' : ($newer ? 'old' : 'now')];
        })->all();
    }

    /** Was it reckoned with? */
    public static function used(EduPayRate $rate): bool
    {
        return EduPayLine::query()->withoutGlobalScope('business')->where('rate_id', $rate->getKey())->whereNull('undone_at')->exists();
    }

    /**
     * @param  array{teacher_id: string, kind: string, group_id?: ?string, amount_paisa: int, starts_on: string, note?: ?string}  $data
     *
     * @throws PayException teacher, batch, month_first, both_ways, rate_there, rate_used
     */
    public static function save(Business $b, ?EduPayRate $rate, array $data, string $userId): EduPayRate
    {
        return DB::transaction(function () use ($b, $rate, $data, $userId) {
            EduSettings::lock($b, Houses::COACHING);
            $row = $rate === null ? new EduPayRate : self::query($b)->lockForUpdate()->findOrFail($rate->getKey());
            $row->exists && self::used($row) && throw new PayException('rate_used');
            $teacher = Teachers::query($b)->whereKey($data['teacher_id'])->first() ?? throw new PayException('teacher', [], 'teacher_id');
            $group = blank($data['group_id'] ?? null) ? null : strtolower((string) $data['group_id']);
            $group === null || Batches::ofGroup($b, $group) !== null || throw new PayException('batch', [], 'group_id');
            $day = (string) $data['starts_on'];
            $first = str_ends_with($day, '-01');
            $data['kind'] === EduPayRate::STUDENT && ! $first && throw new PayException('month_first', [], 'starts_on');
            $others = self::query($b)->where('teacher_id', $teacher->getKey())->when($row->exists, fn ($q) => $q->whereKeyNot($row->getKey()))->get();
            $others->contains(fn (EduPayRate $r) => $r->group_id === $group && $r->starts_on->toDateString() === $day) && throw new PayException('rate_there', [], 'starts_on');
            $before = $first ? null : self::counting($others, $group, substr($day, 0, 7).'-01');
            $before?->kind === EduPayRate::STUDENT && $before->amount_paisa > 0 && throw new PayException('both_ways', [], 'starts_on');
            $new = ! $row->exists;
            $row->forceFill(['business_id' => $b->getKey(), 'teacher_id' => $teacher->getKey(), 'kind' => $data['kind'], 'group_id' => $group, 'amount_paisa' => $data['amount_paisa'], 'starts_on' => $day, 'note' => $data['note'] ?? null] + ($new ? ['created_by' => $userId] : []));
            $changed = array_keys($row->getDirty());
            $row->save();
            $row->load('group')->setRelation('teacher', $teacher);
            ($new || $changed !== []) && self::audit($new ? 'rate_added' : 'rate_changed', $row, $b);

            return $row;
        });
    }

    /** One that was never reckoned with. @throws PayException rate_used */
    public static function delete(Business $b, EduPayRate $rate): void
    {
        DB::transaction(function () use ($b, $rate) {
            EduSettings::lock($b, Houses::COACHING);
            $row = self::query($b)->with(['teacher.party', 'group'])->lockForUpdate()->findOrFail($rate->getKey());
            // A slip that was taken back still says with which rate it was reckoned.
            EduPayLine::query()->withoutGlobalScope('business')->where('rate_id', $row->getKey())->exists() && throw new PayException('rate_used');
            self::audit('rate_deleted', $row, $b);
            $row->delete();
        });
    }

    /** Teachers for a list to pick from. @return array<string, string> id => name */
    public static function teachers(Business $b, ?string $also = null): array
    {
        return Teachers::all($b)->filter(fn (EduTeacher $t) => $t->isActive() || (string) $t->getKey() === $also)->mapWithKeys(fn (EduTeacher $t) => [(string) $t->getKey() => $t->name()])->all();
    }

    /** Batches for a list to pick from. @return array<string, string> group id => name */
    public static function batches(Business $b, ?string $also = null): array
    {
        return Batches::query($b)->get()->filter(fn ($x) => $x->isOpen() || (string) $x->group_id === $also)->sortBy(fn ($x) => mb_strtolower($x->name()))->mapWithKeys(fn ($x) => [(string) $x->group_id => $x->name()])->all();
    }

    /** The owner's account is deleted and the business closed with it: words beside rates and money go, the books stay. */
    public static function forget(string $userId): void
    {
        $closed = DB::table('businesses')->where('owner_id', $userId)->where('status', 'closed')->select('id');
        DB::table('edu_pay_rates')->whereIn('business_id', clone $closed)->update(['note' => null, 'updated_at' => now()]);
        DB::table('edu_pay_payments')->whereIn('business_id', clone $closed)->update(['reference' => null, 'updated_at' => now()]);
    }

    private static function audit(string $what, EduPayRate $row, Business $b): void
    {
        Audit::record('education.coaching.pay.'.$what, $row, summary: __('edu_pay.audit.'.$what, ['name' => $row->auditLabel()], 'bn'), meta: ['kind' => $row->kind, 'from' => $row->starts_on->toDateString()], business: $b);
    }
}
