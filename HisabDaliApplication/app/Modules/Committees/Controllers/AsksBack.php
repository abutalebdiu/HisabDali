<?php

namespace App\Modules\Committees\Controllers;

use App\Modules\CommunityPeople\Support\CommunityException;
use App\Support\Access\Access;
use Closure;
use Illuminate\Http\RedirectResponse;

/** M48.01 A refusal goes back to the form; one that only needs a yes comes with a box to tick. Added by hand (batch 29). */
trait AsksBack
{
    private const ASK = ['mobile_other' => 'same', 'same_name' => 'again', 'end_old' => 'end_old', 'two' => 'two'];

    /** @param Closure(): RedirectResponse $do */
    private function trying(Closure $do): RedirectResponse
    {
        try {
            return $do();
        } catch (CommunityException $e) {
            // Whose number it is, only for whoever may see people in M10.
            $text = $e->reason === 'mobile_other' && ! Access::allows('core.party.party.view') ? (string) __('community_people.errors.mobile_hidden') : $e->userMessage();

            return back()->withInput()->withErrors([$e->field => $text])->with('ask', self::ASK[$e->reason] ?? null)->with('error', in_array($e->field, ['committee', 'day'], true) ? $text : null);
        }
    }
}
