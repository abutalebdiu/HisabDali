<?php

namespace App\Modules\TailorMeasures\Controllers;

use App\Modules\Operations\Support\OperationException;
use App\Modules\Sales\Support\SalesException;
use App\Modules\Sales\Support\SalesForms;
use App\Modules\TailorMeasures\Support\TailorException;
use App\Modules\TailorMeasures\Support\TypedFigures;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

/** Does it, or goes back to the page (and its form) with the words of what was refused. For all pages of the tailor. Added by hand (batch 37). */
trait Refuses
{
    /** @param Closure(): RedirectResponse $do */
    protected function doing(Closure $do): RedirectResponse
    {
        try {
            return $do();
        } catch (TailorException|SalesException $e) {
            [$field, $words] = [$e->field, $e->userMessage()];
        } catch (OperationException $e) {
            [$field, $words] = ['form', $e->text()];
        } catch (ValidationException|HttpExceptionInterface $e) {
            throw $e;
        } catch (Throwable $e) {
            TypedFigures::seal(request());

            return SalesForms::refused($e);
        }

        $field = ['bill_discount_value' => 'discount_value', 'items' => 'lines', 'payments' => 'paid'][$field] ?? $field;

        // Measurements lie in the session only sealed.
        TypedFigures::seal(request());

        return back()->withInput()->withErrors([$field => $words])->with('error', $words);
    }
}
