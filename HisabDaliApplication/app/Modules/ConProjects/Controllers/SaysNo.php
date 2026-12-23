<?php

namespace App\Modules\ConProjects\Controllers;

use App\Modules\ConProjects\Support\ProjectException;
use App\Modules\Operations\Support\OperationException;
use Closure;
use Illuminate\Http\RedirectResponse;

/** M45.01 A refusal goes back to the form with its words, at the box it is about and on top. Added by hand (batch 28). */
trait SaysNo
{
    /** @param Closure(): RedirectResponse $do */
    protected function trying(Closure $do, string $bag = 'default'): RedirectResponse
    {
        try {
            return $do();
        } catch (ProjectException $e) {
            return back()->withInput()->withErrors([$e->field => $e->userMessage()], $bag)->with('error', $e->userMessage());
        } catch (OperationException $e) {
            return back()->withInput()->with('error', $e->text());
        }
    }
}
