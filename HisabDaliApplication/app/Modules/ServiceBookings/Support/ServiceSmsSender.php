<?php

namespace App\Modules\ServiceBookings\Support;

use App\Models\User;
use App\Modules\AccountSecurity\Support\CodeSms;
use App\Modules\Notifications\Support\QuietHours;
use App\Modules\ServiceBookings\Models\BookingAsk;
use App\Modules\ServiceBookings\Models\ServiceBooking;
use App\Modules\ServiceBookings\Models\ServiceSms;
use App\Modules\ServiceCatalog\Support\ServiceSettings;
use App\Modules\ServiceJobs\Models\ServiceQuote;
use App\Modules\Sms\Support\BusinessSms;
use App\Modules\Sms\Support\SmsGateways;
use App\Modules\Sms\Support\SmsSettings;
use App\Modules\Sms\Support\SmsText;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/**
 * M81.05 SMS about bookings, at HisabDali's own cost: each event is a switch
 * of the admin (ServiceSettings "sms_<event>", all off at the start), so many
 * a day at most. queue() only writes a row; the job of the minute sends it, or
 * when the quiet hours are over, and leaves it out when the booking has moved
 * on meanwhile. The notice in the app goes whether or not there is an SMS
 * (BookingNotices). Added by hand (batch 22).
 */
final class ServiceSmsSender
{
    /** confirmed and pick go to the buyer, new to the owner of the provider. */
    public const EVENTS = ['confirmed', 'pick', 'new', ...self::LATER];

    /** Batch 23, to the buyer: their words come from the module that sends them. */
    public const LATER = ['on_the_way', 'started', 'quote', 'done', 'moved', 'bill'];

    /** @param string|null $words the whole name of the words, "service_job.sms.on_the_way"; null = service_booking.sms.<event> @param array<string, string|callable(): string> $fill more words to fill in */
    public static function buyer(ServiceBooking $booking, string $event, string $dedupe, ?string $words = null, array $fill = []): bool
    {
        $locale = User::query()->whereKey($booking->user_id)->value('locale');

        return self::queue($booking, $event, (string) $booking->buyer_mobile, (string) $locale, $dedupe, $words, $fill);
    }

    public static function provider(ServiceBooking $booking, string $dedupe): bool
    {
        $owner = $booking->business()->first()?->owner;

        return $owner !== null && $owner->status === 'active' && self::queue($booking, 'new', (string) $owner->mobile, (string) $owner->locale, $dedupe);
    }

    private static function queue(ServiceBooking $booking, string $event, string $mobile, string $locale, string $dedupe, ?string $words = null, array $more = []): bool
    {
        $mobile = BusinessSms::normalizeMobile($mobile);

        if (! in_array($event, self::EVENTS, true) || ! ServiceSettings::get('sms_'.$event) || ! CodeSms::ready() || $mobile === null) {
            return false;
        }

        $body = BookingWords::in($locale, fn () => trim((string) __($words ?? 'service_booking.sms.'.$event, array_map(fn ($v) => is_string($v) ? $v : (string) $v(), $more) + [
            'number' => $booking->number, 'service' => $booking->words(), 'when' => BookingWords::when($booking->day, $booking->slot), 'provider' => $booking->provider_name, 'time' => BookingWords::time($booking->answer_by),
        ])));

        return DB::table('service_sms')->insertOrIgnore([
            'id' => (string) Str::uuid7(), 'service_booking_id' => $booking->getKey(), 'event' => $event, 'mobile' => $mobile, 'body' => mb_substr($body, 0, 640), 'segments' => SmsText::segments($body), 'status' => 'queued',
            'dedupe_key' => mb_substr($event.':'.$dedupe, 0, 160), 'scheduled_for' => QuietHours::release(now()), 'created_at' => now(), 'updated_at' => now(),
        ]) === 1;
    }

    /** The job, every minute. @return array{sent: int, failed: int, skipped: int} */
    public static function run(): array
    {
        $done = ['sent' => 0, 'failed' => 0, 'skipped' => 0];
        // Stopped half way: it may have gone out, so it is never sent again.
        ServiceSms::query()->where('status', 'sending')->where('updated_at', '<', now()->subMinutes(10))->update(['status' => 'failed', 'reason' => 'interrupted']);

        foreach (ServiceSms::query()->where('status', 'queued')->where(fn ($q) => $q->whereNull('scheduled_for')->orWhere('scheduled_for', '<=', now()))->orderBy('created_at')->orderBy('id')->limit(100)->pluck('id') as $id) {
            if (ServiceSms::query()->whereKey($id)->where('status', 'queued')->update(['status' => 'sending', 'updated_at' => now()]) !== 1) {
                continue;
            }

            $row = ServiceSms::query()->with('booking')->findOrFail($id);

            try {
                $result = self::send($row);
            } catch (Throwable $e) {
                Log::warning('service_sms failed', ['id' => (string) $id, 'error' => $e::class]);
                $result = ['status' => 'failed', 'reason' => 'gateway_error'];
            }

            $row->forceFill($result)->save();
            $done[$result['status']]++;
        }

        return $done;
    }

    public static function today(): int
    {
        return ServiceSms::query()->where('status', 'sent')->where('sent_at', '>=', QuietHours::dayStart(now()))->count();
    }

    /** @return array<string, mixed> */
    private static function send(ServiceSms $row): array
    {
        return match (true) {
            ! self::stillTrue($row) => ['status' => 'skipped', 'reason' => 'moved_on'],
            ! ServiceSettings::get('sms_'.$row->event) || ! CodeSms::ready() => ['status' => 'skipped', 'reason' => 'off'],
            self::today() >= (int) ServiceSettings::get('sms_daily_max') => ['status' => 'skipped', 'reason' => 'daily_limit'],
            default => self::deliver($row),
        };
    }

    /** After a night the booking may stand somewhere else: nobody is told what is no longer so. */
    private static function stillTrue(ServiceSms $row): bool
    {
        $booking = $row->booking;

        if (in_array($row->event, self::LATER, true)) {
            // News of a job that goes on: of no use half a day later, when it was cancelled, or when it has gone further.
            return $booking !== null && $booking->state !== ServiceBooking::CANCELLED && $row->created_at->gt(now()->subHours(12)) && match ($row->event) {
                'on_the_way' => $booking->state === ServiceBooking::ON_THE_WAY,
                'started' => $booking->state === ServiceBooking::STARTED,
                'quote' => $booking->quotes()->where('state', ServiceQuote::SENT)->exists(),
                default => true,
            };
        }

        return $booking !== null && ($booking->state === ServiceBooking::PICK ? $booking->pickUntil() : $booking->starts_at)->isFuture() && match ($row->event) {
            'confirmed' => $booking->state === ServiceBooking::CONFIRMED,
            'pick' => $booking->state === ServiceBooking::PICK,
            default => $booking->state === ServiceBooking::REQUESTED && BookingAsk::query()->whereKey(Str::after((string) $row->dedupe_key, ':'))->where('result', BookingAsk::WAITING)->exists(),
        };
    }

    /** @return array<string, mixed> */
    private static function deliver(ServiceSms $row): array
    {
        $result = SmsGateways::current()->send($row->mobile, $row->body, SmsSettings::get('sender_id'));

        return ($result['ok'] ?? false) ? ['status' => 'sent', 'sent_at' => now()] : ['status' => 'failed', 'reason' => mb_substr((string) ($result['error'] ?? 'gateway_failed'), 0, 60)];
    }
}
