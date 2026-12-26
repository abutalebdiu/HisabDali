<?php

namespace App\Modules\Repairs\Controllers;

use App\Modules\Operations\Support\OperationException;
use App\Modules\Repairs\Support\RepairException;
use App\Modules\Sales\Support\SalesException;
use App\Modules\Sales\Support\SalesForms;
use App\Modules\TailorMeasures\Support\TailorException;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

/** Does it, or goes back to the page (and its form) with the words of what was refused. For all pages of a repair. Added by hand (batch 38). */
trait Refuses
{
    /** @param Closure(): RedirectResponse $do */
    protected function doing(Closure $do): RedirectResponse
    {
        try {
            return $do();
        } catch (RepairException|TailorException|SalesException $e) {
            // TailorException: the customer (TailorMeasures\Support\Customers).
            [$field, $words] = [$e->field, $e->userMessage()];
        } catch (OperationException $e) {
            [$field, $words] = ['form', $e->text()];
        } catch (ValidationException|HttpExceptionInterface $e) {
            throw $e;
        } catch (Throwable $e) {
            return SalesForms::refused($e);
        }

        $field = ['bill_discount_value' => 'discount_value', 'items' => 'work', 'payments' => 'paid'][$field] ?? $field;

        return back()->withInput()->withErrors([$field => $words])->with('error', $words);
    }
}
