<?php

namespace App\Modules\Meetings\Support;

use App\Models\Business;
use App\Modules\Meetings\Models\Meeting;
use App\Support\Display;
use Carbon\CarbonImmutable;

/** M49.06 The words that call people to a meeting: for a message or the board, and a short one for SMS. Added by hand (batch 31). */
final class CallText
{
    public static function notice(Business $business, Meeting $meeting): string
    {
        $w = fn (string $key, array $values = []) => (string) __('meetings.notice.'.$key, $values);
        $points = $meeting->points->map(fn ($p, int $i) => Display::number($i + 1).'. '.$p->title)->all();

        return implode("\n", array_filter([
            $w('title').': '.$meeting->label(), $business->name, '',
            $w('day', ['day' => self::day($meeting)]),
            $meeting->hour === null ? null : $w('hour', ['hour' => $meeting->hourLabel()]),
            filled($meeting->place) ? $w('place', ['place' => $meeting->place]) : null,
            ...($points === [] ? [] : ['', $w('agenda'), ...$points]),
            ...(filled($meeting->notes) ? ['', (string) $meeting->notes] : []),
            '', $w('please'),
        ], fn (?string $line) => $line !== null));
    }

    /** "বুধবার, ৩০-১২-২০২৬". */
    public static function day(Meeting $meeting): string
    {
        return __('meetings.week.'.CarbonImmutable::parse($meeting->day->toDateString())->dayOfWeek).', '.Display::date($meeting->day);
    }

    /** In the language of the papers of the business. */
    public static function sms(Business $business, Meeting $meeting): string
    {
        $was = app()->getLocale();
        app()->setLocale($business->setting('document_language') === 'en' ? 'en' : 'bn');

        try {
            return (string) __('meetings.sms.text', ['business' => mb_substr((string) $business->name, 0, 25), 'kind' => mb_substr($meeting->kindLabel(), 0, 30), 'when' => $meeting->whenLabel(), 'place' => filled($meeting->place) ? ', '.mb_substr((string) $meeting->place, 0, 40) : '']);
        } finally {
            app()->setLocale($was);
        }
    }
}
