<?php

namespace App\Modules\Repairs\Support;

use App\Models\Business;
use App\Modules\Items\Models\Item;
use App\Modules\Operations\Support\Operations;
use App\Modules\Repairs\Models\RepairMove;
use App\Modules\Repairs\Models\RepairTicket as T;
use App\Modules\TailorWork\Support\Work;
use App\Support\Audit\Audit;
use Illuminate\Support\Facades\DB;

/**
 * M63.03 The way of a thing through the repair: taken in, looked at, price
 * told, agreed, being repaired (waiting for parts), ready. One press moves it
 * on, one press takes the last step back. When no price was told at the
 * counter, nothing is repaired and no part put in without the customer's yes
 * (setting ask_yes). "Could not be done" is ready too, with the reason
 * (outcome). The state of the operation follows here and nowhere else.
 * Handing back is RepairMoney::handBack(). Added by hand (batch 38).
 */
final class Steps
{
    /** The states in the order a ticket goes through them; both ways one by one. */
    private const WAY = [T::PLANNED, T::ACTIVE, T::READY, T::DELIVERED];

    /** Put back by one press back. */
    private const KEPT = ['outcome', 'fail_reason', 'agreed_on', 'agreed_how', 'ready_at'];

    public const HOW = ['phone', 'shop'];

    /** The customer has to say yes to a price first. */
    public static function waitsYes(T $ticket, ?Business $business = null): bool
    {
        return $ticket->needs_yes && $ticket->agreed_on === null && (int) RepairSettings::of($business ?? Business::query()->findOrFail($ticket->business_id))['ask_yes'] === 1;
    }

    /** What the next press of the technician makes of it; null when there is none, or the counter has to do something. */
    public static function next(T $ticket, bool $waitsYes): ?string
    {
        return match ($ticket->step) {
            T::TAKEN => T::LOOKED,
            T::LOOKED => $waitsYes ? null : T::FIXING,
            T::TOLD => $waitsYes ? null : T::FIXING,
            T::AGREED, T::PARTS => T::FIXING,
            T::FIXING => T::READY,
            default => null,
        };
    }

    /** One step on. $seen is the step on the page: when somebody else was quicker it is not moved twice. @throws RepairException moved, yes_first, state */
    public static function step(T $ticket, string $seen, string $userId): T
    {
        return self::within($ticket, function (T $row) use ($seen, $userId) {
            if ($row->step !== $seen) {
                throw new RepairException('moved');
            }

            $wait = self::waitsYes($row);
            $to = self::next($row, $wait) ?? throw new RepairException($wait ? 'yes_first' : 'moved');
            self::put($row, $to, $userId, $to === T::READY ? ['outcome' => T::FIXED, 'ready_at' => now()] : []);
        });
    }

    /** The repair stands still until a part comes. @throws RepairException moved, state */
    public static function waitForParts(T $ticket, string $userId): T
    {
        return self::within($ticket, function (T $row) use ($userId) {
            $row->step === T::FIXING || throw new RepairException('moved');
            self::put($row, T::PARTS, $userId);
        });
    }

    /** It could not be done, or the customer does not want it: ready to go back without repair. @throws RepairException fail_reason, moved, state */
    public static function fail(T $ticket, ?string $why, string $userId): T
    {
        $why = Tickets::text($why, 200);

        return self::within($ticket, function (T $row) use ($why, $userId) {
            in_array($row->step, T::WORK, true) || throw new RepairException('moved');

            if ($why === null || mb_strlen($why) < 3) {
                throw new RepairException('fail_reason', [], 'why');
            }

            self::put($row, T::READY, $userId, ['outcome' => T::FAILED, 'fail_reason' => $why, 'ready_at' => now()]);
            Audit::record('commerce.phone_shop.repair.failed', $row->operation, summary: __('repairs.audit.failed', ['code' => $row->code()], 'bn'), meta: ['reason' => $why], business: $row->business_id);
        });
    }

    /** The price was told. A higher one than before needs a yes again; the work waits for it. @throws RepairException price, moved, state */
    public static function tell(T $ticket, int $paisa, string $userId): T
    {
        return self::within($ticket, function (T $row) use ($paisa, $userId) {
            in_array($row->step, T::WORK, true) || throw new RepairException('moved');

            if ($paisa <= 0 || $paisa > 100 * (int) RepairSettings::get('price_max_taka')) {
                throw new RepairException('price', [], 'price');
            }

            $before = $row->price_paisa;
            $more = $before === null || $paisa > $before;
            $changes = Audit::compare(['price_paisa' => $before], ['price_paisa' => $paisa]);
            $row->forceFill(['price_paisa' => $paisa] + ($more ? ['needs_yes' => true] : []));

            if ($more && $row->agreed_on !== null) {
                self::put($row, T::TOLD, $userId, ['agreed_on' => null, 'agreed_how' => null]);
            } elseif ($row->step !== T::TOLD && self::waitsYes($row)) {
                self::put($row, T::TOLD, $userId);
            } else {
                $row->save();
            }

            $changes === [] || Audit::record('commerce.phone_shop.repair.price', $row->operation, summary: __('repairs.audit.price', ['code' => $row->code()], 'bn'), changes: $changes, business: $row->business_id);
        });
    }

    /** The customer said yes to the price, on this day, by phone or in the shop. @throws RepairException no_price, yes_day, how, moved, state */
    public static function agree(T $ticket, ?string $day, ?string $how, string $userId): T
    {
        return self::within($ticket, function (T $row) use ($day, $how, $userId) {
            in_array($row->step, T::WORK, true) && $row->agreed_on === null || throw new RepairException('moved');
            $day = filled($day) ? (string) $day : Tickets::today();

            if ($row->price_paisa === null) {
                throw new RepairException('no_price', [], 'price');
            }
            if ($day > Tickets::today() || $day < $row->taken_on->toDateString()) {
                throw new RepairException('yes_day', [], 'agreed_on');
            }
            if (! in_array($how, self::HOW, true)) {
                throw new RepairException('how', [], 'agreed_how');
            }

            self::put($row, T::AGREED, $userId, ['agreed_on' => $day, 'agreed_how' => $how]);
            Audit::record('commerce.phone_shop.repair.agreed', $row->operation, summary: __('repairs.audit.agreed', ['code' => $row->code(), 'how' => __('repairs.how.'.$how, [], 'bn')], 'bn'), business: $row->business_id);
        });
    }

    /** The last step was pressed by mistake. @throws RepairException nothing_back, state */
    public static function back(T $ticket): T
    {
        return self::within($ticket, function (T $row) {
            $last = RepairMove::query()->withoutGlobalScope('business')->where('ticket_id', $row->getKey())->whereNull('undone_at')->orderByDesc('made_at')->orderByDesc('id')->first();

            if ($last === null || $last->to_step !== $row->step || $last->to_step === T::GIVEN) {
                throw new RepairException('nothing_back');
            }

            $last->forceFill(['undone_at' => now()])->save();
            $row->forceFill(['step' => $last->from_step] + array_intersect_key($last->before, array_flip(self::KEPT)))->save();
        });
    }

    /** Who does it: a member of the staff by the name, or just a name; empty = nobody yet. @throws RepairException state */
    public static function worker(T $ticket, ?string $name): T
    {
        $name = Tickets::text($name, 60);

        return self::within($ticket, function (T $row) use ($name) {
            $same = $name === null ? collect() : Work::staff((string) $row->business_id)->filter(fn (string $n) => Item::normalizeName($n) === Item::normalizeName($name));
            // Two of the staff with one name: only the name is kept.
            $row->forceFill(['worker_name' => $name, 'worker_party_id' => $same->count() === 1 ? $same->keys()->first() : null])->save();
        });
    }

    /** What the technician found. @throws RepairException state */
    public static function found(T $ticket, ?string $words): T
    {
        return self::within($ticket, fn (T $row) => $row->forceFill(['found' => Tickets::text($words, 500)])->save());
    }

    /** Names to offer: the staff and those written before. @return list<string> */
    public static function names(Business $business): array
    {
        return Work::staff((string) $business->getKey())->values()->concat(T::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->whereNotNull('worker_name')->distinct()->orderBy('worker_name')->limit(50)->pluck('worker_name'))->unique()->values()->all();
    }

    /** A new step with its trace; the state of the operation follows. Inside a transaction that has the ticket. @param array<string, mixed> $more of KEPT */
    public static function put(T $row, string $to, string $userId, array $more = []): void
    {
        $before = [];

        foreach (array_keys($more) as $key) {
            $value = $row->getAttribute($key);
            $before[$key] = $value instanceof \DateTimeInterface ? ($key === 'agreed_on' ? $value->format('Y-m-d') : $value->format('Y-m-d H:i:sP')) : $value;
        }

        (new RepairMove)->forceFill(['business_id' => $row->business_id, 'ticket_id' => $row->getKey(), 'from_step' => $row->step, 'to_step' => $to, 'before' => (object) $before, 'made_by' => $userId, 'made_at' => now()])->save();
        $row->forceFill(['step' => $to] + $more)->save();
        self::follow($row);
    }

    /** The state of the operation after the step changed. */
    public static function follow(T $row): void
    {
        if ($row->state === T::CANCELLED) {
            return;
        }

        $to = match ($row->step) {
            T::TAKEN => T::PLANNED, T::READY => T::READY, T::GIVEN => T::DELIVERED, default => T::ACTIVE
        };
        [$at, $end] = [array_search($row->state, self::WAY, true), array_search($to, self::WAY, true)];

        while ($at !== $end) {
            $at += $end <=> $at;
            Operations::transition($row->operation, self::WAY[$at], max($row->taken_on->toDateString(), Tickets::today()), null, true);
        }

        $row->forceFill(['state' => $to, 'delivered_at' => $to === T::DELIVERED ? ($row->delivered_at ?? now()) : null])->save();
    }

    /** @param \Closure(T): mixed $do @throws RepairException state */
    private static function within(T $ticket, \Closure $do): T
    {
        return DB::transaction(function () use ($ticket, $do) {
            $row = Tickets::lock($ticket);
            Tickets::open($row);
            $do($row);
            self::follow($row);

            return $ticket->setRawAttributes($row->getAttributes(), true);
        });
    }
}
