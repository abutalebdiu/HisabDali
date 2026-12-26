<?php

namespace App\Modules\ColdLots\Support;

use App\Models\Business;
use App\Modules\ColdLots\Models\ColdLot;
use App\Modules\ColdLots\Models\ColdPlace;
use App\Modules\ColdRooms\Models\ColdRoom;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/** M61.02 Reading the lots of a cold storage. What is left of a lot is the sum of its places; the writers keep that (LotDesk, ColdOuts\Support\OutDesk). Added by hand (batch 37). */
final class ColdLots
{
    /** Lots that stand, each with "left", newest first. @return Builder<ColdLot> */
    public static function rows(Business $b): Builder
    {
        return self::all($b)->whereNull('cold_lots.undone_at');
    }

    /** The same with those taken back. @return Builder<ColdLot> */
    public static function all(Business $b): Builder
    {
        return ColdLot::query()->withoutGlobalScope('business')->select('cold_lots.*')->where('cold_lots.business_id', $b->getKey())
            ->selectSub(ColdPlace::query()->withoutGlobalScope('business')->whereColumn('cold_places.lot_id', 'cold_lots.id')->selectRaw('coalesce(sum(cold_places.sacks), 0)'), 'left')->withCasts(['left' => 'integer']);
    }

    /** Lots of one farmer, oldest first, each with "left". @return Collection<int, ColdLot> */
    public static function ofFarmer(Business $b, string $partyId): Collection
    {
        return ! Str::isUuid($partyId) ? collect() : self::rows($b)->where('cold_lots.party_id', $partyId)->with(['season', 'places.room'])->orderBy('in_on')->orderBy('lot_no')->get()->toBase();
    }

    /** One lot that stands, with "left", or 404. */
    public static function find(Business $b, string $lotId): ColdLot
    {
        return (Str::isUuid($lotId) ? self::rows($b)->with(['season', 'party', 'places.room'])->find($lotId) : null) ?? abort(404);
    }

    /** Sacks of this lot that are still there, read now. */
    public static function left(ColdLot $lot): int
    {
        return (int) ColdPlace::query()->withoutGlobalScope('business')->where('lot_id', $lot->getKey())->sum('sacks');
    }

    /** Sacks taken in from this day to that day. */
    public static function stored(Business $b, string $from, string $to): int
    {
        return (int) ColdLot::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->whereNull('undone_at')->whereBetween('in_on', [$from, $to])->sum('sacks');
    }

    /** Sacks in each room now. @return array<string, int> by room id */
    public static function inRooms(Business $b): array
    {
        return ColdPlace::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->groupBy('room_id')->selectRaw('room_id, sum(sacks) as n')->pluck('n', 'room_id')->map(fn ($n) => (int) $n)->all();
    }

    /** The rooms in use, each with "inside" and "free" (null: nobody said how many fit). @return Collection<int, ColdRoom> */
    public static function rooms(Business $b, bool $all = false): Collection
    {
        $in = self::inRooms($b);

        return ColdRoom::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->when(! $all, fn ($q) => $q->where('is_active', true))->get()
            ->sortBy('name', SORT_NATURAL)->values()->toBase()->each(function (ColdRoom $r) use ($in) {
                $r->setAttribute('inside', $in[(string) $r->getKey()] ?? 0);
                $r->setAttribute('free', $r->sacks_fit === null ? null : max(0, $r->sacks_fit - $r->getAttribute('inside')));
            });
    }

    /** "ঘর ১ (৪০), ঘর ২ (১০)" of a lot whose places are loaded. */
    public static function where(ColdLot $lot): string
    {
        return $lot->places->where('sacks', '>', 0)->map(fn (ColdPlace $p) => $p->room?->name.(filled($p->place) ? ', '.$p->place : ''))->implode('; ');
    }

    public static function today(): string
    {
        return Carbon::now('Asia/Dhaka')->toDateString();
    }
}
