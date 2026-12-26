<?php

namespace App\Modules\TailorWages\Support;

use App\Models\Business;
use App\Modules\Items\Models\Item;
use App\Modules\TailorOrders\Models\TailorPiece;
use App\Modules\TailorWages\Models\TailorWageLine;
use App\Modules\TailorWages\Models\TailorWagePart;
use App\Modules\TailorWages\Models\TailorWageRate;
use App\Support\Audit\Audit;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M62.04 Which pieces have earned a wage and whose it is. A piece earns once,
 * when it is ready for the first time: a piece that comes back for a fitting
 * earns nothing new, and work on an order that was called off later is paid
 * like any other. The whole piece is of who sews it, unless its parts are
 * given to people one by one (the only writer of tailor_wage_parts). Added by
 * hand (batch 38).
 */
final class Pieces
{
    private const DONE_ON = "COALESCE((select min(m.made_at) from tailor_moves m where m.piece_id = p.id and m.to_step = 'done' and m.undone_at is null), p.given_at, p.updated_at)";

    /**
     * Pieces (or parts of them) that are ready and in no reckoning that stands, oldest first.
     *
     * @return Collection<int, object{piece_id: string, order_id: string, tag: string, garment_id: string, urgent: bool, part: string, party_id: ?string, worker_name: ?string, done_on: string}>
     */
    public static function due(Business $business, string $to, ?string $partyId = null): Collection
    {
        $since = WagePeople::settings($business)['since'];
        $day = '('.self::DONE_ON." AT TIME ZONE 'Asia/Dhaka')::date";

        return DB::table('tailor_pieces as p')->join('tailor_order_lines as l', 'l.id', '=', 'p.line_id')->join('tailor_orders as o', 'o.id', '=', 'p.order_id')->leftJoin('tailor_wage_parts as w', 'w.piece_id', '=', 'p.id')
            ->where('p.business_id', $business->getKey())->where(fn ($q) => $q->whereIn('p.step', [TailorPiece::DONE, TailorPiece::GIVEN])->orWhere('p.back_count', '>', 0))
            ->whereRaw("not exists (select 1 from tailor_wage_lines x where x.piece_id = p.id and x.stands and x.kind = 'piece' and (w.id is null or x.part = 'whole' or x.part = w.part))")
            ->when($partyId !== null, fn ($q) => $q->whereRaw('(case when w.id is null then p.worker_party_id else w.party_id end) = ?', [$partyId]))
            ->whereRaw($day.' <= ?', [$to])->when($since !== null, fn ($q) => $q->whereRaw($day.' >= ?', [$since]))
            ->selectRaw("p.id::text as piece_id, p.order_id::text as order_id, p.tag, l.garment_id::text as garment_id, o.urgent, coalesce(w.part, 'whole') as part, (case when w.id is null then p.worker_party_id else w.party_id end)::text as party_id, (case when w.id is null then p.worker_name end) as worker_name, {$day}::text as done_on")
            ->orderBy('done_on')->orderBy('p.tag')->orderBy('part')->limit((int) WageSettings::get('pieces_max'))->get();
    }

    /** Pieces a tailor has in his hands now. @return Collection<int, TailorPiece> with order and line */
    public static function inHand(Business $business, string $partyId): Collection
    {
        return TailorPiece::query()->withoutGlobalScope('business')->where('tailor_pieces.business_id', $business->getKey())->whereNotIn('step', [TailorPiece::DONE, TailorPiece::GIVEN])->whereHas('order', fn ($q) => $q->withoutGlobalScope('business')->where('state', '!=', 'cancelled'))
            ->where(fn ($q) => $q->where(fn ($w) => $w->where('worker_party_id', $partyId)->whereNotIn('id', TailorWagePart::query()->withoutGlobalScope('business')->select('piece_id')))->orWhereIn('id', TailorWagePart::query()->withoutGlobalScope('business')->where('party_id', $partyId)->select('piece_id')))
            ->with(['order', 'line.garment'])->get()->sortBy(fn (TailorPiece $p) => [$p->order->due_on->toDateString(), $p->tag])->values();
    }

    /** How many pieces each has in his hands. @return array<string, int> party id => count */
    public static function handCounts(Business $business): array
    {
        return DB::table('tailor_pieces as p')->join('tailor_orders as o', 'o.id', '=', 'p.order_id')->leftJoin('tailor_wage_parts as w', 'w.piece_id', '=', 'p.id')->where('p.business_id', $business->getKey())->where('o.state', '!=', 'cancelled')->whereNotIn('p.step', [TailorPiece::DONE, TailorPiece::GIVEN])
            ->selectRaw('(case when w.id is null then p.worker_party_id else w.party_id end)::text as party, count(distinct p.id) as n')->groupByRaw('1')->pluck('n', 'party')->filter(fn ($n, $party) => $party !== '')->map(fn ($n) => (int) $n)->all();
    }

    /**
     * Whose work is it? Pieces with only a name (all of that name), or those ticked, get their tailor.
     *
     * @param  list<string>|null  $pieceIds  null = all pieces of the name
     *
     * @throws WageException person, no_pieces
     */
    public static function give(Business $business, string $partyId, ?string $name, ?array $pieceIds): int
    {
        return WageBook::locked($business, function () use ($business, $partyId, $name, $pieceIds) {
            $party = WagePeople::find($business, $partyId) ?? throw new WageException('person', [], 'party_id');
            $flat = $name === null ? null : Item::normalizeName($name);
            $ids = TailorPiece::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->whereNull('worker_party_id')
                ->when($pieceIds !== null, fn ($q) => $q->whereIn('id', array_filter($pieceIds, Str::isUuid(...))), fn ($q) => $q->whereNotNull('worker_name'))->lockForUpdate()->get(['id', 'worker_name'])
                ->filter(fn (TailorPiece $p) => $flat === null || Item::normalizeName((string) $p->worker_name) === $flat)->modelKeys();
            $ids === [] && throw new WageException('no_pieces', [], 'party_id');
            TailorPiece::query()->withoutGlobalScope('business')->whereIn('id', $ids)->update(['worker_party_id' => $party->getKey(), 'worker_name' => mb_substr((string) $party->name, 0, 60), 'updated_at' => now()]);
            Audit::record('commerce.tailoring.wage.pieces_given', $party, summary: __('tailor_wages.audit.pieces_given', ['name' => $party->name, 'n' => count($ids)], 'bn'), business: $business);

            return count($ids);
        });
    }

    /** Who did which part of this piece. @return array<string, string> part => party id */
    public static function parts(TailorPiece $piece): array
    {
        return TailorWagePart::query()->withoutGlobalScope('business')->where('piece_id', $piece->getKey())->pluck('party_id', 'part')->map(fn ($id) => (string) $id)->all();
    }

    /** Parts of this piece that are in a reckoning. @return list<string> */
    public static function reckoned(TailorPiece $piece): array
    {
        return TailorWageLine::query()->withoutGlobalScope('business')->where('piece_id', $piece->getKey())->where('kind', TailorWageLine::PIECE)->where('stands', true)->pluck('part')->all();
    }

    /**
     * Several people for one piece; all empty = the whole piece is of who sews it again.
     *
     * @param  array<string, ?string>  $people  part => party id
     *
     * @throws WageException person, piece_paid
     */
    public static function divide(Business $business, TailorPiece $piece, array $people): void
    {
        WageBook::locked($business, function () use ($business, $piece, $people) {
            $wanted = array_filter(array_intersect_key($people, array_flip(TailorWageRate::PARTS)), filled(...));
            $now = self::parts($piece);
            $sewed = (string) TailorPiece::query()->withoutGlobalScope('business')->whereKey($piece->getKey())->value('worker_party_id');

            // Only who cut or finished was named: the sewing stays with who sewed it, or nobody would ever be paid for it.
            if ($wanted !== [] && ! isset($wanted['sew']) && $sewed !== '' && ! in_array($sewed, $wanted, true) && WagePeople::find($business, $sewed) !== null) {
                $wanted['sew'] = $sewed;
            }

            foreach ($wanted as $part => $id) {
                WagePeople::find($business, (string) $id) !== null || throw new WageException('person', [], 'people.'.$part);
            }
            foreach (self::reckoned($piece) as $part) {
                // What was paid as a whole is not divided, and a part that was paid keeps its person.
                if ($part === TailorWageRate::WHOLE ? $wanted !== [] : ($wanted[$part] ?? null) !== ($now[$part] ?? null)) {
                    throw new WageException('piece_paid', ['tag' => $piece->tagText()], 'form');
                }
            }

            TailorWagePart::query()->withoutGlobalScope('business')->where('piece_id', $piece->getKey())->delete();

            foreach ($wanted as $part => $id) {
                (new TailorWagePart)->forceFill(['business_id' => $business->getKey(), 'piece_id' => $piece->getKey(), 'part' => $part, 'party_id' => $id])->save();
            }

            if ($wanted != $now) {
                Audit::record('commerce.tailoring.wage.divided', $piece, summary: __('tailor_wages.audit.divided', ['tag' => $piece->tag], 'bn'), business: $business);
            }
        });
    }
}
