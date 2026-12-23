<?php

namespace App\Modules\ServiceBoard\Support;

use App\Support\Display;
use Carbon\CarbonInterface;

/** M81.15 How long somebody waits, in words. Added by hand (batch 23). */
final class BoardWords
{
    /** "২ ঘণ্টা ৫ মিনিট", "৩ দিন ৪ ঘণ্টা" */
    public static function span(CarbonInterface $from, CarbonInterface $to): string
    {
        $minutes = (int) floor(abs($from->diffInMinutes($to)));
        $n = fn (string $unit, int $count) => (string) __('service_board.span.'.$unit, ['n' => Display::number($count)]);

        return match (true) {
            $minutes >= 1440 => trim($n('days', intdiv($minutes, 1440)).' '.(intdiv($minutes % 1440, 60) > 0 ? $n('hours', intdiv($minutes % 1440, 60)) : '')),
            $minutes >= 60 => trim($n('hours', intdiv($minutes, 60)).' '.($minutes % 60 > 0 ? $n('minutes', $minutes % 60) : '')),
            default => $n('minutes', $minutes),
        };
    }

    /** For a row of the board: time left to answer, over, or since when it waits. */
    public static function waits(?CarbonInterface $at): string
    {
        return $at === null ? '' : (string) __('service_board.waits.'.($at->isFuture() ? 'left' : 'over'), ['span' => self::span(now(), $at)]);
    }
}
