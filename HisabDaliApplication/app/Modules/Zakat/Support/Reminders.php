<?php

namespace App\Modules\Zakat\Support;

use App\Models\Business;
use App\Models\User;
use App\Modules\Notifications\Support\Notify;
use App\Modules\Reports\Support\ReportAccess;
use App\Modules\Zakat\Models\ZakatReminder;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * M13.19 A person's own day for zakat, for the own sheet and for a
 * business: the only writer of zakat_reminders. When the day has come that
 * person alone gets one notice, without any figure, and the day moves on by
 * a lunar year; it can be changed at any time. Added by hand (batch 26).
 */
final class Reminders
{
    public static function of(User $user, ?Business $business): ?ZakatReminder
    {
        return ZakatReminder::query()->where('user_id', $user->getKey())->where('business_id', $business?->getKey())->first();
    }

    /** The same day of the next lunar year. */
    public static function next(string $day): string
    {
        return CarbonImmutable::parse($day)->addDays((int) ZakatSettings::get('year_days'))->toDateString();
    }

    /** Set the day, or null to hear nothing. */
    public static function set(User $user, ?Business $business, ?string $day): void
    {
        DB::transaction(function () use ($user, $business, $day) {
            User::query()->whereKey($user->getKey())->lockForUpdate()->first();
            $row = self::of($user, $business);

            if ($day === null) {
                $row?->delete();

                return;
            }

            $row ??= (new ZakatReminder)->forceFill(['user_id' => $user->getKey(), 'business_id' => $business?->getKey()]);
            $row->forceFill(['on_day' => $day])->save();
        });
    }

    /** Once a day. @return int people who were told */
    public static function run(): int
    {
        $today = ZakatSettings::today();
        $told = 0;

        foreach (ZakatReminder::query()->where('on_day', '<=', $today)->orderBy('id')->pluck('id') as $id) {
            try {
                $told += DB::transaction(fn () => self::tell((string) $id, $today)) ? 1 : 0;
            } catch (Throwable $e) {
                Log::warning('zakat.reminder failed', ['reminder' => $id, 'error' => $e->getMessage()]);
            }
        }

        return $told;
    }

    public static function forget(string $userId): void
    {
        ZakatReminder::query()->where('user_id', $userId)->delete();
    }

    private static function tell(string $id, string $today): bool
    {
        $row = ZakatReminder::query()->whereKey($id)->where('on_day', '<=', $today)->lockForUpdate()->first();

        if ($row === null) {
            return false;
        }

        $day = $row->on_day->toDateString();
        $user = User::query()->find($row->user_id);
        $business = $row->business_id === null ? null : Business::query()->find($row->business_id);
        $next = self::next($day);

        while ($next <= $today) {
            $next = self::next($next);
        }

        $row->forceFill(['told_for' => $day, 'on_day' => $next])->save();

        // Somebody who left the business, or may not see its zakat any more, hears nothing.
        if ($user === null || ($row->business_id !== null && ($business === null || ! ReportAccess::holds($business, $user, 'core.ledger.zakat.view')))) {
            return false;
        }

        $words = [];

        foreach (['bn', 'en'] as $locale) {
            $words['title'][$locale] = (string) __('zakat.notice.title', [], $locale);
            $words['body'][$locale] = (string) __($business === null ? 'zakat.notice.own' : 'zakat.notice.business', ['business' => strtr((string) $business?->name, '{}', '()')], $locale);
        }

        return Notify::send($business, [(string) $user->getKey()], 'zakat.due', $words + ['_dedupe' => $row->getKey().'-'.$day], route('panel.zakat.index', absolute: false)) > 0;
    }
}
