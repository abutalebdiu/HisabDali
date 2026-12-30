<?php

namespace App\Modules\RestKitchen\Support;

use App\Models\Business;
use App\Modules\RestKitchen\Models\RestSlip;
use App\Modules\RestKitchen\Models\RestSlipLine;
use App\Modules\RestOrders\Models\RestOrder;
use App\Modules\RestOrders\Models\RestOrderLine;
use App\Modules\RestOrders\Support\OrderException;
use App\Modules\RestOrders\Support\OrderSettings;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * M82.02 The only writer of rest_slips and their lines. Slips are made by
 * App\Modules\RestOrders\Support\Orders, inside its transaction with the
 * order locked; what the cook and the waiter press comes here. When food is
 * called off, the slips that ask for it are marked too, the last one first,
 * and one with nothing left on it goes off the kitchen page by itself.
 * Added by hand (batch 46).
 */
final class Slips
{
    /** @return Builder<RestSlip> */
    public static function query(Business $business): Builder
    {
        return RestSlip::query()->withoutGlobalScope('business')->where('rest_slips.business_id', $business->getKey());
    }

    /** What the kitchen has to look at, the oldest first; nothing from before yesterday, where nobody pressed "given". @return Collection<int, RestSlip> */
    public static function waiting(Business $business): Collection
    {
        return self::query($business)->where('state', '!=', RestSlip::SERVED)->where('day', '>=', CarbonImmutable::now('Asia/Dhaka')->subDay()->toDateString())->with(['lines', 'order.restTable'])->orderBy('made_at')->orderBy('no')->limit((int) OrderSettings::get('kitchen_cards'))->get();
    }

    /** From the order to "ready", the average of the day. @return array{n: int, minutes: ?int} */
    public static function pace(Business $business, string $day): array
    {
        $row = self::query($business)->toBase()->where('day', $day)->where('kind', RestSlip::NEW)->whereNotNull('ready_at')->selectRaw('count(*) as n, avg(extract(epoch from (ready_at - made_at))) as seconds')->first();

        return ['n' => (int) $row->n, 'minutes' => (int) $row->n === 0 ? null : (int) round((float) $row->seconds / 60)];
    }

    /**
     * Called by Orders only.
     *
     * @param  list<array{line: RestOrderLine, qty: int}>  $rows
     */
    public static function make(RestOrder $order, string $kind, array $rows, ?string $reason, ?string $userId): RestSlip
    {
        $day = OrderSettings::today();
        DB::select('select pg_advisory_xact_lock(hashtext(?))', ['rest.slip:'.$order->business_id]);
        $slip = (new RestSlip)->forceFill([
            'business_id' => $order->business_id, 'order_id' => $order->getKey(), 'day' => $day, 'kind' => $kind, 'reason' => $reason, 'made_at' => now(), 'created_by' => $userId,
            'no' => 1 + (int) RestSlip::query()->withoutGlobalScope('business')->where('business_id', $order->business_id)->where('day', $day)->max('no'),
        ]);
        $slip->save();

        foreach ($rows as $i => $row) {
            (new RestSlipLine)->forceFill(['slip_id' => $slip->getKey(), 'order_line_id' => $row['line']->getKey(), 'position' => $i + 1, 'name' => $row['line']->name, 'qty' => $row['qty'], 'note' => $row['line']->note])->save();
            $kind === RestSlip::CANCEL && self::strike($order, (string) $row['line']->getKey(), $row['qty']);
        }

        return $slip->load('lines');
    }

    /** The slips of one order go with its food to another. */
    public static function follow(RestOrder $from, RestOrder $to): void
    {
        RestSlip::query()->withoutGlobalScope('business')->where('order_id', $from->getKey())->update(['order_id' => $to->getKey(), 'updated_at' => now()]);
    }

    /** A table has paid for all of it: what was ready there was brought, also when nobody pressed it. Called by Orders only. */
    public static function brought(RestOrder $order): void
    {
        RestSlip::query()->withoutGlobalScope('business')->where('order_id', $order->getKey())->where('kind', RestSlip::NEW)->where('state', RestSlip::READY)->update(['state' => RestSlip::SERVED, 'served_at' => now(), 'updated_at' => now()]);
    }

    /** One press of the cook or the waiter; a step back is allowed, a wrong press happens. @throws OrderException state */
    public static function to(RestSlip $slip, string $state): RestSlip
    {
        in_array($state, RestSlip::STATES, true) || throw new OrderException('rest_kitchen.state');

        return DB::transaction(function () use ($slip, $state) {
            $row = RestSlip::query()->withoutGlobalScope('business')->whereKey($slip->getKey())->lockForUpdate()->firstOrFail();

            // A slip that something was changed or called off is only seen, not cooked.
            if (! $row->isFood() && ! in_array($state, [RestSlip::WAITING, RestSlip::SERVED], true)) {
                throw new OrderException('rest_kitchen.state');
            }

            if ($row->state !== $state) {
                $at = array_search($state, RestSlip::STATES, true);
                $row->forceFill(['state' => $state]);

                foreach ([RestSlip::COOKING => 'cooking_at', RestSlip::READY => 'ready_at', RestSlip::SERVED => 'served_at'] as $key => $column) {
                    $here = array_search($key, RestSlip::STATES, true);
                    // A step that was jumped over has no time: it does not count for the average.
                    $row->forceFill([$column => $here > $at ? null : ($here === $at ? now() : $row->{$column})]);
                }

                $row->save();
            }

            return $slip->setRawAttributes($row->getAttributes(), true);
        });
    }

    /** So many plates of this line are off the slips that are not served yet, the last slip first. */
    private static function strike(RestOrder $order, string $lineId, int $qty): void
    {
        $slips = RestSlip::query()->withoutGlobalScope('business')->where('order_id', $order->getKey())->where('kind', RestSlip::NEW)->orderByDesc('made_at')->orderByDesc('no')->lockForUpdate()->with('lines')->get();

        // First what is still at the kitchen, then what was brought already.
        foreach ($slips->sortBy(fn (RestSlip $s) => $s->state === RestSlip::SERVED ? 1 : 0) as $slip) {
            foreach ($slip->lines->where('order_line_id', $lineId) as $line) {
                $off = min($qty, $line->left());

                if ($off > 0) {
                    $line->forceFill(['qty_off' => $line->qty_off + $off])->save();
                    $qty -= $off;
                }
            }

            if ($slip->state !== RestSlip::SERVED && $slip->lines->every(fn (RestSlipLine $l) => $l->left() === 0)) {
                $slip->forceFill(['state' => RestSlip::SERVED, 'served_at' => now(), 'ready_at' => null])->save();
            }

            if ($qty === 0) {
                return;
            }
        }
    }
}
