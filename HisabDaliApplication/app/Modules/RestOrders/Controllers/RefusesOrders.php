<?php

namespace App\Modules\RestOrders\Controllers;

use App\Modules\RestOrders\Support\OrderException;
use Closure;
use Illuminate\Support\Str;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;

/** Does it, or goes back to the page (and its form) with the words of what was refused. For tables, waiters, orders and the kitchen of a restaurant. Added by hand (batch 46). */
trait RefusesOrders
{
    /** @param Closure(): Response $do */
    protected function doing(Closure $do): Response
    {
        try {
            return $do();
        } catch (OrderException $e) {
            [$field, $words] = [$e->field, $e->userMessage()];
        } catch (RuntimeException $e) {
            // Food that is thrown away is written by RestWaste, with words of its own.
            method_exists($e, 'userMessage') || throw $e;
            [$field, $words] = ['form', (string) $e->userMessage()];
        }

        return back()->withInput()->withErrors([$field => $words])->with('error', $words);
    }

    protected function key(): string
    {
        return is_string(old('form_key')) ? old('form_key') : (string) Str::uuid();
    }
}
