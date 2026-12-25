<?php

namespace App\Modules\MyDays\Support;

use App\Models\Business;
use App\Models\User;
use App\Modules\Reports\Support\ReportAccess;

/** M56.04 Special days for the page of today and the calendar. It only reads. Added by hand (batch 34). */
final class Today
{
    /** @return list<array{day: string, time: ?string, title: string, url: string, late: bool, kind: string}> */
    public static function rows(Business $b, User $u, string $until): array
    {
        if (! ReportAccess::holds($b, $u, 'home.assistant.day.view')) {
            return [];
        }

        return Days::coming($b)->filter(fn (object $d) => $d->next->toDateString() <= $until)->map(fn (object $d) => ['day' => $d->next->toDateString(), 'time' => null, 'title' => self::title($d),
            'url' => route('panel.my_days.show', $d->row), 'late' => false, 'kind' => 'day'])->values()->all();
    }

    /** "জন্মদিন: রহিম (৩০ বছর)". */
    public static function title(object $d): string
    {
        return $d->row->kindLabel().': '.$d->name.($d->turns === null ? '' : ' ('.__('my_days.years', ['n' => \App\Support\Display::number($d->turns)]).')');
    }
}
