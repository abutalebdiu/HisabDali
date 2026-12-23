<?php

namespace App\Modules\LaundryWork\Support;

use App\Models\Business;
use App\Modules\LaundryOrders\Models\LaundryPiece;
use App\Modules\LaundryPrices\Support\LaundrySettings;

/**
 * M43.03 The steps clothes go through in this laundry, in its own order
 * (setting work_steps), and which one comes next. A piece at the step "wash"
 * is being washed; behind the last step it is done. Added by hand (batch 27).
 */
final class WorkSteps
{
    /** Every step there is; a laundry uses the ones it wants. */
    public const ALL = ['marks', 'wash', 'dry', 'iron', 'pack'];

    /** The last press of all: the clothes can be handed out. */
    public const READY = 'ready';

    /** @return list<string> */
    public static function of(Business $business): array
    {
        $own = array_values(array_unique(array_intersect((array) (LaundrySettings::of($business)['work_steps'] ?? []), self::ALL)));

        return $own === [] ? ['wash', 'iron', 'pack'] : $own;
    }

    /**
     * How far a piece is: 0 = taken in, 1 = at the first step, one more than the steps = done. Null where there is nothing
     * to do any more (handed over, not found, spoilt).
     *
     * @param  list<string>  $steps  self::of()
     */
    public static function rank(LaundryPiece $piece, array $steps): ?int
    {
        if (in_array($piece->state, [LaundryPiece::GIVEN, LaundryPiece::MISSING, LaundryPiece::DAMAGED], true)) {
            return null;
        }

        if ($piece->state === LaundryPiece::DONE) {
            return count($steps) + 1;
        }

        if ($piece->state === LaundryPiece::IN || $piece->step === null) {
            return 0;
        }

        $at = array_search($piece->step, $steps, true);

        if ($at !== false) {
            return $at + 1;
        }

        // A step the laundry does not use any more: it stands behind the ones that come before it in the full list.
        $before = array_slice(self::ALL, 0, (int) array_search($piece->step, self::ALL, true));

        return count(array_intersect($steps, $before));
    }

    /** @param list<string> $steps where a press takes a piece that is so far: a step, or "ready" */
    public static function after(int $rank, array $steps): string
    {
        return $steps[$rank] ?? self::READY;
    }

    /**
     * The next press for a whole order: one step on from the piece that is furthest back. Null: nothing to do.
     *
     * @param  iterable<LaundryPiece>  $pieces
     * @param  list<string>  $steps
     */
    public static function next(iterable $pieces, array $steps): ?string
    {
        $ranks = [];

        foreach ($pieces as $piece) {
            $rank = self::rank($piece, $steps);
            $rank !== null && $ranks[] = $rank;
        }

        return $ranks === [] || min($ranks) > count($steps) ? null : self::after(min($ranks), $steps);
    }

    /** "ধোয়া" */
    public static function label(string $step): string
    {
        return (string) __('laundry_work.steps.'.$step);
    }

    /** Where a piece is, in words: "ধোয়া চলছে", "তৈরি", "পাওয়া যাচ্ছে না". */
    public static function where(LaundryPiece $piece): string
    {
        return $piece->state === LaundryPiece::WORKING && $piece->step !== null
            ? (string) __('laundry_work.at.'.$piece->step) : (string) __('laundry_work.pieces.'.$piece->state);
    }
}
