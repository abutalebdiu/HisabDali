<?php

namespace App\Modules\LaundrySms\Support;

use App\Models\Business;
use App\Models\User;
use App\Modules\LaundryOrders\Models\LaundryOrder;
use App\Modules\LaundrySms\Models\LaundryMessage;
use Illuminate\Support\Facades\DB;

/** M43.06 What people do with the list of the day: "told", "no need" and the way back on the same day; old rows go. With ReadySms the only writer of laundry_messages. Added by hand (batch 27). */
final class Told
{
    /** @throws SmsException gone (not in the list any more, or somebody was quicker) */
    public static function mark(Business $business, string $orderId, string $kind, string $state, ?User $by): void
    {
        $item = in_array($state, [LaundryMessage::TOLD, LaundryMessage::LEFT], true) ? Waiting::of($business)->first(fn (WaitingItem $i) => (string) $i->order->getKey() === $orderId && $i->kind === $kind) : null;

        if ($item === null) {
            throw new SmsException('gone');
        }

        $done = DB::transaction(function () use ($business, $item, $state, $by) {
            $row = Waiting::rows($business)->where('order_id', $item->order->getKey())->where('kind', $item->kind)->lockForUpdate()->first();

            if ($row === null) {
                return self::take($business, $item->order, $item->kind, $state, $by);
            }

            // The SMS did not go out and somebody called instead.
            return $row->state === LaundryMessage::FAILED && $row->forceFill(['state' => $state, 'day' => ReadySettings::today(), 'created_by' => $by?->getKey()])->save();
        });

        if (! $done) {
            throw new SmsException('gone');
        }
    }

    /** Pressed by mistake: back into the list, on the same day. An SMS that went out stays. */
    public static function undo(LaundryMessage $row): bool
    {
        return LaundryMessage::query()->withoutGlobalScope('business')->whereKey($row->getKey())->whereIn('state', [LaundryMessage::TOLD, LaundryMessage::LEFT])->where('day', ReadySettings::today())->delete() === 1;
    }

    /** Writes the row; false when the same thing was written already. */
    public static function take(Business $business, LaundryOrder $order, string $kind, string $state, ?User $by = null): bool
    {
        return DB::table('laundry_messages')->insertOrIgnore([
            'id' => (new LaundryMessage)->newUniqueId(), 'business_id' => $business->getKey(), 'order_id' => $order->getKey(), 'party_id' => $order->party_id, 'kind' => $kind,
            'day' => ReadySettings::today(), 'state' => $state, 'created_by' => $by?->getKey(), 'created_at' => now(), 'updated_at' => now(),
        ]) === 1;
    }

    /** Every night: who was told a year ago is nobody's business any more; of orders that still wait it stays. */
    public static function purge(): int
    {
        return \App\Support\Privacy\Retention::free(DB::table('laundry_messages'), 'mobile_numbers', 'business_id')->where('day', '<', ReadySettings::now()->subMonths((int) ReadySettings::get('keep_months'))->toDateString())
            ->whereNotIn('order_id', DB::table('laundry_orders')->where('state', LaundryOrder::READY)->select('id'))->delete();
    }

    /** The owner deletes the account: nobody is told anything from the closed businesses. */
    public static function forget(string $userId): void
    {
        $closed = DB::table('businesses')->where('owner_id', $userId)->select('id');
        DB::table('laundry_messages')->whereIn('business_id', $closed)->delete();
        DB::table('laundry_consents')->whereIn('business_id', $closed)->delete();
    }
}
