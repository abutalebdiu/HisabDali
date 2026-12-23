<?php

namespace App\Modules\FreeProjects\Controllers;

use App\Modules\FreeProjects\Support\FreeException;
use App\Modules\Operations\Support\OperationException;
use Closure;
use Illuminate\Http\RedirectResponse;

/** M47 A refusal goes back to the form with its words, at the box it is about and on top. Added by hand (batch 29). */
trait SaysNo
{
    /** @param Closure(): RedirectResponse $do */
    protected function trying(Closure $do, string $bag = 'default'): RedirectResponse
    {
        try {
            return $do();
        } catch (FreeException $e) {
            return back()->withInput()->withErrors([$e->field => $e->userMessage()], $bag)->with('error', $e->userMessage());
        } catch (OperationException $e) {
            return back()->withInput()->with('error', $e->text());
        }
    }
}
