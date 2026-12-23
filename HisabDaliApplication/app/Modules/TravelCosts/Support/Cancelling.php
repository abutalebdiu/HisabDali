<?php

namespace App\Modules\TravelCosts\Support;

use App\Models\Voucher;
use App\Modules\TravelBookings\Models\TravelBooking;
use App\Modules\TravelBookings\Support\BookingException;
use App\Modules\TravelBookings\Support\Bookings;
use App\Modules\TravelBookings\Support\Payments;
use App\Modules\TravelCosts\Models\TravelCost;
use App\Modules\TravelPackages\Models\TravelGroup;
use App\Modules\TravelPackages\Support\Groups;
use App\Support\Display;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Ramsey\Uuid\Uuid;

/**
 * M44.05 A group is cancelled in steps, each of them pressed by a person and
 * each complete in itself, so it can be stopped and gone on with later:
 * bookings, money of the customers, costs, the group. What is left to do is
 * always read anew. Nothing is sent to anybody. Added by hand (batch 28).
 */
final class Cancelling
{
    /** @return array{open: Collection<int, TravelBooking>, held: Collection<int, TravelBooking>, money: array<string, array<string, mixed>>, costs: Collection<int, TravelCost>, ahead: int, done: bool, ready: bool} */
    public static function state(TravelGroup $group): array
    {
        $bookings = TravelBooking::query()->withoutGlobalScope('business')->where('group_id', $group->getKey())->with(['operation', 'party', 'dues'])->withCount('lines')->orderBy('created_at')->orderBy('id')->get();
        $money = Payments::ofMany($bookings);
        $costs = TravelCost::query()->withoutGlobalScope('business')->where('group_id', $group->getKey())->standing()->with(['voucher', 'backs.voucher', 'party'])->orderBy('spent_on')->orderBy('created_at')->get()->filter(fn (TravelCost $c) => $c->sums()['open'] > 0)->values();
        $open = $bookings->filter(fn (TravelBooking $b) => $b->isOpen())->values();

        return [
            'open' => $open, 'money' => $money, 'costs' => $costs, 'held' => $bookings->filter(fn (TravelBooking $b) => $b->state === TravelBooking::CANCELLED && $money[(string) $b->getKey()]['held'] > 0)->values(),
            'ahead' => (int) $costs->sum(fn (TravelCost $c) => $c->sums()['open']), 'done' => $group->state === TravelGroup::CANCELLED, 'ready' => $open->isEmpty() && $costs->isEmpty(),
        ];
    }

    /** Every booking that stands is cancelled with one reason, and no new one is taken. What was paid stays owed to the customers. @return int how many @throws CostException|\App\Modules\TravelBookings\Support\BookingException */
    public static function bookings(TravelGroup $group, string $reason, string $userId): int
    {
        return DB::transaction(function () use ($group, $reason, $userId) {
            $row = self::notLeft($group);
            Groups::closeBookings($row);
            $bookings = TravelBooking::query()->withoutGlobalScope('business')->where('group_id', $row->getKey())->whereIn('state', [TravelBooking::WAITING, TravelBooking::ACTIVE])->orderBy('id')->get();
            $bookings->each(fn (TravelBooking $b) => Bookings::cancel($b, $reason, $userId));

            return $bookings->count();
        });
    }

    /**
     * Money of cancelled bookings of the group handed back, to several at
     * once: all that is held for each, one voucher each. A sum that is not
     * what the person saw stops all of it.
     *
     * @param  array<string, int>  $sums  booking id => paisa as shown
     * @return array{n: int, paisa: int}
     *
     * @throws CostException|BookingException
     */
    public static function giveBack(TravelGroup $group, array $sums, string $accountId, string $day, string $key, string $userId): array
    {
        $key = Costs::key($key);

        return DB::transaction(function () use ($group, $sums, $accountId, $day, $key, $userId) {
            $row = Groups::lock($group);
            $done = ['n' => 0, 'paisa' => 0];

            foreach (TravelBooking::query()->withoutGlobalScope('business')->where('group_id', $row->getKey())->whereIn('id', array_keys($sums))->where('state', TravelBooking::CANCELLED)->with('operation')->orderBy('id')->get() as $booking) {
                $own = Uuid::uuid5($key, (string) $booking->getKey())->toString();

                // The same form a second time.
                if (Voucher::query()->withoutGlobalScope('business')->where('business_id', $row->business_id)->where('client_uuid', $own)->exists()) {
                    continue;
                }

                if (Payments::of($booking)['held'] !== $sums[(string) $booking->getKey()]) {
                    throw new CostException('held_changed', ['code' => Display::digits($booking->number())], 'give');
                }

                $done['paisa'] += (int) Payments::giveBack($booking, $sums[(string) $booking->getKey()], 0, $accountId, $day, $own, $userId)->total_paisa;
                $done['n']++;
            }

            return $done;
        });
    }

    /** The last step. @throws CostException|\App\Modules\TravelPackages\Support\TravelException */
    public static function group(TravelGroup $group, string $reason, string $userId): TravelGroup
    {
        return Groups::move($group, TravelGroup::CANCELLED, $userId, $reason);
    }

    /** @throws CostException */
    private static function notLeft(TravelGroup $group): TravelGroup
    {
        $row = Groups::lock($group);

        return in_array($row->state, [TravelGroup::PLANNED, TravelGroup::ACTIVE], true) ? $row : throw new CostException('group_state', ['state' => $row->stateLabel()]);
    }
}
