<?php

namespace App\Modules\LaundryWork\Support;

use App\Models\Business;
use App\Models\Operation;
use App\Modules\LaundryBills\Support\Bills;
use App\Modules\LaundryOrders\Models\LaundryOrder;
use App\Modules\LaundryOrders\Models\LaundryPiece;
use App\Modules\LaundrySms\Support\ReadyNews;
use App\Modules\LaundryWork\Models\LaundryMove;
use App\Modules\Operations\Support\Operations;
use App\Modules\Operations\Support\StatusFlow;
use App\Support\Audit\Audit;
use App\Support\Display;
use Closure;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M43.03 The only one that changes where clothes are after they were taken
 * in: the steps of the work, ready, handed over, not found, spoilt, found
 * again, and the last press taken back. Each press is one laundry_moves row
 * of the order, with where every piece was before.
 *
 * The state of the order follows from its pieces:
 *  - something still to be done: active (planned while nothing has begun);
 *  - nothing to be done any more, and something here to hand out: ready;
 *  - nothing left here: delivered. A piece that cannot be found or is spoilt
 *    does not hold the others back; the board shows it until it is handed
 *    over or found (its claim is made in LaundryClaims).
 *
 * Every change locks the row of the order first. Added by hand (batch 27).
 */
final class Work
{
    /** What still has to be worked on. */
    private const TO_DO = [LaundryPiece::IN, LaundryPiece::WORKING];

    /**
     * Pieces go to a step, or to "ready" (done). Also back, to be washed once more. A piece that could not be found and is
     * in somebody's hands again goes on like the others. Pieces that are there already stay as they are.
     *
     * @param  iterable<LaundryPiece>  $pieces  of one or more orders
     * @return list<LaundryMove> one for each order in which something moved
     *
     * @throws WorkException step, given, damaged, cancelled
     */
    public static function move(iterable $pieces, string $step, string $userId): array
    {
        $out = [];

        foreach (collect($pieces)->groupBy('order_id')->sortKeys() as $orderId => $of) {
            $ids = $of->map(fn (LaundryPiece $p) => (string) $p->getKey())->all();
            $move = self::within((string) $orderId, fn (LaundryOrder $order, Business $business) => self::go($order, $business, $order->pieces->whereIn('id', $ids), $step, $userId));
            $move !== null && $out[] = $move;
        }

        return $out;
    }

    /**
     * One press for the whole order: every piece that is not so far yet goes to the step. Null: they were all there (pressed twice).
     *
     * @throws WorkException step, cancelled
     */
    public static function press(LaundryOrder $order, string $step, string $userId): ?LaundryMove
    {
        return self::within((string) $order->getKey(), function (LaundryOrder $order, Business $business) use ($step, $userId) {
            $steps = WorkSteps::of($business);
            $to = $step === WorkSteps::READY ? count($steps) + 1 : (array_search($step, $steps, true) === false ? throw new WorkException('step') : array_search($step, $steps, true) + 1);

            return self::go($order, $business, $order->pieces->filter(fn (LaundryPiece $p) => ($rank = WorkSteps::rank($p, $steps)) !== null && $rank < $to), $step, $userId);
        });
    }

    /** Everything that is still being worked on is done. @throws WorkException cancelled */
    public static function ready(LaundryOrder $order, string $userId): ?LaundryMove
    {
        return self::press($order, WorkSteps::READY, $userId);
    }

    /**
     * Clothes go back to the customer; with the last one the order is delivered.
     *
     * @param  list<string>  $pieceIds
     * @param  array<string, mixed>  $data  person (who took them, on wish), form_key, trip_id (a delivery), unbilled (true: the bill
     *                                      follows when the counter gets the money; the counter itself hands out only what has a bill)
     *
     * @throws WorkException none, missing_first, given, not_billed, cancelled
     */
    public static function give(LaundryOrder $order, array $pieceIds, array $data, string $userId): LaundryMove
    {
        return self::within((string) $order->getKey(), function (LaundryOrder $order, Business $business) use ($pieceIds, $data, $userId) {
            $key = is_string($data['form_key'] ?? null) && Str::isUuid($data['form_key']) ? $data['form_key'] : null;
            $before = $key === null ? null : LaundryMove::query()->withoutGlobalScope('business')->where('order_id', $order->getKey())->where('form_key', $key)->first();

            if ($before !== null) {
                return $before;
            }

            $pieces = $order->pieces->whereIn('id', $pieceIds);
            self::stands($order);

            if ($pieces->isEmpty()) {
                throw new WorkException('none', [], 'pieces');
            }

            foreach ([LaundryPiece::GIVEN => 'given', LaundryPiece::MISSING => 'missing_first'] as $state => $reason) {
                ($one = $pieces->firstWhere('state', $state)) !== null && throw new WorkException($reason, ['tag' => $one->tagText()], 'pieces');
            }

            if (! ($data['unbilled'] ?? false) && ! Bills::figures($order)['billed']) {
                throw new WorkException('not_billed', [], 'pieces');
            }

            $move = self::write($order, LaundryMove::GIVE, null, $pieces, LaundryPiece::GIVEN, null, $userId, ['person' => self::text($data['person'] ?? null, 100), 'trip_id' => $data['trip_id'] ?? null, 'form_key' => $key]);
            Audit::record('service.laundry.order.given', $order->operation, summary: __('laundry_work.audit.given', ['code' => $order->code(), 'count' => Display::number($pieces->count())], 'bn'), business: $business);

            return $move;
        }) ?? throw new WorkException('none', [], 'pieces');
    }

    /**
     * A piece cannot be found, or something happened to it. The rest of the order goes on.
     *
     * @param  string  $what  LaundryMove::MISSING or DAMAGED
     *
     * @throws WorkException given, cancelled, already
     */
    public static function mark(LaundryPiece $piece, string $what, ?string $note, string $userId): LaundryMove
    {
        return self::within((string) $piece->order_id, function (LaundryOrder $order, Business $business) use ($piece, $what, $note, $userId) {
            $row = self::one($order, $piece);
            self::stands($order);

            if ($row->state === LaundryPiece::GIVEN) {
                throw new WorkException('given', ['tag' => $row->tagText()]);
            }

            if (! in_array($what, [LaundryMove::MISSING, LaundryMove::DAMAGED], true) || $row->state === $what) {
                throw new WorkException('already', ['tag' => $row->tagText(), 'where' => WorkSteps::where($row)]);
            }

            $move = self::write($order, $what, null, collect([$row]), $what, null, $userId, ['note' => self::text($note, 200)]);
            Audit::record('service.laundry.order.'.$what, $order->operation, summary: __('laundry_work.audit.'.$what, ['tag' => $row->tag, 'code' => $order->code()], 'bn'), business: $business);

            return $move;
        });
    }

    /**
     * It is here again, or it is in order after all: the piece goes back to where it was before. When everything else was
     * handed over it can be handed over now.
     *
     * @throws WorkException not_marked, cancelled
     */
    public static function found(LaundryPiece $piece, string $userId): LaundryMove
    {
        return self::within((string) $piece->order_id, function (LaundryOrder $order, Business $business) use ($piece, $userId) {
            $row = self::one($order, $piece);
            self::stands($order);

            if (! in_array($row->state, [LaundryPiece::MISSING, LaundryPiece::DAMAGED], true)) {
                throw new WorkException('not_marked', ['tag' => $row->tagText()]);
            }

            $was = DB::table('laundry_move_pieces')->join('laundry_moves', 'laundry_moves.id', '=', 'laundry_move_pieces.move_id')->where('piece_id', $row->getKey())->whereNull('undone_at')
                ->whereNotIn('from_state', [LaundryPiece::MISSING, LaundryPiece::DAMAGED])->orderByDesc('no')->first(['from_state', 'from_step']);
            $move = self::write($order, LaundryMove::FOUND, null, collect([$row]), $was->from_state ?? LaundryPiece::IN, $was->from_step ?? null, $userId);
            Audit::record('service.laundry.order.found', $order->operation, summary: __('laundry_work.audit.found', ['tag' => $row->tag, 'code' => $order->code()], 'bn'), business: $business);

            return $move;
        });
    }

    /**
     * The last press on this order is taken back; the one before it is then the last.
     *
     * @param  ?string  $tripId  the delivery that takes back its own hand-over; without it that is refused, because the trip would say something else
     *
     * @throws WorkException nothing, by_trip, changed, cancelled
     */
    public static function undo(LaundryOrder $order, string $userId, ?string $moveId = null, ?string $tripId = null): LaundryMove
    {
        return self::within((string) $order->getKey(), function (LaundryOrder $order, Business $business) use ($userId, $moveId, $tripId) {
            self::stands($order);
            $move = self::last($order) ?? throw new WorkException('nothing');

            if ($moveId !== null && $moveId !== (string) $move->getKey()) {
                throw new WorkException('changed');
            }

            if ($move->trip_id !== null && $move->trip_id !== $tripId) {
                throw new WorkException('by_trip');
            }

            foreach ($move->tags as $was) {
                $row = $order->pieces->firstWhere('id', $was->getKey());

                if ($row === null || [$row->state, $row->step] !== [$was->pivot->to_state, $was->pivot->to_step]) {
                    throw new WorkException('changed');
                }

                self::put($row, $was->pivot->from_state, $was->pivot->from_step);
            }

            $move->forceFill(['undone_at' => now(), 'undone_by' => $userId])->save();
            self::follow($order, false);
            Audit::record('service.laundry.order.step_back', $order->operation, summary: __('laundry_work.audit.undone', ['code' => $order->code(), 'what' => __($move->kind === LaundryMove::STEP ? 'laundry_work.went.'.$move->step : 'laundry_work.kinds.'.$move->kind, [], 'bn')], 'bn'), business: $business);

            return $move;
        });
    }

    /** The last press that stands, or null. */
    public static function last(LaundryOrder $order): ?LaundryMove
    {
        return LaundryMove::query()->withoutGlobalScope('business')->where('order_id', $order->getKey())->whereNull('undone_at')->orderByDesc('no')->with('tags')->first();
    }

    /** Everything that was pressed on an order, the newest first. @return Collection<int, LaundryMove> */
    public static function history(LaundryOrder $order): Collection
    {
        return LaundryMove::query()->withoutGlobalScope('business')->where('order_id', $order->getKey())->with(['tags:id,tag,no', 'maker:id,name', 'undoer:id,name'])->orderByDesc('no')->get();
    }

    // ------------------------------------------------------------------- insides

    /** @param Collection<int, LaundryPiece> $pieces */
    private static function go(LaundryOrder $order, Business $business, Collection $pieces, string $step, string $userId): ?LaundryMove
    {
        self::stands($order);

        if ($step !== WorkSteps::READY && ! in_array($step, WorkSteps::of($business), true)) {
            throw new WorkException('step');
        }

        foreach ([LaundryPiece::GIVEN => 'given', LaundryPiece::DAMAGED => 'damaged'] as $state => $reason) {
            ($one = $pieces->firstWhere('state', $state)) !== null && throw new WorkException($reason, ['tag' => $one->tagText()]);
        }

        [$state, $at] = $step === WorkSteps::READY ? [LaundryPiece::DONE, null] : [LaundryPiece::WORKING, $step];
        $pieces = $pieces->reject(fn (LaundryPiece $p) => $p->state === $state && ($at === null || $p->step === $at));

        return $pieces->isEmpty() ? null : self::write($order, $step === WorkSteps::READY ? LaundryMove::READY : LaundryMove::STEP, $at, $pieces, $state, $at, $userId);
    }

    /**
     * @param  Collection<int, LaundryPiece>  $pieces
     * @param  array<string, mixed>  $more
     */
    private static function write(LaundryOrder $order, string $kind, ?string $step, Collection $pieces, string $state, ?string $at, string $userId, array $more = []): LaundryMove
    {
        $move = new LaundryMove;
        $move->forceFill($more + [
            'order_id' => $order->getKey(), 'business_id' => $order->business_id, 'kind' => $kind, 'step' => $step, 'pieces' => $pieces->count(), 'made_at' => now(), 'made_by' => $userId,
            'no' => 1 + (int) LaundryMove::query()->withoutGlobalScope('business')->where('order_id', $order->getKey())->max('no'),
        ])->save();
        DB::table('laundry_move_pieces')->insert($pieces->map(fn (LaundryPiece $p) => ['move_id' => $move->getKey(), 'piece_id' => $p->getKey(), 'from_state' => $p->state, 'from_step' => $p->step, 'to_state' => $state, 'to_step' => $at])->values()->all());
        $pieces->each(fn (LaundryPiece $p) => self::put($p, $state, $at));
        self::follow($order, $kind !== LaundryMove::GIVE);

        return $move;
    }

    private static function put(LaundryPiece $piece, string $state, ?string $step): void
    {
        $piece->forceFill(['state' => $state, 'step' => $step, 'given_at' => $state === LaundryPiece::GIVEN ? now() : null])->save();
    }

    /** The state of the order after its pieces changed; $news: the customer may hear that it is ready. */
    private static function follow(LaundryOrder $order, bool $news): void
    {
        $count = $order->pieces->countBy('state');
        $has = fn (string ...$states) => $count->only($states)->sum() > 0;
        $from = $order->state;
        $to = match (true) {
            // Nothing has begun, or everything was taken back.
            $has(...self::TO_DO) => $has(LaundryPiece::WORKING, LaundryPiece::DONE, LaundryPiece::GIVEN) ? LaundryOrder::ACTIVE : LaundryOrder::PLANNED,
            $has(LaundryPiece::DONE) => LaundryOrder::READY,
            $has(LaundryPiece::GIVEN) => LaundryOrder::DELIVERED,
            // Only a spoilt piece: there is something to show the customer. Only one that cannot be found: there is not.
            $has(LaundryPiece::DAMAGED) => LaundryOrder::READY,
            default => LaundryOrder::ACTIVE,
        };
        $done = in_array($to, [LaundryOrder::READY, LaundryOrder::DELIVERED], true);

        foreach (self::way($from, $to) as $state) {
            Operations::transition($order->operation, $state, max($order->taken_on->toDateString(), now('Asia/Dhaka')->toDateString()), null, true);
        }

        $order->forceFill(['state' => $to, 'ready_at' => $done ? ($order->ready_at ?? now()) : null, 'delivered_at' => $to === LaundryOrder::DELIVERED ? ($order->delivered_at ?? now()) : null])->save();

        if ($news && $to === LaundryOrder::READY && in_array($from, [LaundryOrder::PLANNED, LaundryOrder::ACTIVE], true)) {
            DB::afterCommit(fn () => ReadyNews::ready($order));
        }
    }

    /** The steps from one state to the other that the list of the operation allows. @return list<string> */
    private static function way(string $from, string $to): array
    {
        $flow = StatusFlow::for('operation', Operation::LAUNDRY);
        $ways = [[$from]];

        while (($way = array_shift($ways)) !== null) {
            $at = $way[count($way) - 1];

            if ($at === $to) {
                return array_slice($way, 1);
            }

            foreach (array_diff($flow->allowedFrom($at), $way, [LaundryOrder::CANCELLED]) as $next) {
                $ways[] = [...$way, $next];
            }
        }

        throw new WorkException('cancelled');
    }

    private static function stands(LaundryOrder $order): void
    {
        if ($order->state === LaundryOrder::CANCELLED) {
            throw new WorkException('cancelled');
        }
    }

    private static function one(LaundryOrder $order, LaundryPiece $piece): LaundryPiece
    {
        return $order->pieces->firstWhere('id', $piece->getKey()) ?? throw new WorkException('changed');
    }

    /** @template T @param Closure(LaundryOrder, Business): T $do @return T */
    private static function within(string $orderId, Closure $do): mixed
    {
        return DB::transaction(function () use ($orderId, $do) {
            $order = LaundryOrder::query()->withoutGlobalScope('business')->whereKey($orderId)->lockForUpdate()->firstOrFail()->load(['operation', 'pieces']);

            return $do($order, Business::query()->findOrFail($order->business_id));
        });
    }

    private static function text(mixed $text, int $max): ?string
    {
        $text = is_string($text) ? trim(preg_replace('/\s+/u', ' ', $text)) : '';

        return $text === '' ? null : mb_substr($text, 0, $max);
    }
}
