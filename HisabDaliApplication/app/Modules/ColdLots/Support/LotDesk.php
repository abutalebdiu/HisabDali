<?php

namespace App\Modules\ColdLots\Support;

use App\Models\Business;
use App\Modules\ColdLots\Models\ColdCount;
use App\Modules\ColdLots\Models\ColdLot;
use App\Modules\ColdLots\Models\ColdMove;
use App\Modules\ColdLots\Models\ColdPlace;
use App\Modules\ColdRooms\Models\ColdRoom;
use App\Modules\ColdRooms\Models\ColdSeason;
use App\Modules\ColdRooms\Support\ColdException;
use App\Modules\ColdRooms\Support\Seasons;
use App\Modules\SackAdvances\Support\Holds;
use App\Modules\Stock\Support\Num;
use App\Support\Audit\Audit;
use App\Support\Display;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M61.02 Sacks come in, are carried to another room and are counted: the only
 * writer of cold_lots, cold_moves and cold_counts, and with
 * ColdOuts\Support\OutDesk of cold_places. What farmers bring is never stock
 * and never money of the storage: nothing here touches the books.
 *
 * Lock order: the season (its running number), the lot, then the room.
 * Added by hand (batch 37).
 */
final class LotDesk
{
    /**
     * $data: form_key, season_id, party_id or party_name, goods, variety, sacks, sack_kilos or kilos (of all), room_id, place,
     * over (more than fit), in_on, mark, rent_paisa (null: the rate of the season), note.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws ColdException season, day, party, party_same, room, full
     */
    public static function take(Business $b, array $data, ?string $userId): ColdLot
    {
        return DB::transaction(function () use ($b, $data, $userId) {
            $season = (Str::isUuid($data['season_id'] ?? null) ? ColdSeason::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->lockForUpdate()->find($data['season_id']) : null) ?? throw new ColdException('season', [], 'season_id');
            $again = ColdLot::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->where('form_key', $data['form_key'])->first();

            if ($again !== null) {
                return $again;
            }
            if ($data['in_on'] < $season->starts_on->toDateString() || $data['in_on'] > $season->ends_on->toDateString()) {
                throw new ColdException('day', ['from' => Display::date($season->starts_on), 'to' => Display::date($season->ends_on)], 'in_on');
            }

            $sacks = (int) $data['sacks'];
            $party = Farmers::of($b, $data);
            $room = self::room($b, $data['room_id'] ?? null, $sacks, (bool) ($data['over'] ?? false));
            $kilos = self::kilos($data, $sacks);
            $rates = $season->rates()->get();
            $number = $season->last_lot + 1;
            $season->forceFill(['last_lot' => $number])->save();
            $lot = new ColdLot;
            $lot->forceFill([
                'business_id' => $b->getKey(), 'season_id' => $season->getKey(), 'party_id' => $party->getKey(), 'room_id' => $room->getKey(), 'lot_no' => $number, 'slip_no' => $number,
                'goods' => trim((string) $data['goods']), 'variety' => ($data['variety'] ?? null) ?: null, 'sacks' => $sacks, 'kilos' => $kilos, 'mark' => ($data['mark'] ?? null) ?: null, 'in_on' => $data['in_on'],
                'rent_paisa' => $data['rent_paisa'] ?? Seasons::rateOf($rates, (string) $data['goods'], $kilos === null ? null : (float) $kilos / $sacks, (string) $party->getKey()),
                'note' => ($data['note'] ?? null) ?: null, 'form_key' => $data['form_key'], 'created_by' => $userId,
            ])->save();
            (new ColdPlace)->forceFill(['business_id' => $b->getKey(), 'lot_id' => $lot->getKey(), 'room_id' => $room->getKey(), 'place' => ($data['place'] ?? null) ?: null, 'sacks' => $sacks])->save();
            Audit::record('agri.rice_mill.storage.lot_in', $lot, summary: (string) __('cold_lots.audit.in', ['no' => $number, 'n' => $sacks], 'bn'), meta: ['season' => $season->name, 'sacks' => $sacks, 'room' => $room->name], business: $b);

            return $lot->setRelation('season', $season)->setRelation('party', $party)->setRelation('room', $room);
        });
    }

    /** Words of a lot and its rent; the rent stays when some of it is in a bill. @param array<string, mixed> $data variety, mark, note, rent_paisa @throws ColdException undone, rent_billed */
    public static function change(Business $b, ColdLot $lot, array $data): void
    {
        self::held($b, $lot, function (ColdLot $row) use ($b, $data) {
            $rent = $data['rent_paisa'] ?? null;

            if ($rent !== $row->rent_paisa && DB::table('cold_rent_lines')->where('lot_id', $row->getKey())->where('stands', true)->exists()) {
                throw new ColdException('rent_billed', [], 'rent');
            }

            $row->forceFill(['variety' => ($data['variety'] ?? null) ?: null, 'mark' => ($data['mark'] ?? null) ?: null, 'note' => ($data['note'] ?? null) ?: null, 'rent_paisa' => $rent]);
            $changed = array_keys($row->getDirty());
            $row->save();
            $changed === [] || Audit::record('agri.rice_mill.storage.lot_updated', $row, summary: (string) __('cold_lots.audit.updated', ['no' => $row->slip_no], 'bn'), meta: ['fields' => $changed] + (in_array('rent_paisa', $changed, true) ? ['rent_paisa' => $rent] : []), business: $b);
        });
    }

    /** The slip was written wrongly. Its number is not given again. @throws ColdException undone, lot_moved, lot_billed, held */
    public static function undo(Business $b, ColdLot $lot, string $why, ?string $userId): void
    {
        self::held($b, $lot, function (ColdLot $row) use ($b, $why) {
            if (ColdLots::left($row) !== $row->sacks || DB::table('cold_out_lines as l')->join('cold_outs as o', 'o.id', '=', 'l.out_id')->where('l.lot_id', $row->getKey())->whereNull('o.undone_at')->exists()) {
                throw new ColdException('lot_moved', [], 'reason');
            }
            if (DB::table('cold_rent_lines')->where('lot_id', $row->getKey())->where('stands', true)->exists()) {
                throw new ColdException('lot_billed', [], 'reason');
            }
            if (Holds::on($row) > 0) {
                throw new ColdException('held', ['n' => Holds::on($row), 'no' => $row->slip_no, 'why' => Holds::why($row)], 'reason');
            }

            $row->places()->update(['sacks' => 0]);
            $row->forceFill(['undone_at' => now(), 'undone_why' => $why])->save();
            Audit::record('agri.rice_mill.storage.lot_undone', $row, summary: (string) __('cold_lots.audit.undone', ['no' => $row->slip_no], 'bn'), meta: ['reason' => $why, 'sacks' => $row->sacks], business: $b);
        });
    }

    /** Sacks are carried to another room. @param array<string, mixed> $data from_room_id, to_room_id, sacks, place, over, moved_on, note @throws ColdException undone, room, same_room, too_many_room, full */
    public static function move(Business $b, ColdLot $lot, array $data, ?string $userId): void
    {
        self::held($b, $lot, function (ColdLot $row) use ($b, $data, $userId) {
            $n = (int) $data['sacks'];
            $from = self::place($row, (string) $data['from_room_id'], $n, 'sacks');
            $from->room_id === $data['to_room_id'] && throw new ColdException('same_room', [], 'to_room_id');
            $to = self::room($b, $data['to_room_id'], $n, (bool) ($data['over'] ?? false), 'to_room_id');
            $from->forceFill(['sacks' => $from->sacks - $n])->save();
            self::put($row, (string) $to->getKey(), $n, ($data['place'] ?? null) ?: null);
            (new ColdMove)->forceFill(['business_id' => $b->getKey(), 'lot_id' => $row->getKey(), 'from_room_id' => $from->room_id, 'to_room_id' => $to->getKey(), 'sacks' => $n, 'place' => ($data['place'] ?? null) ?: null, 'moved_on' => $data['moved_on'], 'note' => ($data['note'] ?? null) ?: null, 'created_by' => $userId])->save();
            Audit::record('agri.rice_mill.storage.lot_moved', $row, summary: (string) __('cold_lots.audit.moved', ['no' => $row->slip_no, 'n' => $n, 'room' => $to->name], 'bn'), business: $b);
        });
    }

    /**
     * A count found less or spoilt sacks, or some that were written off before. The money for them the two settle by hand.
     *
     * @param  array<string, mixed>  $data  room_id, kind (less|spoilt|found), sacks, word, counted_on
     *
     * @throws ColdException undone, room, too_many_room, found_over, held
     */
    public static function count(Business $b, ColdLot $lot, array $data, ?string $userId): void
    {
        self::held($b, $lot, function (ColdLot $row) use ($b, $data, $userId) {
            $n = (int) $data['sacks'];

            if ($data['kind'] === 'found') {
                $n > self::writtenOff($row) && throw new ColdException('found_over', ['n' => self::writtenOff($row)], 'sacks');
                self::put($row, (string) self::room($b, $data['room_id'], $n, true)->getKey(), $n, null);
            } else {
                $place = self::place($row, (string) $data['room_id'], $n, 'sacks');
                $free = ColdLots::left($row) - Holds::on($row);
                // Sacks held for a lender: he is told by the storage before they are written off.
                $n > $free && Holds::on($row) > 0 && throw new ColdException('held', ['n' => Holds::on($row), 'no' => $row->slip_no, 'why' => Holds::why($row)], 'sacks');
                $place->forceFill(['sacks' => $place->sacks - $n])->save();
            }

            (new ColdCount)->forceFill(['business_id' => $b->getKey(), 'lot_id' => $row->getKey(), 'room_id' => $data['room_id'], 'kind' => $data['kind'], 'sacks' => $n, 'word' => $data['word'], 'counted_on' => $data['counted_on'], 'created_by' => $userId])->save();
            Audit::record('agri.rice_mill.storage.lot_counted', $row, summary: (string) __('cold_lots.audit.counted.'.$data['kind'], ['no' => $row->slip_no, 'n' => $n], 'bn'), meta: ['word' => $data['word']], business: $b);
        });
    }

    /** The slip got lost: one more is printed, says so, and is counted. */
    public static function copy(Business $b, ColdLot $lot): int
    {
        return DB::transaction(function () use ($b, $lot) {
            $row = self::lock($b, $lot);
            $row->forceFill(['slip_copies' => $row->slip_copies + 1])->save();
            Audit::record('agri.rice_mill.storage.slip_copied', $row, summary: (string) __('cold_lots.audit.copied', ['no' => $row->slip_no, 'n' => $row->slip_copies], 'bn'), business: $b);

            return $row->slip_copies;
        });
    }

    /** Less and spoilt sacks that were not found again. */
    public static function writtenOff(ColdLot $lot): int
    {
        return (int) ColdCount::query()->withoutGlobalScope('business')->where('lot_id', $lot->getKey())->selectRaw("coalesce(sum(case when kind = 'found' then -sacks else sacks end), 0) as n")->value('n');
    }

    // ------------------------------------------------------------------ steps, also of ColdOuts

    /** The row under a lock, standing. @throws ColdException undone */
    public static function lock(Business $b, ColdLot $lot): ColdLot
    {
        $row = ColdLot::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->whereKey($lot->getKey())->lockForUpdate()->firstOrFail();
        $row->stands() || throw new ColdException('undone', ['no' => $row->slip_no]);

        return $row;
    }

    /** Sacks put (back) into a room; the lot is locked. */
    public static function put(ColdLot $lot, string $roomId, int $sacks, ?string $place): void
    {
        $there = ColdPlace::query()->withoutGlobalScope('business')->where('lot_id', $lot->getKey())->where('room_id', $roomId)->first() ?? (new ColdPlace)->forceFill(['business_id' => $lot->business_id, 'lot_id' => $lot->getKey(), 'room_id' => $roomId, 'sacks' => 0]);
        $there->forceFill(['sacks' => $there->sacks + $sacks] + ($place === null ? [] : ['place' => $place]))->save();
    }

    private static function held(Business $b, ColdLot $lot, \Closure $do): void
    {
        DB::transaction(fn () => $do(self::lock($b, $lot)));
        $lot->refresh();
    }

    /** @throws ColdException too_many_room */
    private static function place(ColdLot $lot, string $roomId, int $sacks, string $field): ColdPlace
    {
        $place = $lot->places()->with('room')->where('room_id', $roomId)->first();

        if ($place === null || $sacks > $place->sacks) {
            throw new ColdException('too_many_room', ['n' => $place?->sacks ?? 0], $field);
        }

        return $place;
    }

    /** The owner deletes the account: names and words on the sacks of farmers in the closed storages go; numbers and days stay with the books. */
    public static function forget(string $userId): void
    {
        $closed = DB::table('businesses')->where('owner_id', $userId)->where('status', 'closed')->select('id');
        DB::table('cold_lots')->whereIn('business_id', clone $closed)->update(['mark' => null, 'note' => null, 'undone_why' => null]);
        DB::table('cold_moves')->whereIn('business_id', clone $closed)->update(['note' => null]);
        DB::table('cold_counts')->whereIn('business_id', clone $closed)->update(['word' => '-']);
        DB::table('cold_outs')->whereIn('business_id', clone $closed)->update(['taken_by' => null, 'owed_word' => null, 'note' => null, 'undone_why' => null]);
    }

    /** The room, locked, with place for so many; more than fit only when somebody says so. @throws ColdException room, full */
    private static function room(Business $b, ?string $id, int $sacks, bool $over, string $field = 'room_id'): ColdRoom
    {
        $room = (Str::isUuid($id) ? ColdRoom::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->where('is_active', true)->lockForUpdate()->find($id) : null) ?? throw new ColdException('room', [], $field);
        $free = $room->sacks_fit === null ? null : max(0, $room->sacks_fit - (int) ColdPlace::query()->withoutGlobalScope('business')->where('room_id', $room->getKey())->sum('sacks'));

        if ($free !== null && $sacks > $free && ! $over) {
            throw new ColdException('full', ['room' => $room->name, 'n' => $free], 'over');
        }

        return $room;
    }

    /** Of all sacks; typed for one sack or for all. @param array<string, mixed> $data */
    private static function kilos(array $data, int $sacks): ?string
    {
        if (filled($data['kilos'] ?? null)) {
            return (string) $data['kilos'];
        }

        return filled($data['sack_kilos'] ?? null) ? Num::format(Num::parse((string) $data['sack_kilos'], 3) * $sacks, 3) : null;
    }
}
