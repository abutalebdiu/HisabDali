<?php

namespace App\Modules\EduFees\Support;

use App\Models\Business;
use App\Modules\EduFees\Models\EduFeeHead;
use App\Modules\EduFees\Models\EduFeeRate;
use App\Modules\EduStudents\Support\EduException;
use App\Modules\EduStudents\Support\Groups;
use App\Modules\EduStudents\Support\Houses;
use App\Support\Audit\Audit;
use App\Support\Display;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M73.02, M74.02 Which fees there are and what they cost from which month,
 * for every class or batch or for one. The only writer of edu_fee_heads and
 * edu_fee_rates. A fee that was asked keeps its sum: a new rate is for
 * months that are not set yet. Added by hand (batch 43).
 */
final class Heads
{
    /** @return Builder<EduFeeHead> */
    public static function query(Business $business, string $house): Builder
    {
        return EduFeeHead::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('house', $house);
    }

    /** With their rates, the ones in use first. @return Collection<int, EduFeeHead> */
    public static function of(Business $business, string $house, bool $active = false): Collection
    {
        return self::query($business, $house)->when($active, fn ($q) => $q->where('state', EduFeeHead::ACTIVE))->with('rates')->orderBy('state')->orderByRaw("array_position(array['monthly','admission','exam','other']::varchar[], kind)")->orderBy('sort')->orderBy('created_at')->orderBy('id')->get()->toBase();
    }

    public static function find(Business $business, string $house, ?string $id): ?EduFeeHead
    {
        return $id !== null && Str::isUuid($id) ? self::query($business, $house)->with('rates')->find($id) : null;
    }

    /**
     * What a class pays in a month: its own newest rate, else the newest of
     * every class; null = nothing written.
     *
     * @param  iterable<EduFeeRate>  $rates
     */
    public static function sum(iterable $rates, ?string $groupId, string $month): ?int
    {
        [$own, $all] = [self::newest($rates, $groupId, $month), self::newest($rates, null, $month)];

        return $groupId !== null && $own?->amount_paisa !== null ? $own->amount_paisa : $all?->amount_paisa;
    }

    /** The sum of its own of a class, for the form; null = as every class. @param iterable<EduFeeRate> $rates */
    public static function own(iterable $rates, string $groupId, string $month): ?int
    {
        return self::newest($rates, $groupId, $month)?->amount_paisa;
    }

    /** Is there a monthly fee with a sum in this month? */
    public static function hasMonthly(Business $business, string $house, string $month): bool
    {
        return self::query($business, $house)->where('state', EduFeeHead::ACTIVE)->where('kind', EduFeeHead::MONTHLY)
            ->whereExists(fn ($q) => $q->selectRaw('1')->from('edu_fee_rates as r')->whereColumn('r.head_id', 'edu_fee_heads.id')->where('r.starts_on', '<=', $month)->where('r.amount_paisa', '>', 0))->exists();
    }

    /**
     * A fee with its sums from a month on.
     *
     * @param  array{name: string, kind: string, for_all: bool, state?: string}  $data
     * @param  array<string, ?int>|null  $sums  '' = every class, group id => paisa; null = as every class pays. What is not in it stays; null = no sums at all
     *
     * @throws EduException same_head, kind_used, not_group
     */
    public static function save(Business $business, string $house, ?EduFeeHead $head, array $data, ?array $sums, string $month, string $userId): EduFeeHead
    {
        return DB::transaction(function () use ($business, $house, $head, $data, $sums, $month, $userId) {
            Charges::lock($business, $house);
            $name = trim($data['name']);
            $state = $data['state'] ?? $head?->state ?? EduFeeHead::ACTIVE;
            $state === EduFeeHead::ACTIVE && self::query($business, $house)->where('state', EduFeeHead::ACTIVE)->whereRaw('lower(name) = lower(?)', [$name])->when($head, fn ($q) => $q->whereKeyNot($head->getKey()))->exists()
                && throw Charges::no('same_head', [], 'name');
            $head !== null && $head->kind !== $data['kind'] && $head->charges()->exists() && throw Charges::no('kind_used', [], 'kind');
            $new = $head === null;
            $head ??= (new EduFeeHead)->forceFill(['business_id' => $business->getKey(), 'house' => $house, 'created_by' => $userId, 'sort' => (int) self::query($business, $house)->max('sort') + 1]);
            $head->forceFill(['name' => $name, 'kind' => $data['kind'], 'for_all' => (bool) $data['for_all'], 'state' => $state])->save();
            $changed = $sums === null ? 0 : self::rates($business, $house, $head, $sums, $month, $userId);
            Audit::record(Houses::key($house, 'fee.'.($new ? 'head_added' : 'head_changed')), $head, summary: __('edu_fees.audit.head', ['name' => $name, 'n' => Display::number($changed)], 'bn'), meta: ['month' => substr($month, 0, 7), 'rates' => $changed], business: $business);

            return $head->load('rates');
        });
    }

    /** M75.02 A fee from a month on takes the place of what one place had for later months. The caller holds the lock and saves next. */
    public static function later(EduFeeHead $head, string $groupId, string $month): void
    {
        $head->rates()->where('group_id', $groupId)->where('starts_on', '>', $month)->delete();
        $head->unsetRelation('rates');
    }

    /** Never asked for: it can go; else it is only put out of use. @throws EduException head_used */
    public static function delete(EduFeeHead $head): void
    {
        DB::transaction(function () use ($head) {
            Charges::lock((string) $head->business_id, (string) $head->house);
            $head->charges()->exists() && throw Charges::no('head_used');
            Audit::record(Houses::key((string) $head->house, 'fee.head_deleted'), $head, summary: __('edu_fees.audit.head_deleted', ['name' => $head->name], 'bn'), business: (string) $head->business_id);
            $head->delete();
        });
    }

    /** @param iterable<EduFeeRate> $rates */
    private static function newest(iterable $rates, ?string $groupId, string $month): ?EduFeeRate
    {
        return collect($rates)->filter(fn (EduFeeRate $r) => ($r->group_id === null ? null : (string) $r->group_id) === $groupId && $r->starts_on->toDateString() <= $month)->sortByDesc(fn (EduFeeRate $r) => $r->starts_on->toDateString())->first();
    }

    /** Only what is another sum than before is written. @param array<string, ?int> $sums */
    private static function rates(Business $business, string $house, EduFeeHead $head, array $sums, string $month, string $userId): int
    {
        $rates = $head->rates()->get();
        $groups = Groups::options($business, $house);
        $n = 0;

        foreach ($sums as $group => $paisa) {
            $groupId = (string) $group === '' ? null : (string) $group;
            $groupId === null || isset($groups[$groupId]) || throw Charges::no('not_group', [], 'sums');
            $now = self::newest($rates, $groupId, $month);

            // "Every class" emptied again: nothing is asked from then on.
            $sum = $groupId === null && $now !== null ? (int) $paisa : $paisa;

            // Nothing written before and nothing now; or the same as before.
            if ($now === null ? $sum === null : $now->amount_paisa === $sum) {
                continue;
            }

            $row = $rates->first(fn (EduFeeRate $r) => ($r->group_id === null ? null : (string) $r->group_id) === $groupId && $r->starts_on->toDateString() === $month)
                ?? (new EduFeeRate)->forceFill(['business_id' => $business->getKey(), 'head_id' => $head->getKey(), 'group_id' => $groupId, 'starts_on' => $month, 'created_by' => $userId]);
            $row->forceFill(['amount_paisa' => $sum])->save();
            $n++;
        }

        return $n;
    }
}
