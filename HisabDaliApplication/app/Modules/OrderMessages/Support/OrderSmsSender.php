<?php

namespace App\Modules\OrderMessages\Support;

use App\Models\Business;
use App\Modules\Notifications\Support\QuietHours;
use App\Modules\OrderMessages\Models\OrderSms;
use App\Modules\SellerOrders\Models\SellerOrder;
use App\Modules\Sms\Models\SmsMessage;
use App\Modules\Sms\Support\BusinessSms;
use App\Modules\Sms\Support\SmsGateways;
use App\Modules\Sms\Support\SmsSettings;
use App\Modules\Sms\Support\SmsText;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/**
 * M22.04 SMS to the buyer about an order. Two may pay, never both:
 *
 *  - HisabDali, for the events the admin switched on: straight to the
 *    gateway, no seller's balance is touched (like FeeReminders);
 *  - else the seller, for the events they switched on, from their own
 *    bought SMS (BusinessSms, purpose order_update).
 *
 * queue() only writes a row, so a slow gateway never holds up an order; the
 * job sends it within a minute, or at the end of the quiet hours. One
 * notice of an order makes one SMS (dedupe_key), one order no more than
 * max_per_order, and one that is out of date in the morning is left out.
 * The buyer's number is not kept here. Added by hand (batch 15).
 */
final class OrderSmsSender
{
    /** @param array<string, string> $values */
    public static function queue(SellerOrder $order, string $event, string $key, string $subject, array $values, string $locale = 'bn'): void
    {
        $order->loadMissing('business');
        $payer = self::payer($order, $event);

        if ($payer === null || BusinessSms::normalizeMobile($order->buyer_mobile) === null || ! BuyerChoices::mayTell($order, $event, bySms: true)) {
            return;
        }

        $body = OrderTexts::make(OrderEvents::BUYER, $key, 'sms', $locale, $values);

        if ($body === null || $body === '') {
            return;
        }

        DB::transaction(function () use ($order, $event, $key, $subject, $payer, $body) {
            // Two notices of one order at the same moment count one after the other.
            DB::select('SELECT pg_advisory_xact_lock(hashtext(?))', ['order_sms.'.$order->getKey()]);
            $max = (int) OrderMessageSettings::get('max_per_order');
            $full = OrderSms::query()->where('seller_order_id', $order->getKey())->where('status', '!=', OrderSms::SKIPPED)->count() >= $max;

            DB::table('order_sms')->insertOrIgnore([
                'id' => (string) Str::uuid7(), 'business_id' => $order->business_id, 'seller_order_id' => $order->getKey(), 'event' => $event, 'notice' => $key,
                'payer' => $payer, 'status' => $full ? OrderSms::SKIPPED : OrderSms::QUEUED, 'reason' => $full ? 'too_many' : null, 'body' => $body, 'segments' => SmsText::segments($body),
                'dedupe_key' => mb_substr($order->getKey().':'.$key.':'.$subject, 0, 160), 'scheduled_for' => QuietHours::release(now()), 'created_at' => now(), 'updated_at' => now(),
            ]);
        });
    }

    /** Who pays an SMS about this event of this order; null = none is sent. */
    public static function payer(SellerOrder $order, string $event): ?string
    {
        return match (true) {
            OrderMessageSettings::on(OrderEvents::BUYER, $event, 'sms') => OrderSms::PLATFORM,
            $order->business !== null && in_array($event, OrderMessageSettings::ofSeller($order->business), true) => OrderSms::SELLER,
            default => null,
        };
    }

    /** The job, every minute. @return array{sent: int, failed: int, skipped: int} */
    public static function run(): array
    {
        $done = ['sent' => 0, 'failed' => 0, 'skipped' => 0];

        // Stopped half way: it may have gone out, so it is never sent again.
        OrderSms::query()->where('status', OrderSms::SENDING)->where('updated_at', '<', now()->subMinutes((int) OrderMessageSettings::get('stuck_minutes')))
            ->update(['status' => OrderSms::FAILED, 'reason' => 'interrupted']);

        $ids = OrderSms::query()->where('status', OrderSms::QUEUED)->where(fn ($q) => $q->whereNull('scheduled_for')->orWhere('scheduled_for', '<=', now()))
            ->orderBy('created_at')->orderBy('id')->limit((int) OrderMessageSettings::get('batch'))->pluck('id');

        foreach ($ids as $id) {
            // Only the run that took the row sends it.
            if (OrderSms::query()->whereKey($id)->where('status', OrderSms::QUEUED)->update(['status' => OrderSms::SENDING, 'updated_at' => now()]) !== 1) {
                continue;
            }

            $row = OrderSms::query()->with(['order.business'])->findOrFail($id);

            try {
                $result = self::send($row);
            } catch (Throwable $e) {
                Log::warning('order_sms.failed', ['id' => (string) $id, 'error' => $e->getMessage()]);
                $result = ['status' => OrderSms::FAILED, 'reason' => 'gateway_error'];
            }

            $row->forceFill($result)->save();
            $done[$result['status']]++;
        }

        return $done;
    }

    /** @return array<string, mixed> status, and reason, sent_at, sms_message_id */
    private static function send(OrderSms $row): array
    {
        $order = $row->order;
        $skip = fn (string $why) => ['status' => OrderSms::SKIPPED, 'reason' => $why];

        if ($order?->business === null || ! OrderEvents::stillTrue($row->event, $order->state)) {
            return $skip('out_of_date');
        }

        // In the morning only the newest of the night, but always what is a must.
        if ($row->scheduled_for !== null && ! OrderEvents::isMust($row->event)
            && OrderSms::query()->where('seller_order_id', $row->seller_order_id)->where('status', OrderSms::QUEUED)->where('created_at', '>', $row->created_at)->exists()) {
            return $skip('newer');
        }

        return $row->payer === OrderSms::PLATFORM ? self::byPlatform($row, $order) : self::bySeller($row, $order, $order->business);
    }

    private static function byPlatform(OrderSms $row, SellerOrder $order): array
    {
        $max = (int) OrderMessageSettings::get('daily_max');

        if ($max > 0 && OrderSms::query()->where('payer', OrderSms::PLATFORM)->where('status', OrderSms::SENT)->where('sent_at', '>=', QuietHours::dayStart(now()))->count() >= $max) {
            return ['status' => OrderSms::SKIPPED, 'reason' => 'daily_limit'];
        }

        $result = SmsGateways::current()->send((string) BusinessSms::normalizeMobile($order->buyer_mobile), $row->body, SmsSettings::get('sender_id'));

        return ($result['ok'] ?? false) ? ['status' => OrderSms::SENT, 'sent_at' => now()]
            : ['status' => OrderSms::FAILED, 'reason' => mb_substr((string) ($result['error'] ?? 'gateway_failed'), 0, 60)];
    }

    private static function bySeller(OrderSms $row, SellerOrder $order, Business $business): array
    {
        $message = BusinessSms::send($business, (string) $order->buyer_mobile, $row->body, 'order_update', null, $order);

        return ['sms_message_id' => $message->getKey()] + ($message->status === SmsMessage::SENT
            ? ['status' => OrderSms::SENT, 'sent_at' => now()]
            : ['status' => OrderSms::FAILED, 'reason' => $message->status === SmsMessage::NO_BALANCE ? 'no_balance' : mb_substr((string) $message->error, 0, 60)]);
    }

    /** SMS and parts sent this month (Dhaka), by who paid. @return array<string, array{n: int, segments: int}> */
    public static function month(?Business $business = null): array
    {
        $rows = OrderSms::query()->where('status', OrderSms::SENT)->where('sent_at', '>=', Carbon::now('Asia/Dhaka')->startOfMonth()->utc())
            ->when($business !== null, fn ($q) => $q->where('business_id', $business->getKey()))
            ->toBase()->selectRaw('payer, count(*) as n, coalesce(sum(segments), 0) as segments')->groupBy('payer')->get()->keyBy('payer');

        return array_map(fn (string $p) => ['n' => (int) ($rows[$p]->n ?? 0), 'segments' => (int) ($rows[$p]->segments ?? 0)], [OrderSms::PLATFORM => OrderSms::PLATFORM, OrderSms::SELLER => OrderSms::SELLER]);
    }
}
