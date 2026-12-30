<?php

namespace App\Modules\Notifications\Support;

use App\Models\Business;
use App\Models\User;
use App\Modules\AccountSecurity\Models\UserDevice;
use App\Modules\ModuleRegistry\Support\BusinessModules;
use App\Modules\Notifications\Models\Notification;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * M22.02 The one sender of every in-app and push notification (the SRS's
 * Notifier, FR-M22.02-01). Added by hand. Other modules call it like this
 * (keep the signature; callers check class_exists first):
 *
 *     Notify::send($business, null, 'stock.shortage', ['item' => 'ইউরিয়া', 'qty' => '২ বস্তা', '_dedupe' => $itemId], route('panel.stock.index', absolute: false));
 *     Notify::send(null, [$user->id], 'security.notice', ['title' => 'নিরাপত্তা', 'body' => 'আপনার পাসওয়ার্ড বদলানো হয়েছে']);
 *     Notify::unreadCount($user, null);          // across businesses, for the bell
 *     Notify::markRead($user, $notificationId);
 *
 * send() — one event (a type = template key, see NotifySettings 'types'):
 *  1. finds the people (Audience): business members holding the type's
 *     permission, else the owner; or the named users who are still members;
 *     nothing when the type's module is off for the business;
 *  2. renders each person's text in their language (Render: the active
 *     in_app template, else $data title/body);
 *  3. writes one in_app row per person (status sent) and, unless they
 *     switched push off for the group (Preferences), one push row: queued,
 *     queued with scheduled_for = end of quiet hours (BR-M22.02-04), or
 *     skipped by the daily limit with one summary push 30 minutes later
 *     (BR-M22.02-05). Urgent types skip both;
 *  4. dedupe_key "{ntf}:{subject}:{user}:{channel}" is unique, so a second
 *     run of the same event writes nothing (BR-M22.02-03). Give the subject
 *     as $data['_dedupe'] (≤ 80 characters, for example the occurrence ID),
 *     and a different push subject as $data['_push_dedupe'] (for example
 *     "{business}-{date}" for one reminder push per day); without it every
 *     call is a new event; $data['_no_push'] leaves this one out of the push (M22.04);
 *     $data['_pinned'] keeps the in-app row on top until it is opened (M26.08);
 *  5. pushes due now go out after the surrounding transaction commits
 *     (FR-M22.02-02): a rolled-back entry rolls back its rows too and sends
 *     nothing. The rest go with dispatchDue() (every minute, routes/console.php).
 * Returns the number of in-app rows written.
 *
 * STAND-INS (batch 7 report): no queue worker — rows are written in the
 * caller's request and pushes sent after commit; the push service is
 * LogPushGateway until FCM exists; the deep link is a web path (url), not
 * the app's screen key of M31.05.
 */
final class Notify
{
    public const SUMMARY = 'SUMMARY';

    /** @param  array<string, mixed>  $data  template values, plus title/body (fallback text) and the _dedupe keys */
    public static function send(?Business $business, array|string|null $userIds, string $type, array $data = [], ?string $url = null): int
    {
        $entry = NotifySettings::type($type);

        if ($business !== null && ($business->status === 'closed' || ! Audience::moduleOn($business, $entry['module'])
            || BusinessModules::closedBy($business, (string) ($entry['permission'] ?? '')) !== null)) { // batch 49 (M31.03): nor for a page the owner switched off
            return 0;
        }

        $recipients = Audience::resolve($business, $userIds, $entry);
        if ($recipients === []) {
            return 0;
        }

        $subject = self::subject($data['_dedupe'] ?? null) ?? (string) Str::uuid7();
        $pushSubject = self::subject($data['_push_dedupe'] ?? null) ?? $subject;
        $ntf = $entry['ntf'] ?? $type;
        $payload = json_encode(array_diff_key($data, array_flip(Render::RESERVED)), JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR) ?: '{}';
        $subjectType = is_string($data['_subject_type'] ?? null) ? Str::limit($data['_subject_type'], 60, '') : null;
        $subjectId = is_string($data['_subject_id'] ?? null) && Str::isUuid($data['_subject_id']) ? $data['_subject_id'] : null;
        $url = $url !== null ? Str::limit($url, 500, '') : null;

        $users = User::query()->whereIn('id', array_keys($recipients))->get(['id', 'locale'])->keyBy(fn (User $u) => (string) $u->getKey());
        $written = 0;
        $dueNow = [];

        foreach (array_chunk(array_keys($recipients), max(1, (int) NotifySettings::get('fanout_chunk')), true) as $chunk) {
            foreach ($chunk as $userId) {
                $user = $users->get($userId);
                if ($user === null) {
                    continue;
                }

                $locale = in_array($user->locale, ['bn', 'en'], true) ? $user->locale : 'bn';
                $rowBusiness = $recipients[$userId];
                $text = Render::inApp($type, $locale, $data);

                if ($text === null) {
                    Log::warning('notifications.no_text', ['type' => $type, 'locale' => $locale]);

                    continue;
                }

                $now = now();
                $base = [
                    'business_id' => $rowBusiness, 'user_id' => $userId, 'ntf_id' => $entry['ntf'], 'type' => Str::limit($type, 80, ''),
                    'group_key' => $entry['group'], 'urgent' => $entry['urgent'], 'payload' => $payload, 'url' => $url,
                    'subject_type' => $subjectType, 'subject_id' => $subjectId, 'attempts' => 0, 'created_at' => $now, 'updated_at' => $now,
                ];

                $written += DB::table('notifications')->insertOrIgnore($base + [
                    'id' => (string) Str::uuid7(), 'channel' => Notification::IN_APP, 'title' => $text['title'], 'body' => $text['body'],
                    'status' => Notification::SENT, 'sent_at' => $now, 'dedupe_key' => self::key($ntf, $subject, $userId, Notification::IN_APP),
                    'pinned' => (bool) ($data['_pinned'] ?? false),
                ]);

                if (! $entry['push'] || ($data['_no_push'] ?? false) || ! Preferences::pushOn($userId, $rowBusiness, $entry['group'])) {
                    continue;
                }

                // One push per (user, push subject): a reminder for a second occurrence on the same day adds no push.
                $pushKey = self::key($ntf, $pushSubject, $userId, Notification::PUSH);
                if (Notification::query()->where('dedupe_key', $pushKey)->exists()) {
                    continue;
                }

                $pushText = Render::push($type, $entry['group'], $entry['push_template'], $locale, $data);
                if ($pushText === null) {
                    continue;
                }

                [$status, $scheduled, $reason] = self::pushPlan($userId, $entry['urgent'], $now, $locale);
                $pushId = (string) Str::uuid7();

                $inserted = DB::table('notifications')->insertOrIgnore($base + [
                    'id' => $pushId, 'channel' => Notification::PUSH, 'title' => null, 'body' => $pushText,
                    'status' => $status, 'scheduled_for' => $scheduled, 'failure_reason' => $reason,
                    'dedupe_key' => $pushKey,
                ]);

                if ($inserted > 0 && $status === Notification::QUEUED && $scheduled === null) {
                    $dueNow[] = $pushId;
                }
            }
        }

        if ($dueNow !== []) {
            DB::afterCommit(fn () => self::dispatchDue($dueNow));
        }

        return $written;
    }

    /** In-app items not read yet: across the person's businesses (null) or for one. */
    public static function unreadCount(User $u, ?Business $b = null): int
    {
        return Notification::query()->visibleTo($u)->unread()
            ->when($b !== null, fn ($q) => $q->where('business_id', $b->getKey()))
            ->count();
    }

    /** Newest unread in-app items for the bell. */
    public static function latestUnread(User $u, ?int $limit = null)
    {
        return Notification::query()->visibleTo($u)->unread()->with('business:id,name')
            ->newestFirst()->limit($limit ?? (int) NotifySettings::get('bell_items'))->get();
    }

    /** The person's pinned items not opened yet, for the banner of the first pages. */
    public static function pinned(User $u)
    {
        return Notification::query()->visibleTo($u)->unread()->where('pinned', true)->orderByDesc('created_at')->limit(3)->get();
    }

    /** Mark one of the person's own in-app items read. False when it is not theirs or was read already. */
    public static function markRead(User $u, Notification|string $notification): bool
    {
        $id = $notification instanceof Notification ? (string) $notification->getKey() : $notification;

        if (! Str::isUuid($id)) {
            return false;
        }

        return Notification::query()->where('id', $id)->where('user_id', $u->getKey())->where('channel', Notification::IN_APP)
            ->whereNull('read_at')->update(['read_at' => now(), 'status' => Notification::READ, 'updated_at' => now()]) > 0;
    }

    /**
     * "সব পড়া হয়েছে ধরুন": the person's in-app items created up to $before
     * (the request time, so one that arrives meanwhile stays unread), for one
     * business or all. A pinned one (a breach notice, M26.08) stays until it is
     * opened itself. Returns how many were marked.
     */
    public static function markAllRead(User $u, Business|string|null $business = null, ?CarbonInterface $before = null): int
    {
        $businessId = $business instanceof Business ? (string) $business->getKey() : $business;

        return Notification::query()->visibleTo($u)->unread()->where('pinned', false)
            ->where('created_at', '<=', $before ?? now())
            ->when($businessId !== null, fn ($q) => $q->where('business_id', $businessId))
            ->update(['read_at' => now(), 'status' => Notification::READ, 'updated_at' => now()]);
    }

    /** The app fetched the full text (GET /me/notifications/{id}): sent → delivered. */
    public static function markDelivered(Notification $notification): void
    {
        if ($notification->channel === Notification::IN_APP && $notification->status === Notification::SENT) {
            $notification->forceFill(['status' => Notification::DELIVERED, 'delivered_at' => now()])->save();
        }
    }

    /**
     * The push job: sends queued pushes that are due (all, or only $ids).
     * Cancels those whose person left the business or whose module was
     * switched off (status flow §6); a summary push gets its count now and
     * is cancelled when nothing was held back. Returns how many were sent.
     *
     * @param  list<string>|null  $ids
     */
    public static function dispatchDue(?array $ids = null, ?CarbonInterface $now = null): int
    {
        $now = CarbonImmutable::instance($now ?? now());
        $sent = 0;

        Notification::query()->pushRows()->where('status', Notification::QUEUED)
            ->where(fn ($q) => $q->whereNull('scheduled_for')->orWhere('scheduled_for', '<=', $now))
            ->when($ids !== null, fn ($q) => $q->whereIn('id', $ids))
            // Ids are UUIDv7, so id order is creation order.
            ->chunkById(200, function ($rows) use ($now, &$sent) {
                foreach ($rows as $row) {
                    $sent += self::sendOne($row, $now) ? 1 : 0;
                }
            });

        return $sent;
    }

    /** Cancel queued pushes of a person in a business (the person left it, or was removed). */
    public static function cancelQueued(string $userId, string $businessId): int
    {
        return Notification::query()->pushRows()->where('status', Notification::QUEUED)
            ->where('user_id', $userId)->where('business_id', $businessId)
            ->update(['status' => Notification::CANCELLED, 'updated_at' => now()]);
    }

    /** FR-M22.02-13: delete rows older than retention_days. Returns the number deleted. */
    public static function purgeOld(?CarbonInterface $now = null): int
    {
        $days = max(1, (int) NotifySettings::get('retention_days'));
        // M26.06 (batch 49): not longer than the class of messages, and never what is on hold.
        $cut = \App\Support\Privacy\Retention::before('messages', CarbonImmutable::instance($now ?? now())->subDays($days), $now);
        $deleted = 0;

        do {
            $ids = \App\Support\Privacy\Retention::free(Notification::query(), 'messages', 'business_id', ['user_id'])->where('created_at', '<', $cut)->limit(1000)->pluck('id');
            $deleted += $ids->isEmpty() ? 0 : Notification::query()->whereIn('id', $ids)->delete();
        } while ($ids->count() === 1000);

        Log::info('notifications.purge', ['deleted' => $deleted]);

        return $deleted;
    }

    /** The push gateway: a bound one (FCM, a test fake), else the log stand-in. */
    public static function gateway(): PushGateway
    {
        return app()->bound(PushGateway::class) ? app(PushGateway::class) : new LogPushGateway;
    }

    /**
     * Status, scheduled_for and reason of a new push row (BR-M22.02-04, -05).
     *
     * @return array{0: string, 1: ?CarbonImmutable, 2: ?string}
     */
    private static function pushPlan(string $userId, bool $urgent, CarbonInterface $now, string $locale): array
    {
        if ($urgent) {
            return [Notification::QUEUED, null, null];
        }

        $dayStart = QuietHours::dayStart($now);
        $limit = max(0, (int) NotifySettings::get('daily_push_limit'));
        $used = Notification::query()->pushRows()->where('user_id', $userId)->where('urgent', false)
            ->where('created_at', '>=', $dayStart)
            ->whereIn('status', [Notification::QUEUED, Notification::SENT, Notification::DELIVERED, Notification::FAILED])
            ->where(fn ($q) => $q->whereNull('ntf_id')->orWhere('ntf_id', '!=', self::SUMMARY))
            ->count();

        if ($used >= $limit) {
            self::ensureSummary($userId, $now, $locale);

            return [Notification::SKIPPED, null, 'daily_limit'];
        }

        return [Notification::QUEUED, QuietHours::release($now), null];
    }

    /** One summary push per person and Dhaka day, 30 minutes after the first held-back event. */
    private static function ensureSummary(string $userId, CarbonInterface $now, string $locale): void
    {
        $day = CarbonImmutable::instance($now)->setTimezone((string) NotifySettings::get('timezone'))->toDateString();
        $at = CarbonImmutable::instance($now)->addMinutes((int) NotifySettings::get('summary_delay_minutes'));

        DB::table('notifications')->insertOrIgnore([
            'id' => (string) Str::uuid7(), 'business_id' => null, 'user_id' => $userId, 'ntf_id' => self::SUMMARY,
            'type' => 'push.more_today', 'group_key' => 'system', 'channel' => Notification::PUSH, 'urgent' => false,
            'title' => null, 'body' => Render::summary(1, $locale), 'payload' => '{}', 'url' => null,
            'status' => Notification::QUEUED, 'scheduled_for' => QuietHours::release($at) ?? $at,
            'dedupe_key' => self::key(self::SUMMARY, $day, $userId, Notification::PUSH), 'attempts' => 0,
            'created_at' => $now, 'updated_at' => $now,
        ]);
    }

    private static function sendOne(Notification $row, CarbonImmutable $now): bool
    {
        if ($row->business_id !== null && ! self::stillWanted($row)) {
            $row->forceFill(['status' => Notification::CANCELLED])->save();

            return false;
        }

        if ($row->ntf_id === self::SUMMARY) {
            $n = Notification::query()->pushRows()->where('user_id', $row->user_id)->where('status', Notification::SKIPPED)
                ->where('created_at', '>=', QuietHours::dayStart($row->created_at))
                ->where('created_at', '<', QuietHours::dayStart($row->created_at)->addDay())->count();
            if ($n === 0) {
                $row->forceFill(['status' => Notification::CANCELLED])->save();

                return false;
            }
            $locale = User::query()->whereKey($row->user_id)->value('locale') === 'en' ? 'en' : 'bn';
            $row->body = Render::summary($n, $locale);
        }

        $devices = UserDevice::query()->active()->where('user_id', $row->user_id)->whereNotNull('push_token')->get();

        if ($devices->isEmpty()) {
            $row->forceFill(['status' => Notification::FAILED, 'failure_reason' => 'no_device', 'attempts' => $row->attempts + 1])->save();

            return false;
        }

        $payload = ['nid' => (string) $row->getKey(), 'b' => $row->business_id ? (string) $row->business_id : null, 'route' => $row->url, 'text' => (string) $row->body];
        $ttl = max(60, (int) NotifySettings::get('push_ttl_hours') * 3600);
        $gateway = self::gateway();
        $refs = [];
        $invalid = 0;

        foreach ($devices as $device) {
            $result = $gateway->send($device, $payload, $ttl, (bool) $row->urgent);
            if ($result['ok'] ?? false) {
                $refs[] = (string) ($result['ref'] ?? '');
            } elseif (($result['error'] ?? null) === 'invalid_token') {
                // FR-M22.02-08: the token is cleared; the app sends a new one.
                $device->forceFill(['push_token' => null])->save();
                $invalid++;
            }
        }

        if ($refs !== []) {
            $row->forceFill(['status' => Notification::SENT, 'sent_at' => $now, 'provider_ref' => Str::limit(implode(',', $refs), 120, ''), 'attempts' => $row->attempts + 1])->save();

            return true;
        }

        $attempts = $row->attempts + 1;
        $retries = array_values((array) NotifySettings::get('push_retry_minutes'));

        if ($invalid === $devices->count() || $attempts > count($retries)) {
            $row->forceFill(['status' => Notification::FAILED, 'failure_reason' => $invalid === $devices->count() ? 'invalid_token' : 'provider_error', 'attempts' => $attempts])->save();
        } else {
            $row->forceFill(['attempts' => $attempts, 'scheduled_for' => $now->addMinutes((int) $retries[$attempts - 1])])->save();
        }

        return false;
    }

    /** Still a member, and the type's module still on (status flow: queued → cancelled). */
    private static function stillWanted(Notification $row): bool
    {
        if (! Audience::isMember((string) $row->user_id, (string) $row->business_id)) {
            return false;
        }

        $business = Business::query()->find($row->business_id);

        return $business !== null && $business->status !== 'closed' && Audience::moduleOn($business, NotifySettings::type($row->type)['module']);
    }

    private static function subject(mixed $value): ?string
    {
        return is_scalar($value) && (string) $value !== '' ? Str::limit((string) $value, 80, '') : null;
    }

    private static function key(string $ntf, string $subject, string $userId, string $channel): string
    {
        return Str::limit($ntf, 80, '').':'.$subject.':'.$userId.':'.$channel;
    }
}
