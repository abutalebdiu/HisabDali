<?php

namespace App\Modules\Appointments\Controllers;

use App\Modules\Appointments\Support\AppointmentException;
use App\Modules\Operations\Support\OperationException;
use Closure;
use Illuminate\Http\RedirectResponse;

/** Does it, or goes back to the page (and its form) with the words of what was refused. Added by hand (batch 26). */
trait Refuses
{
    /** @param Closure(): RedirectResponse $do */
    private function doing(Closure $do, string $back): RedirectResponse
    {
        try {
            return $do();
        } catch (AppointmentException|OperationException $e) {
            [$field, $words] = $e instanceof AppointmentException ? [$e->field, $e->userMessage()] : ['visit', $e->text()];

            return redirect()->to($back)->withInput()->withErrors([$field => $words]);
        }
    }
}
