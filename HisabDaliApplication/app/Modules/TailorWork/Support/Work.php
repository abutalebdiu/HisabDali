<?php

namespace App\Modules\TailorWork\Support;

use App\Models\Business;
use App\Modules\Items\Models\Item;
use App\Modules\Operations\Support\Operations;
use App\Modules\Parties\Models\Party;
use App\Modules\PettyCash\Support\PettySettings;
use App\Modules\TailorMeasures\Support\TailorException;
use App\Modules\TailorMeasures\Support\TailorSettings;
use App\Modules\TailorOrders\Models\TailorOrder;
use App\Modules\TailorOrders\Models\TailorPiece;
use App\Modules\TailorOrders\Support\Orders;
use App\Modules\TailorWork\Models\TailorMove;
use App\Support\Audit\Audit;
use App\Support\Display;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * M62.03 The way of a piece through the shop: taken, cut, sewn, trial,
 * changed, ready. One press moves it on, one press takes the last step back.
 * Without a trial day a sewn piece is ready. An order is ready when all its
 * pieces are; its state follows here and nowhere else (follow()). Handing over
 * is TailorOrders\Support\OrderMoney::deliver(). Pieces that came back for a
 * fitting stand at "being changed" and go again without a new charge. Added by
 * hand (batch 37).
 */
final class Work
{
    /** The states in the order an order goes through them; both ways one by one. */
    private const WAY = [TailorOrder::PLANNED, TailorOrder::ACTIVE, TailorOrder::READY, TailorOrder::DELIVERED];

    /** What the next press makes of a piece; null when there is none. */
    public static function next(TailorPiece $piece, TailorOrder $order): ?string
    {
        return match ($piece->step) {
            TailorPiece::NEW => TailorPiece::CUT,
            TailorPiece::CUT => TailorPiece::SEW,
            TailorPiece::SEW => $order->trial_on !== null && $piece->tried_at === null ? TailorPiece::TRIAL : TailorPiece::DONE,
            TailorPiece::TRIAL, TailorPiece::FIX => TailorPiece::DONE,
            default => null,
        };
    }

    /**
     * One step on. $seen is the step each piece had on the page: when somebody else was quicker it is not moved twice.
     *
     * @param  array<string, string>  $seen  piece id => step
     *
     * @throws TailorException no_pieces, moved, state
     */
    public static function step(TailorOrder $order, array $seen, string $userId): int
    {
        return self::within($order, function (TailorOrder $row) use ($seen, $userId) {
            $pieces = $row->pieces->whereIn('id', array_keys($seen));

            if ($pieces->isEmpty()) {
                throw new TailorException('tailor_work.no_pieces', [], 'pieces');
            }

            $done = 0;

            foreach ($pieces as $piece) {
                $to = $piece->step === $seen[(string) $piece->getKey()] ? self::next($piece, $row) : null;

                if ($to !== null) {
                    self::put($piece, $to, $userId, $piece->step === TailorPiece::TRIAL ? ['tried_at' => now(), 'fix_note' => null] : []);
                    $done++;
                }
            }

            return $done > 0 ? $done : throw new TailorException('tailor_work.moved', [], 'pieces');
        });
    }

    /** How the trial went: it fits, or what has to be changed. @throws TailorException not_trial, what, state */
    public static function trial(TailorPiece $piece, bool $fits, ?string $what, string $userId): void
    {
        $what = self::text($what, 300);

        self::within($piece->order, function (TailorOrder $row) use ($piece, $fits, $what, $userId) {
            $one = self::one($row, $piece);

            if (! in_array($one->step, [TailorPiece::TRIAL, TailorPiece::SEW], true)) {
                throw new TailorException('tailor_work.not_trial', ['tag' => $one->tagText()]);
            }
            if (! $fits && $what === null) {
                throw new TailorException('tailor_work.what', [], 'what');
            }

            self::put($one, $fits ? TailorPiece::DONE : TailorPiece::FIX, $userId, ['tried_at' => now(), 'fix_note' => $fits ? null : $what]);
        });
    }

    /** The last step was pressed by mistake. @throws TailorException nothing_back, state */
    public static function back(TailorPiece $piece): void
    {
        self::within($piece->order, function (TailorOrder $row) use ($piece) {
            $one = self::one($row, $piece);
            $last = TailorMove::query()->withoutGlobalScope('business')->where('piece_id', $one->getKey())->whereNull('undone_at')->orderByDesc('made_at')->orderByDesc('id')->first();

            if ($last === null || $last->to_step !== $one->step || $last->from_step === TailorPiece::GIVEN) {
                throw new TailorException('tailor_work.nothing_back', ['tag' => $one->tagText()]);
            }

            $last->forceFill(['undone_at' => now()])->save();
            $one->forceFill(['step' => $last->from_step] + (in_array($last->from_step, [TailorPiece::SEW, TailorPiece::TRIAL], true) ? ['tried_at' => null] : []))->save();
        });
    }

    /** Who sews these pieces: a member of the staff by the name, or just a name; empty = nobody yet. @param list<string> $pieceIds @throws TailorException no_pieces, state */
    public static function worker(TailorOrder $order, array $pieceIds, ?string $name): void
    {
        $name = self::text($name, 60);

        self::within($order, function (TailorOrder $row) use ($pieceIds, $name) {
            $pieces = $row->pieces->whereIn('id', $pieceIds);

            if ($pieces->isEmpty()) {
                throw new TailorException('tailor_work.no_pieces', [], 'pieces');
            }

            $same = $name === null ? collect() : self::staff((string) $row->business_id)->filter(fn (string $n) => Item::normalizeName($n) === Item::normalizeName($name));
            // Two of the staff with one name: only the name is kept.
            $pieces->each(fn (TailorPiece $p) => $p->forceFill(['worker_name' => $name, 'worker_party_id' => $same->count() === 1 ? $same->keys()->first() : null])->save());
        });
    }

    /** A piece that was handed over comes back for a fitting, within the days of the shop: no new charge. @throws TailorException not_given, fitting_late, fitting_off, what */
    public static function fitting(TailorPiece $piece, ?string $what, string $userId): void
    {
        $what = self::text($what, 300) ?? throw new TailorException('tailor_work.what', [], 'what');

        self::within($piece->order, function (TailorOrder $row) use ($piece, $what, $userId) {
            $one = self::one($row, $piece);
            $days = (int) TailorSettings::of(Business::query()->findOrFail($row->business_id))['fitting_days'];

            if ($one->step !== TailorPiece::GIVEN) {
                throw new TailorException('tailor_work.not_given', ['tag' => $one->tagText()]);
            }
            if ($days === 0) {
                throw new TailorException('tailor_work.fitting_off');
            }
            if ($one->given_at !== null && $one->given_at->setTimezone('Asia/Dhaka')->startOfDay()->addDays($days)->isBefore(now('Asia/Dhaka')->startOfDay())) {
                throw new TailorException('tailor_work.fitting_late', ['n' => Display::number($days)]);
            }

            self::put($one, TailorPiece::FIX, $userId, ['fix_note' => $what, 'back_count' => $one->back_count + 1]);
            Audit::record('commerce.tailoring.order.fitting', $row->operation, summary: __('tailor_work.audit.fitting', ['tag' => $one->tag], 'bn'), business: $row->business_id);
        });
    }

    /** The state of the order after its pieces changed; inside a transaction that has the order. */
    public static function follow(TailorOrder $order): void
    {
        if ($order->state === TailorOrder::CANCELLED) {
            return;
        }

        $steps = TailorPiece::query()->withoutGlobalScope('business')->where('order_id', $order->getKey())->pluck('step');
        $here = $steps->reject(fn (string $s) => $s === TailorPiece::GIVEN);
        $to = match (true) {
            $here->isEmpty() => TailorOrder::DELIVERED,
            $here->every(fn (string $s) => $s === TailorPiece::DONE) => TailorOrder::READY,
            $steps->every(fn (string $s) => $s === TailorPiece::NEW) => TailorOrder::PLANNED,
            default => TailorOrder::ACTIVE,
        };
        [$at, $end] = [array_search($order->state, self::WAY, true), array_search($to, self::WAY, true)];

        while ($at !== $end) {
            $at += $end <=> $at;
            Operations::transition($order->operation, self::WAY[$at], max($order->taken_on->toDateString(), now('Asia/Dhaka')->toDateString()), null, true);
        }

        $ready = in_array($to, [TailorOrder::READY, TailorOrder::DELIVERED], true);
        $order->forceFill(['state' => $to, 'ready_at' => $ready ? ($order->ready_at ?? now()) : null, 'delivered_at' => $to === TailorOrder::DELIVERED ? ($order->delivered_at ?? now()) : null])->save();
    }

    /** The staff of the shop as parties. @return Collection<string, string> party id => name */
    public static function staff(string $businessId): Collection
    {
        return Party::query()->withoutGlobalScope('business')->where('business_id', $businessId)->where('status', Party::ACTIVE)->whereHas('roles', fn ($q) => $q->whereIn('role_key', (array) PettySettings::get('staff_roles')))->orderBy('name')->pluck('name', 'id')->mapWithKeys(fn ($n, $id) => [(string) $id => (string) $n]);
    }

    /** Names to offer: the staff and those written before. @return list<string> */
    public static function names(Business $business): array
    {
        return self::staff((string) $business->getKey())->values()->concat(TailorPiece::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->whereNotNull('worker_name')->distinct()->orderBy('worker_name')->limit(50)->pluck('worker_name'))->unique()->values()->all();
    }

    // --------------------------------------------------------------- inside

    private static function put(TailorPiece $piece, string $to, string $userId, array $more = []): void
    {
        (new TailorMove)->forceFill(['business_id' => $piece->business_id, 'piece_id' => $piece->getKey(), 'from_step' => $piece->step, 'to_step' => $to, 'made_by' => $userId, 'made_at' => now()])->save();
        $piece->forceFill(['step' => $to] + $more)->save();
    }

    private static function one(TailorOrder $order, TailorPiece $piece): TailorPiece
    {
        return $order->pieces->firstWhere('id', $piece->getKey()) ?? throw new TailorException('tailor_work.moved');
    }

    /** @template T @param \Closure(TailorOrder): T $do @return T @throws TailorException state */
    private static function within(TailorOrder $order, \Closure $do): mixed
    {
        return DB::transaction(function () use ($order, $do) {
            $row = Orders::lock($order)->load('pieces');

            if ($row->state === TailorOrder::CANCELLED) {
                throw new TailorException('tailor_orders.state', ['state' => __('tailor_orders.states.cancelled')]);
            }

            $out = $do($row);
            self::follow($row);
            $order->setRawAttributes($row->getAttributes(), true);

            return $out;
        });
    }

    private static function text(mixed $text, int $max): ?string
    {
        $text = is_string($text) ? trim((string) preg_replace('/\s+/u', ' ', $text)) : '';

        return $text === '' ? null : mb_substr($text, 0, $max);
    }
}
