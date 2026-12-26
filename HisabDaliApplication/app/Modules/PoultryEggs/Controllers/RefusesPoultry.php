<?php

namespace App\Modules\PoultryEggs\Controllers;

use App\Modules\Livestock\Support\LivestockException;
use App\Modules\LivestockBooks\Support\LivestockBooksException;
use App\Modules\PoultryEggs\Support\PoultryException;
use App\Modules\Vouchers\Support\Vouchers;
use Closure;
use Illuminate\Http\RedirectResponse;

/** M57.04 A refusal goes back to the form, at the field it is about. Added by hand (batch 35). */
trait RefusesPoultry
{
    /** Fields of LivestockBooks as the forms of a poultry farm call them. */
    private const FIELDS = ['lines.0.heads' => 'heads', 'lines.0.qty' => 'count', 'lines.0.amount' => 'rate', 'lines' => 'count', 'unit' => 'of', 'batch' => 'of'];

    /** @param Closure(): RedirectResponse $do */
    private function doing(Closure $do): RedirectResponse
    {
        try {
            return $do();
        } catch (PoultryException|LivestockBooksException|LivestockException $e) {
            return back()->withInput()->withErrors([self::FIELDS[$e->field] ?? $e->field => $e->userMessage()])->with('error', $e->userMessage());
        } catch (\Throwable $e) {
            $message = Vouchers::message($e);

            if ($message === null) {
                throw $e;
            }

            return back()->withInput()->with('error', $message);
        }
    }
}
