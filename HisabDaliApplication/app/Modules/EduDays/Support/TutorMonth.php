<?php

namespace App\Modules\EduDays\Support;

use App\Models\Business;
use App\Modules\EduBatches\Models\EduBatch;
use App\Modules\EduMessages\Support\GuardianSms;
use App\Modules\EduStudents\Support\Houses;
use App\Modules\FlatCharges\Support\Rates;
use App\Support\Display;
use Carbon\CarbonImmutable;

/** M75.03 One place of a tutor in a month: day by day, how many, and the few words to copy for the guardian, with days and numbers only. Reads only. Added by hand (batch 44). */
final class TutorMonth
{
    /** @return array{days: array<string, \Illuminate\Support\Collection<int, object>>, count: array{planned: int, held: int, missed: int, extra: int, open: int}, text: string} */
    public static function of(Business $b, EduBatch $place, string $month): array
    {
        $days = Sessions::between($b, Houses::TUTOR, ...[...Sessions::span($month), $place]);

        return ['days' => $days, 'count' => Sessions::count(collect($days)->flatten(1)), 'text' => self::text($b, $days, $month)];
    }

    /** "জানুয়ারি ২০২৭: মোট ৮ দিন পড়ানো হয়েছে (২, ৪, ৬ ... তারিখ)": no name of the child, no place. @param array<string, \Illuminate\Support\Collection<int, object>> $days */
    private static function text(Business $b, array $days, string $month): string
    {
        $all = collect($days)->flatten(1)->filter(fn (object $l) => $l->session !== null);
        $list = fn ($rows) => $rows->map(fn (object $l) => Display::number(CarbonImmutable::parse($l->day)->day))->unique()->implode(', ');
        [$held, $missed] = [$all->filter(fn (object $l) => $l->session->isHeld()), $all->reject(fn (object $l) => $l->session->isHeld())];
        $extra = $held->filter(fn (object $l) => ! $l->planned);

        return GuardianSms::words($b, fn () => implode(' ', array_filter([
            __($held->isEmpty() ? 'edu_days.tutor.text.none' : 'edu_days.tutor.text.held', ['month' => Rates::month($month), 'n' => Display::number($held->unique('day')->count()), 'days' => $list($held)]),
            $extra->isEmpty() ? null : __('edu_days.tutor.text.extra', ['n' => Display::number($extra->unique('day')->count()), 'days' => $list($extra)]),
            $missed->isEmpty() ? null : __('edu_days.tutor.text.missed', ['days' => $list($missed)]),
        ])));
    }
}
