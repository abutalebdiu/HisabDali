<?php

namespace App\Modules\FatCattle\Controllers;

use App\Modules\DairyCows\Controllers\RefusesDairy;
use App\Modules\FatCattle\Support\FatException;
use Closure;
use Illuminate\Http\RedirectResponse;

/** M59 A refusal goes back to the form, at the field it is about, with the words of its module; those of the engine as on a dairy farm. Added by hand (batch 36). */
trait RefusesFat
{
    use RefusesDairy {
        doing as private doingDairy;
    }

    private function doing(Closure $do): RedirectResponse
    {
        try {
            return $this->doingDairy($do);
        } catch (FatException $e) {
            return back()->withInput(request()->except(['photo', 'photos']))->withErrors([$e->field => $e->userMessage()])->with('error', $e->userMessage());
        }
    }
}
