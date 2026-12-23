<?php

namespace App\Modules\Classifieds\Support;

use App\Models\User;
use App\Modules\AccountSecurity\Support\CodeSms;
use App\Modules\Classifieds\Models\Ad;
use App\Modules\Classifieds\Models\AdSms;
use App\Modules\Notifications\Support\QuietHours;
use App\Modules\Sms\Support\BusinessSms;
use App\Modules\Sms\Support\SmsGateways;
use App\Modules\Sms\Support\SmsSettings;
use App\Modules\Sms\Support\SmsText;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/**
 * M80 SMS to the poster of an ad, at HisabDali's own cost: each event is a
 * switch of the admin (AdSettings "sms_<event>", all off at the start), so
 * many a day at most. queue() only writes a row; the job sends it within a
 * minute, or when the quiet hours are over. The notice in the app goes
 * whether or not there is an SMS (AdNotices). Added by hand (batch 20).
 */
final class AdSmsSender
{
    /** Switches: sms_live, sms_fix (also refused), sms_expiring, sms_receipt; sms_search is for who keeps a search (M80.15, batch 24). */
    public const EVENTS = ['live', 'fix', 'expiring', 'receipt', 'search'];

    /**
     * @param  string  $langKey  words with bn and en, without title: "classifieds.sms.live"
     * @param  array<string, string>  $values
     */
    public static function queue(User $user, string $event, string $langKey, array $values, string $dedupe, ?Ad $ad = null): bool
    {
        if (! in_array($event, self::EVENTS, true) || ! AdSettings::get('sms_'.$event) || ! CodeSms::ready() || BusinessSms::normalizeMobile((string) $user->mobile) === null || $user->status !== 'active') {
            return false;
        }

        $body = trim((string) __($langKey, $values, $user->locale === 'en' ? 'en' : 'bn'));

        return DB::table('ad_sms')->insertOrIgnore([
            'id' => (string) Str::uuid7(), 'user_id' => $user->getKey(), 'ad_id' => $ad?->getKey(), 'event' => $event, 'body' => $body, 'segments' => SmsText::segments($body),
            'dedupe_key' => mb_substr($event.':'.$dedupe, 0, 160), 'scheduled_for' => QuietHours::release(now()), 'created_at' => now(), 'updated_at' => now(),
        ]) === 1;
    }

    /** The job, every minute. @return array{sent: int, failed: int, skipped: int} */
    public static function run(): array
    {
        $done = ['sent' => 0, 'failed' => 0, 'skipped' => 0];
        // Stopped half way: it may have gone out, so it is never sent again.
        AdSms::query()->where('status', 'sending')->where('updated_at', '<', now()->subMinutes(10))->update(['status' => 'failed', 'reason' => 'interrupted']);

        foreach (AdSms::query()->where('status', 'queued')->where(fn ($q) => $q->whereNull('scheduled_for')->orWhere('scheduled_for', '<=', now()))->orderBy('created_at')->orderBy('id')->limit(100)->pluck('id') as $id) {
            if (AdSms::query()->whereKey($id)->where('status', 'queued')->update(['status' => 'sending', 'updated_at' => now()]) !== 1) {
                continue;
            }

            $row = AdSms::query()->findOrFail($id);

            try {
                $result = self::send($row);
            } catch (Throwable $e) {
                Log::warning('ad_sms failed', ['id' => (string) $id, 'error' => $e::class]);
                $result = ['status' => 'failed', 'reason' => 'gateway_error'];
            }

            $row->forceFill($result)->save();
            $done[$result['status']]++;
        }

        return $done;
    }

    public static function today(): int
    {
        return AdSms::query()->where('status', 'sent')->where('sent_at', '>=', QuietHours::dayStart(now()))->count();
    }

    /** @return array<string, mixed> */
    private static function send(AdSms $row): array
    {
        $user = User::query()->find($row->user_id);

        return match (true) {
            $user === null || $user->status !== 'active' || ! CodeSms::ready() => ['status' => 'skipped', 'reason' => 'nobody'],
            self::today() >= (int) AdSettings::get('sms_daily_max') => ['status' => 'skipped', 'reason' => 'daily_limit'],
            default => self::deliver($user, $row->body),
        };
    }

    /** @return array<string, mixed> */
    private static function deliver(User $user, string $body): array
    {
        $result = SmsGateways::current()->send((string) BusinessSms::normalizeMobile((string) $user->mobile), $body, SmsSettings::get('sender_id'));

        return ($result['ok'] ?? false) ? ['status' => 'sent', 'sent_at' => now()] : ['status' => 'failed', 'reason' => mb_substr((string) ($result['error'] ?? 'gateway_failed'), 0, 60)];
    }
}
