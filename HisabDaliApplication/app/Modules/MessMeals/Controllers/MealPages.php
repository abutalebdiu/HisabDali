<?php

namespace App\Modules\MessMeals\Controllers;

use App\Models\Business;
use App\Modules\Mess\Support\Mess;
use App\Modules\Mess\Support\MessException;
use App\Support\Access\CurrentBusiness;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** M54 What the pages of meals and turns share: the mess, the day or month of the address, and a refusal in words at its box. Added by hand (batch 33). */
trait MealPages
{
    private static function mess(): Business
    {
        $business = CurrentBusiness::get();
        assert($business instanceof Business);

        return $business;
    }

    /** @param Closure(): RedirectResponse $do */
    private function trying(Closure $do): RedirectResponse
    {
        try {
            return $do();
        } catch (MessException $e) {
            return back()->withInput()->withErrors([$e->field => $e->getMessage()])->with('error', $e->getMessage());
        }
    }

    /** YYYY-MM-DD of the address, never after today; today when it is none. */
    private static function dayOf(Request $request, string $key = 'day'): string
    {
        $said = $request->query($key);

        return is_string($said) && preg_match('/^20\d\d-\d\d-\d\d$/', $said) === 1 && checkdate((int) substr($said, 5, 2), (int) substr($said, 8, 2), (int) substr($said, 0, 4)) && $said <= Mess::today() ? $said : Mess::today();
    }

    /** YYYY-MM of the address, at most some months after this one. */
    private static function monthOf(Request $request, int $ahead = 0): string
    {
        $said = is_string($request->query('month')) ? $request->query('month') : '';

        return preg_match('/^20\d\d-(0[1-9]|1[0-2])$/', $said) === 1 && $said <= CarbonImmutable::parse(Mess::thisMonth().'-01')->addMonths($ahead)->format('Y-m') ? $said : Mess::thisMonth();
    }

    /** @return array{before: string, after: ?string} the months beside one, null when there is none to look at yet */
    private static function around(string $month, int $ahead = 0): array
    {
        $at = CarbonImmutable::parse($month.'-01');
        $after = $at->addMonth()->format('Y-m');

        return ['before' => $at->subMonth()->format('Y-m'), 'after' => $after <= CarbonImmutable::parse(Mess::thisMonth().'-01')->addMonths($ahead)->format('Y-m') ? $after : null];
    }
}
