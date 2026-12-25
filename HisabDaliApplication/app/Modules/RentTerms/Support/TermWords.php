<?php

namespace App\Modules\RentTerms\Support;

use App\Modules\CoopSavings\Support\SheetList;
use App\Modules\MessMeals\Support\MealWords;
use App\Modules\RentTerms\Models\RentAgreement;
use App\Support\Display;

/** M55.02 What was agreed, in plain words, for the page and the paper. Added by hand (batch 34). */
final class TermWords
{
    /** "ডিসেম্বর ২০২৬" */
    public static function month(string $month): string
    {
        return MealWords::month($month);
    }

    /** "৳৯,০০০" */
    public static function sum(int $paisa): string
    {
        return SheetList::sum($paisa);
    }

    /** "১ জানুয়ারি ২০২৬ থেকে ৩১ ডিসেম্বর ২০২৬" in the days of the page. */
    public static function term(RentAgreement $a): string
    {
        return $a->ends_on === null ? (string) __('rent_agreements.term.open', ['from' => Display::date($a->starts_on)]) : (string) __('rent_agreements.term.days', ['from' => Display::date($a->starts_on), 'until' => Display::date($a->ends_on)]);
    }

    /** "প্রতি ১২ মাসে ১০%"; '' when none was agreed. */
    public static function rise(RentAgreement $a): string
    {
        $c = $a->content();

        return $c['rise_kind'] === null ? '' : (string) __('rent_agreements.rise.words', ['n' => Display::number($c['rise_every']), 'by' => $c['rise_kind'] === 'percent' ? Display::number(rtrim(rtrim(number_format((float) $c['rise'], 2, '.', ''), '0'), '.')).'%' : self::sum((int) $c['rise'])]);
    }

    /** One line about the last day of the term; '' while it is far away or there is none. */
    public static function ending(RentAgreement $a): string
    {
        if (! Agreements::isEnding($a)) {
            return '';
        }

        $left = Agreements::daysLeft($a);

        return (string) __('rent_agreements.ending.'.($left < 0 ? 'over' : ($left === 0 ? 'today' : 'left')), ['n' => Display::number($left), 'date' => Display::date($a->ends_on)]);
    }

    /** @return array<string, string> field => value, only what was agreed */
    public static function facts(RentAgreement $a, int $rent): array
    {
        $c = $a->content();
        $sum = fn (?int $p) => $p === null || $p === 0 ? '' : self::sum($p);

        return array_filter([
            'term' => self::term($a), 'rent' => self::sum($rent), 'due_day' => $c['due_day'] === null ? '' : (string) __('rent_agreements.due_day_n', ['n' => Display::number($c['due_day'])]), 'advance' => $sum($c['advance']), 'set_off' => $sum($c['set_off']),
            'rise' => self::rise($a), 'notice' => $c['notice'] === null ? '' : (string) __('rent_agreements.months_n', ['n' => Display::number($c['notice'])]), 'pays' => (string) $c['pays'], 'words' => (string) $c['words'],
        ], fn (string $v) => $v !== '');
    }
}
