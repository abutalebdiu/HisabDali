<?php

namespace App\Modules\GarageBills\Controllers;

use App\Modules\Operations\Support\OperationException;
use App\Modules\Sales\Support\SalesException;
use App\Modules\Sales\Support\SalesForms;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

/** Does it, or goes back to the page (and its form) with the words of what was refused: by a bill, a job card, a mechanic or a warranty. Added by hand (batch 47). */
trait RefusesGarage
{
    /** @param Closure(): RedirectResponse $do */
    protected function doing(Closure $do): RedirectResponse
    {
        try {
            return $do();
        } catch (ValidationException|HttpExceptionInterface $e) {
            throw $e;
        } catch (OperationException $e) {
            [$field, $words] = ['form', $e->text()];
        } catch (Throwable $e) {
            // The exceptions of the garage modules and of a sale speak for themselves; what is none of ours is thrown on.
            if (! $e instanceof SalesException && ! str_starts_with($e::class, 'App\Modules\Garage')) {
                return SalesForms::refused($e);
            }

            [$field, $words] = [$e->field ?? 'form', $e->userMessage()];
        }

        $field = ['bill_discount_value' => 'discount_value', 'payments' => 'paid', 'agreed' => 'yes_how', 'how' => 'yes_how'][$field] ?? $field;

        return back()->withInput()->withErrors([$field => $words])->with('error', $words);
    }
}
