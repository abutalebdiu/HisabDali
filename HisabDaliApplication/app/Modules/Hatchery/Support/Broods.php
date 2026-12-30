<?php

namespace App\Modules\Hatchery\Support;

use App\Models\Business;
use App\Models\Voucher;
use App\Modules\Hatchery\Models\HatchBrood;
use App\Modules\Hatchery\Models\HatchBroodMove;
use App\Modules\Vouchers\Support\Vouchers;
use App\Support\Audit\Audit;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M85.05 The only writer of hatch_broods and hatch_brood_moves. A table of its
 * own and not a culture cycle (Batches): males and females are counted apart,
 * the group has no harvest and no end, and it must not stand among the ponds
 * that are fed, weighed and sold.
 *
 * Brood fish sold for money are a voucher livestock_sale (4985) with the pond
 * as asset; it goes back with its line, from whatever page (HatchKeeper).
 * Lock order: the business, then the group. Added by hand (batch 47).
 */
final class Broods
{
    /**
     * $data: form_key, species, livestock_unit_id, place, origin, origin_note,
     * since, avg_kg, note, females, males.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws HatchException heads, day_ahead, pond
     */
    public static function create(Business $business, array $data, ?string $userId): HatchBrood
    {
        return DB::transaction(function () use ($business, $data, $userId) {
            Business::query()->whereKey($business->getKey())->lockForUpdate()->first();
            $again = self::query($business)->where('form_key', $data['form_key'])->first();

            if ($again !== null) {
                return $again;
            }

            $day = HatchSettings::day((string) $data['since'], null, 'since');
            $brood = new HatchBrood;
            $brood->forceFill(['business_id' => $business->getKey(), 'since' => $day, 'form_key' => $data['form_key'], 'created_by' => $userId] + self::fields($business, $data))->save();
            self::put($brood, 'start', self::some($data), $day, ['form_key' => (string) Str::uuid()], $userId);
            Audit::record('agri.fishery.hatchery.brood.created', $brood, summary: self::said('brood', $brood, self::some($data)), business: $business);

            return $brood;
        });
    }

    /** @param array<string, mixed> $data as create(), without the numbers and the day @throws HatchException pond */
    public static function update(HatchBrood $given, array $data): void
    {
        DB::transaction(function () use ($given, $data) {
            $brood = self::lock($given);
            $brood->forceFill(self::fields(Business::query()->findOrFail($brood->business_id), $data))->save();
            Audit::record('agri.fishery.hatchery.brood.updated', $brood, summary: (string) __('hatchery.audit.brood_updated', ['species' => $brood->species], 'bn'), business: (string) $brood->business_id);
        });
    }

    /**
     * More of them, or fewer. $data: form_key, kind (more, dead, sold, gone,
     * count), females, males (for a count: how many were found), day, note;
     * sold for money: amount_paisa and what HatchMoney::sale() takes.
     *
     * @param  array<string, mixed>  $data
     * @return HatchBroodMove|null null when a count finds what the list says
     *
     * @throws HatchException heads, brood_short, away, day_ahead, day_before; and those of HatchMoney
     */
    public static function write(HatchBrood $given, array $data, ?string $userId): ?HatchBroodMove
    {
        $kind = (string) $data['kind'];
        in_array($kind, ['more', 'dead', 'sold', 'gone', 'count'], true) || throw new \InvalidArgumentException("No such move: {$kind}");

        return DB::transaction(function () use ($given, $data, $kind, $userId) {
            $brood = self::lock($given);
            $again = HatchBroodMove::query()->withoutGlobalScope('business')->where('business_id', $brood->business_id)->where('form_key', $data['form_key'])->first();

            if ($again !== null) {
                return $again;
            }

            $day = HatchSettings::day((string) $data['day'], $brood->since->toDateString());
            $have = self::heads($brood);
            $n = ['females' => (int) ($data['females'] ?? 0), 'males' => (int) ($data['males'] ?? 0)];

            if ($kind === 'count') {
                $change = ['females' => $n['females'] - $have['females'], 'males' => $n['males'] - $have['males']];

                if ($change === ['females' => 0, 'males' => 0]) {
                    return null;
                }
            } else {
                $n = self::some($n);
                $change = $kind === 'more' ? $n : ['females' => -$n['females'], 'males' => -$n['males']];
            }

            ($have['females'] + $change['females'] < 0 || $have['males'] + $change['males'] < 0) && throw new HatchException('brood_short', ['have' => HatchWords::heads($have)], $have['females'] + $change['females'] < 0 ? 'females' : 'males');
            $voucher = $kind === 'sold' && (int) ($data['amount_paisa'] ?? 0) > 0 ? HatchMoney::sale(Business::query()->findOrFail($brood->business_id), [[
                'amount_paisa' => (int) $data['amount_paisa'], 'words' => __('hatchery.brood_sold', ['species' => $brood->species, 'heads' => HatchWords::heads($n)], 'bn'), 'asset_id' => $brood->pond?->asset_id,
            ]], ['day' => $day] + $data, $userId) : null;
            $move = self::put($brood, $kind, $change, $day, ['form_key' => $data['form_key'], 'note' => HatchPlaces::words($data['note'] ?? null, 200), 'voucher_id' => $voucher?->getKey(), 'party_id' => $voucher?->party_id], $userId);
            $brood->state === HatchBrood::AWAY && $change['females'] + $change['males'] > 0 && $brood->forceFill(['state' => HatchBrood::HERE])->save();
            Audit::record('agri.fishery.hatchery.brood.'.$kind, $brood, summary: (string) __('hatchery.audit.brood_move', ['what' => __('hatchery.brood_moves.'.$kind, [], 'bn'), 'species' => $brood->species, 'heads' => HatchWords::heads($n)], 'bn'), business: (string) $brood->business_id);

            return $move;
        });
    }

    /** One line was written wrongly; its money goes back with it. @throws HatchException undone, start, short_back */
    public static function undo(HatchBroodMove $given, string $reason, ?string $userId): void
    {
        DB::transaction(function () use ($given, $reason, $userId) {
            self::lock($given->brood);
            $move = HatchBroodMove::query()->withoutGlobalScope('business')->whereKey($given->getKey())->lockForUpdate()->firstOrFail();
            $move->isUndone() && throw new HatchException('undone', [], 'reason');
            $move->kind === 'start' && throw new HatchException('start', [], 'reason');
            self::cross($move, $reason, $userId);
            $voucher = $move->voucher;
            $voucher !== null && $voucher->status === Voucher::POSTED && Vouchers::reverse($voucher, $reason, $userId);
        });
    }

    /** Take a line out of the sum: for undo() and HatchKeeper, inside their transaction. @throws HatchException short_back */
    public static function cross(HatchBroodMove $move, string $reason, ?string $userId): void
    {
        if ($move->isUndone()) {
            return;
        }

        $move->forceFill(['undone_at' => now(), 'undone_by' => $userId, 'undo_reason' => mb_substr($reason, 0, 300)])->save();
        $left = self::heads($move->brood);
        min($left) < 0 && throw new HatchException('short_back', ['lot' => $move->brood->species], 'reason');
        Audit::record('agri.fishery.hatchery.brood.undone', $move->brood, summary: (string) __('hatchery.audit.move_undone', ['what' => __('hatchery.brood_moves.'.$move->kind, [], 'bn'), 'lot' => $move->brood->species, 'reason' => $reason], 'bn'), business: (string) $move->business_id);
    }

    /** Off the list, when none is left; and back on it. @throws HatchException still_here */
    public static function away(HatchBrood $given, bool $away): void
    {
        DB::transaction(function () use ($given, $away) {
            $brood = self::lock($given);
            $away && array_sum(self::heads($brood)) > 0 && throw new HatchException('still_here');
            $brood->forceFill(['state' => $away ? HatchBrood::AWAY : HatchBrood::HERE])->save();
        });
    }

    /** @return array{females: int, males: int} */
    public static function heads(HatchBrood $brood): array
    {
        return self::many([(string) $brood->getKey()])[(string) $brood->getKey()] ?? ['females' => 0, 'males' => 0];
    }

    /** @param list<string> $ids @return array<string, array{females: int, males: int}> */
    public static function many(array $ids): array
    {
        return $ids === [] ? [] : DB::table('hatch_brood_moves')->whereIn('hatch_brood_id', $ids)->whereNull('undone_at')->groupBy('hatch_brood_id')->selectRaw('hatch_brood_id, sum(females)::bigint as f, sum(males)::bigint as m')->get()
            ->mapWithKeys(fn ($r) => [(string) $r->hatch_brood_id => ['females' => (int) $r->f, 'males' => (int) $r->m]])->all();
    }

    /** @return array<string, string> id => "রুই · মা ১২, বাবা ১০ (ব্রুড ট্যাংক)" */
    public static function options(Business $business): array
    {
        $rows = self::query($business)->where('state', HatchBrood::HERE)->with('pond.asset')->orderBy('species')->orderBy('since')->limit((int) HatchSettings::get('list_max'))->get();
        $heads = self::many($rows->modelKeys());

        return $rows->mapWithKeys(fn (HatchBrood $b) => [(string) $b->getKey() => $b->species.' · '.HatchWords::heads($heads[(string) $b->getKey()] ?? ['females' => 0, 'males' => 0]).($b->spot() !== '' ? ' ('.$b->spot().')' : '')])->all();
    }

    /** @return Builder<HatchBrood> */
    public static function query(Business $business): Builder
    {
        return HatchBrood::query()->withoutGlobalScope('business')->where('hatch_broods.business_id', $business->getKey());
    }

    public static function find(Business $business, mixed $id): HatchBrood
    {
        abort_unless(is_string($id) && Str::isUuid($id), 404);

        return self::query($business)->with('pond.asset')->findOrFail($id);
    }

    public static function lock(HatchBrood $brood): HatchBrood
    {
        Business::query()->whereKey($brood->business_id)->lockForUpdate()->first();

        return HatchBrood::query()->withoutGlobalScope('business')->with('pond.asset')->whereKey($brood->getKey())->lockForUpdate()->firstOrFail();
    }

    // ------------------------------------------------------------------ steps

    /** @param array<string, mixed> $data @return array<string, mixed> */
    private static function fields(Business $business, array $data): array
    {
        return ['species' => (string) HatchPlaces::words($data['species'], 80), 'origin' => $data['origin'], 'origin_note' => HatchPlaces::words($data['origin_note'] ?? null, 120), 'avg_kg' => ($data['avg_kg'] ?? null) ?: null, 'note' => HatchPlaces::words($data['note'] ?? null, 300)] + HatchPlaces::of($business, $data);
    }

    /** @param array<string, mixed> $data @return array{females: int, males: int} @throws HatchException heads */
    private static function some(array $data): array
    {
        $n = ['females' => max(0, (int) ($data['females'] ?? 0)), 'males' => max(0, (int) ($data['males'] ?? 0))];

        return array_sum($n) > 0 ? $n : throw new HatchException('heads', [], 'females');
    }

    /** @param array{females: int, males: int} $change @param array<string, mixed> $more */
    private static function put(HatchBrood $brood, string $kind, array $change, string $day, array $more, ?string $userId): HatchBroodMove
    {
        $move = new HatchBroodMove;
        $move->forceFill(['business_id' => $brood->business_id, 'hatch_brood_id' => $brood->getKey(), 'kind' => $kind, 'day' => $day, 'created_by' => $userId] + $change + $more)->save();

        return $move->setRelation('brood', $brood);
    }

    /** @param array{females: int, males: int} $heads */
    private static function said(string $what, HatchBrood $brood, array $heads): string
    {
        return (string) __('hatchery.audit.'.$what, ['species' => $brood->species, 'heads' => HatchWords::heads($heads)], 'bn');
    }
}
