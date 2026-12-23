<?php

namespace App\Modules\Appointments\Support;

use App\Models\Business;
use App\Models\Membership;
use App\Modules\Appointments\Models\Appointment;
use App\Modules\Notifications\Support\Audience;
use App\Modules\Notifications\Support\Notify;
use App\Modules\Notifications\Support\NotifySettings;
use App\Modules\SalonServices\Support\Staff;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Throwable;

/**
 * M42.02 One line in the morning, in the app only: a staff member with a
 * login reads how many come to them and when the first one does; the others
 * who may see the appointments read it for the whole salon. No names, and no
 * word on a day without a booking. The job looks every hour of the morning;
 * a day is told once. Added by hand (batch 26).
 */
final class VisitNews
{
    /** @return int businesses told */
    public static function run(): int
    {
        $now = CarbonImmutable::now('Asia/Dhaka');

        if ($now->hour < VisitWords::limit('news_hour') || $now->hour >= VisitWords::limit('news_until')) {
            return 0;
        }

        $told = 0;

        foreach (Appointment::query()->withoutGlobalScope('business')->where('day', $now->toDateString())->where('state', Appointment::PLANNED)->with('lines')->orderBy('starts_at')->get()->groupBy('business_id') as $id => $visits) {
            // One business that fails does not hold up the others.
            try {
                $business = Business::query()->whereNotIn('status', ['suspended', 'closed'])->find($id);
                $told += $business !== null && self::tell($business, $visits) ? 1 : 0;
            } catch (Throwable $e) {
                report($e);
            }
        }

        return $told;
    }

    /** @param Collection<int, Appointment> $visits promised for today, by time */
    private static function tell(Business $business, Collection $visits): bool
    {
        $may = array_keys(Audience::resolve($business, null, NotifySettings::type('salon.day')));
        $subject = $business->getKey().':'.VisitWords::today();
        $url = route('panel.appointments.index', absolute: false);
        $sent = 0;
        $staff = [];

        foreach (Staff::active($business) as $one) {
            $login = Staff::login($one);

            if ($login?->user_id === null || $login->status !== Membership::ACTIVE) {
                continue;
            }

            $staff[] = $user = (string) $login->user_id;
            $first = $visits->flatMap->lines->where('staff_id', $one->getKey())->sortBy('starts_at');

            if ($first->isNotEmpty()) {
                $sent += Notify::send($business, [$user], 'salon.day', self::words('own', $first->pluck('appointment_id')->unique()->count(), $first->first()->starts_at) + ['_dedupe' => $subject], in_array($user, $may, true) ? $url : null);
            }
        }

        $others = array_values(array_diff($may, $staff));

        if ($others !== []) {
            $sent += Notify::send($business, $others, 'salon.day', self::words('all', $visits->count(), $visits->first()->starts_at) + ['_dedupe' => $subject], $url);
        }

        return $sent > 0;
    }

    /** @return array{title: array<string, string>, body: array<string, string>} */
    private static function words(string $kind, int $count, \DateTimeInterface $first): array
    {
        $texts = [];
        $now = app()->getLocale();

        try {
            foreach (['bn', 'en'] as $locale) {
                app()->setLocale($locale);
                $texts['title'][$locale] = (string) __('appointments.news.title');
                $texts['body'][$locale] = (string) __('appointments.news.'.$kind, ['count' => Display::number($count), 'time' => VisitWords::time($first)]);
            }
        } finally {
            app()->setLocale($now);
        }

        return $texts;
    }
}
