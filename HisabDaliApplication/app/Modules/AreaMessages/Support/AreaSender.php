<?php

namespace App\Modules\AreaMessages\Support;

use App\Models\User;
use App\Modules\AreaMessages\Models\AreaMessage;
use App\Modules\Notifications\Support\Notify;
use App\Modules\Notifications\Support\QuietHours;
use App\Modules\Sms\Support\BusinessSms;
use App\Modules\Sms\Support\SmsGateways;
use App\Modules\Sms\Support\SmsSettings;
use App\Modules\Sms\Support\SmsText;
use App\Modules\Templates\Models\NotificationTemplate;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * M22.05 Sends in waves, one a minute (like BreachNotices, M26.08):
 *
 *  1. an approved message whose time has come gets its list of people, each
 *     once (the key of the table), and begins;
 *  2. a wave tells so many people in the app (Notify, which writes one
 *     notice for a person and message even if a wave ran twice);
 *  3. then the SMS: straight to HisabDali's own gateway, never a business's
 *     balance, not in the quiet hours unless an important one says so, and
 *     no more than the daily limit; the rest wait. A row is taken before
 *     its SMS goes, and one that was interrupted is never sent again;
 *  4. with nobody left it is done.
 *
 * The state is read again before every person, so a stop works at once.
 * Added by hand (batch 18).
 */
final class AreaSender
{
    /** @return array{begun: int, told: int, sms: int, done: int} */
    public static function run(): array
    {
        $done = ['begun' => 0, 'told' => 0, 'sms' => 0, 'done' => 0];

        foreach (AreaMessage::query()->where('state', AreaMessage::APPROVED)->where(fn ($q) => $q->whereNull('send_at')->orWhere('send_at', '<=', now()))->orderBy('approved_at')->get() as $message) {
            $done['begun'] += self::begin($message) ? 1 : 0;
        }

        $stuck = now()->subMinutes((int) AreaSettings::get('stuck_minutes'));
        // Telling somebody twice in the app is not possible, an SMS twice would be.
        DB::table('area_message_people')->where('state', 'taken')->where('taken_at', '<', $stuck)->update(['state' => 'waiting']);
        DB::table('area_message_people')->where('sms_state', 'taken')->where('taken_at', '<', $stuck)->update(['sms_state' => 'failed', 'error' => 'interrupted']);

        $left = (int) AreaSettings::get('batch');
        $running = AreaMessage::query()->where('state', AreaMessage::SENDING)->orderByRaw("case when kind = 'important' then 0 else 1 end")->orderBy('started_at')->orderBy('id')->get();

        foreach ($running as $message) {
            $told = self::wave($message, $left);
            $done['told'] += $told;
            $left -= $told;
        }

        $smsLeft = min((int) AreaSettings::get('sms_batch'), self::smsLeftToday());

        foreach ($running as $message) {
            $sms = self::smsWave($message, $smsLeft);
            $done['sms'] += $sms;
            $smsLeft -= $sms;
            $done['done'] += self::finish($message) ? 1 : 0;
        }

        return $done;
    }

    /** SMS of these messages that may still go today (Dhaka). */
    public static function smsLeftToday(): int
    {
        return max(0, (int) AreaSettings::get('sms_per_day') - DB::table('area_message_people')->whereIn('sms_state', ['sent', 'taken'])->where('sms_at', '>=', QuietHours::dayStart(now()))->count());
    }

    /** Reached, read, not told, and the SMS. @return array<string, int> */
    public static function figures(AreaMessage $message): array
    {
        if ($message->figures !== null) {
            return $message->figures;
        }

        $row = DB::table('area_message_people')->where('area_message_id', $message->getKey())->selectRaw("count(*) as people,
            sum(case when state = 'sent' then 1 else 0 end) as reached, sum(case when state in ('waiting', 'taken') then 1 else 0 end) as waiting, sum(case when state = 'skipped' then 1 else 0 end) as skipped,
            sum(case when state = 'failed' then 1 else 0 end) as failed, sum(case when sms_state = 'sent' then 1 else 0 end) as sms, sum(case when sms_state = 'failed' then 1 else 0 end) as sms_failed,
            sum(case when sms_state in ('waiting', 'taken') then 1 else 0 end) as sms_waiting, sum(case when sms_state = 'sent' then sms_parts else 0 end) as sms_parts")->first();
        $read = DB::table('notifications')->where('subject_type', 'area_message')->where('subject_id', $message->getKey())->where('channel', 'in_app')->whereNotNull('read_at')->count();

        return array_map(intval(...), (array) $row) + ['read' => $read];
    }

    /** Daily: the list of who got an old message goes, its sums stay. */
    public static function purge(): int
    {
        $cut = \App\Support\Privacy\Retention::before('messages', CarbonImmutable::now('Asia/Dhaka')->startOfDay()->subMonths(max(1, (int) AreaSettings::get('keep_months'))))->utc();
        $n = 0;

        foreach (AreaMessage::query()->whereIn('state', [AreaMessage::DONE, AreaMessage::CANCELLED])->whereNull('figures')->where('finished_at', '<', $cut)->limit(100)->get() as $message) {
            DB::transaction(function () use ($message) {
                $message->forceFill(['figures' => self::figures($message)])->save();
                \App\Support\Privacy\Retention::free(DB::table('area_message_people'), 'messages', people: ['user_id'])->where('area_message_id', $message->getKey())->delete();
            });
            $n++;
        }

        // M26.06 (batch 49): those that were on hold when the list of their message went.
        \App\Support\Privacy\Retention::free(DB::table('area_message_people'), 'messages', people: ['user_id'])
            ->whereIn('area_message_id', AreaMessage::query()->whereNotNull('figures')->where('finished_at', '<', $cut)->select('id'))->delete();

        return $n;
    }

    private static function begin(AreaMessage $message): bool
    {
        return DB::transaction(function () use ($message) {
            $row = AreaMessage::query()->lockForUpdate()->find($message->getKey());

            if ($row === null || $row->state !== AreaMessage::APPROVED) {
                return false;
            }

            // The SMS switch may have been turned off since the approval.
            $sms = $row->by_sms && AreaSettings::smsOn($row->kind);
            DB::table('area_message_people')->insertUsing(['area_message_id', 'user_id'], AreaAudience::query($row)->toBase()->select([])->selectRaw('?::uuid, users.id', [$row->getKey()]));

            if ($sms) {
                DB::table('area_message_people')->where('area_message_id', $row->getKey())->whereIn('user_id', AreaAudience::bySms($row, User::query())->select('users.id'))->update(['sms_state' => 'waiting']);
            }

            $row->forceFill(['state' => AreaMessage::SENDING, 'started_at' => now()])->save();
            AreaMessages::note($row, 'started', actorType: 'system');

            return true;
        });
    }

    private static function wave(AreaMessage $message, int $limit): int
    {
        $n = 0;

        foreach (DB::table('area_message_people')->where('area_message_id', $message->getKey())->where('state', 'waiting')->orderBy('user_id')->limit(max(0, $limit))->pluck('user_id') as $userId) {
            if (! self::running($message)) {
                break;
            }

            if (self::person($message, $userId)->where('state', 'waiting')->update(['state' => 'taken', 'taken_at' => now(), 'tries' => DB::raw('tries + 1')]) !== 1) {
                continue;
            }

            try {
                self::person($message, $userId)->update(self::tell($message, (string) $userId));
            } catch (Throwable $e) {
                Log::warning('area_messages.tell failed', ['message' => (string) $message->getKey(), 'error' => $e->getMessage()]);
                $tries = (int) self::person($message, $userId)->value('tries');
                self::person($message, $userId)->update(['state' => $tries >= (int) AreaSettings::get('tries') ? 'failed' : 'waiting', 'error' => mb_substr(class_basename($e), 0, 60)]);
            }

            $n++;
        }

        return $n;
    }

    /** @return array<string, mixed> */
    private static function tell(AreaMessage $message, string $userId): array
    {
        // They stopped news, or their account ended, since the list was made.
        $user = ($message->isNews() ? AreaAudience::wantNews(User::query()) : User::query())->where('users.status', 'active')->find($userId);

        if ($user === null) {
            return ['state' => 'skipped', 'error' => 'gone', 'sms_state' => DB::raw("case when sms_state = 'waiting' then 'skipped' else sms_state end")];
        }

        // Render::fill reads {word} as a placeholder; typed braces must not become one.
        $text = fn (string $field) => ['bn' => strtr($message->text($field, 'bn'), '{}', '()'), 'en' => strtr($message->text($field, 'en'), '{}', '()')];
        $type = 'area.'.$message->kind;
        Notify::send(null, [$userId], $type, [
            'title' => $text('title'), 'body' => $text('body'), '_dedupe' => (string) $message->getKey(), '_subject_type' => 'area_message', '_subject_id' => (string) $message->getKey(),
            // The words on the lock screen are a template; without it (db:seed was not run) there is no push, never a wrong one.
            '_no_push' => ! NotificationTemplate::query()->where('key', $type)->where('channel', 'push')->where('status', NotificationTemplate::ACTIVE)->exists(),
        ], $message->link);

        return ['state' => 'sent', 'told_at' => now()];
    }

    private static function smsWave(AreaMessage $message, int $limit): int
    {
        if ($limit <= 0 || ! $message->by_sms || (QuietHours::release(now()) !== null && ! ($message->kind === AreaMessage::IMPORTANT && $message->at_night))) {
            return 0;
        }

        if (! AreaSettings::smsOn($message->kind)) {
            DB::table('area_message_people')->where('area_message_id', $message->getKey())->where('sms_state', 'waiting')->update(['sms_state' => 'skipped', 'error' => 'sms_off']);

            return 0;
        }

        $n = 0;

        foreach (DB::table('area_message_people')->where('area_message_id', $message->getKey())->where('state', 'sent')->where('sms_state', 'waiting')->orderBy('user_id')->limit($limit)->pluck('user_id') as $userId) {
            if (! self::running($message)) {
                break;
            }

            // Asked again: they may have taken back their word or changed their number.
            $user = AreaAudience::bySms($message, $message->isNews() ? AreaAudience::wantNews(User::query()) : User::query())->where('users.status', 'active')->find($userId);
            $number = BusinessSms::normalizeMobile($user?->mobile);

            if ($number === null) {
                self::person($message, $userId)->update(['sms_state' => 'skipped']);

                continue;
            }

            $body = $message->text('sms', $user->locale === 'en' ? 'en' : 'bn');

            if (self::person($message, $userId)->where('sms_state', 'waiting')->update(['sms_state' => 'taken', 'taken_at' => now(), 'sms_at' => now(), 'sms_parts' => SmsText::segments($body)]) !== 1) {
                continue;
            }

            try {
                $result = SmsGateways::current()->send($number, $body, SmsSettings::get('sender_id'));
            } catch (Throwable $e) {
                Log::warning('area_messages.sms failed', ['message' => (string) $message->getKey(), 'error' => $e->getMessage()]);
                $result = ['ok' => false, 'error' => 'gateway_error'];
            }

            self::person($message, $userId)->update(($result['ok'] ?? false) ? ['sms_state' => 'sent'] : ['sms_state' => 'failed', 'error' => mb_substr((string) ($result['error'] ?? 'gateway_failed'), 0, 60)]);
            $n++;
        }

        return $n;
    }

    private static function finish(AreaMessage $message): bool
    {
        return DB::transaction(function () use ($message) {
            $row = AreaMessage::query()->lockForUpdate()->find($message->getKey());

            if ($row?->state !== AreaMessage::SENDING || DB::table('area_message_people')->where('area_message_id', $row->getKey())
                ->where(fn ($q) => $q->whereIn('state', ['waiting', 'taken'])->orWhereIn('sms_state', ['waiting', 'taken']))->exists()) {
                return false;
            }

            $row->forceFill(['state' => AreaMessage::DONE, 'finished_at' => now()])->save();
            AreaMessages::note($row, 'finished', actorType: 'system');

            return true;
        });
    }

    private static function running(AreaMessage $message): bool
    {
        return AreaMessage::query()->whereKey($message->getKey())->value('state') === AreaMessage::SENDING;
    }

    private static function person(AreaMessage $message, string $userId): \Illuminate\Database\Query\Builder
    {
        return DB::table('area_message_people')->where('area_message_id', $message->getKey())->where('user_id', $userId);
    }
}
