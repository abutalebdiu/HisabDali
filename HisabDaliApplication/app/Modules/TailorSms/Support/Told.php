<?php

namespace App\Modules\TailorSms\Support;

use App\Models\Business;
use App\Models\User;
use App\Modules\TailorOrders\Models\TailorOrder;
use App\Modules\TailorSms\Models\TailorMessage;
use Illuminate\Support\Facades\DB;

/** M62.03 What people do with the list of the day: "told", "no need" and the way back on the same day; old rows go. With ReadySms the only writer of tailor_messages. Added by hand (batch 37). */
final class Told
{
    /** @throws SmsException gone (not in the list any more, or somebody was quicker) */
    public static function mark(Business $business, string $orderId, string $kind, string $state, ?User $by): void
    {
        $item = in_array($state, [TailorMessage::TOLD, TailorMessage::LEFT], true) ? Waiting::of($business)->first(fn (WaitingItem $i) => (string) $i->order->getKey() === $orderId && $i->kind === $kind) : null;

        if ($item === null) {
            throw new SmsException('gone');
        }

        $done = DB::transaction(function () use ($business, $item, $state, $by) {
            $row = Waiting::rows($business)->where('order_id', $item->order->getKey())->where('kind', $item->kind)->lockForUpdate()->first();

            if ($row === null) {
                return self::take($business, $item->order, $item->kind, $state, $by);
            }

            // The SMS did not go out and somebody called instead.
            return $row->state === TailorMessage::FAILED && $row->forceFill(['state' => $state, 'day' => ReadySettings::today(), 'created_by' => $by?->getKey()])->save();
        });

        if (! $done) {
            throw new SmsException('gone');
        }
    }

    /** Pressed by mistake: back into the list, on the same day. An SMS that went out stays. */
    public static function undo(TailorMessage $row): bool
    {
        $mine = fn () => TailorMessage::query()->withoutGlobalScope('business')->whereKey($row->getKey())->whereIn('state', [TailorMessage::TOLD, TailorMessage::LEFT])->where('day', ReadySettings::today());

        // An SMS was tried before the call and may have gone out after all: the customer is back in the list for a call, never for a second SMS.
        return $mine()->whereNotNull('reason')->update(['state' => TailorMessage::FAILED, 'updated_at' => now()]) === 1 || $mine()->delete() === 1;
    }

    /** Writes the row; false when the same thing was written already. */
    public static function take(Business $business, TailorOrder $order, string $kind, string $state, ?User $by = null): bool
    {
        return DB::table('tailor_messages')->insertOrIgnore([
            'id' => (new TailorMessage)->newUniqueId(), 'business_id' => $business->getKey(), 'order_id' => $order->getKey(), 'party_id' => $order->party_id, 'kind' => $kind,
            'day' => ReadySettings::today(), 'state' => $state, 'created_by' => $by?->getKey(), 'created_at' => now(), 'updated_at' => now(),
        ]) === 1;
    }

    /** Every night: who was told a year ago is nobody's business any more; of orders that still wait it stays. */
    public static function purge(): int
    {
        return \App\Support\Privacy\Retention::free(DB::table('tailor_messages'), 'mobile_numbers', 'business_id')->where('day', '<', ReadySettings::now()->subMonths((int) ReadySettings::get('keep_months'))->toDateString())
            ->whereNotIn('order_id', DB::table('tailor_orders')->where('state', TailorOrder::READY)->select('id'))->delete();
    }

    /** The owner deletes the account: nobody is told anything from the closed businesses. */
    public static function forget(string $userId): void
    {
        $closed = DB::table('businesses')->where('owner_id', $userId)->select('id');
        DB::table('tailor_messages')->whereIn('business_id', $closed)->delete();
        DB::table('tailor_consents')->whereIn('business_id', $closed)->delete();
    }
}
