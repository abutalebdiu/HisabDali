<?php

namespace App\Modules\LaundryWork\Controllers;

use App\Modules\LaundryBills\Support\BillException;
use App\Modules\LaundryOrders\Support\OrderException;
use App\Modules\LaundryTrips\Support\TripException;
use App\Modules\LaundryWork\Support\WorkException;
use App\Modules\Operations\Support\OperationException;
use App\Modules\Pos\Support\PosException;
use App\Modules\Sales\Support\SalesForms;
use App\Modules\SalonPackages\Support\PlanException;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

/** Does it, or goes back to the page (and its form) with the words of what was refused. Also for LaundryTrips. Added by hand (batch 27). */
trait Refuses
{
    /** @param Closure(): RedirectResponse $do */
    protected function doing(Closure $do, ?string $back = null): RedirectResponse
    {
        try {
            return $do();
        } catch (WorkException|TripException|OrderException|BillException|PlanException $e) {
            [$field, $words] = [$e->field, $e->userMessage()];
        } catch (PosException $e) {
            [$field, $words] = [$e->field(), $e->userMessage()];
        } catch (OperationException $e) {
            [$field, $words] = ['work', $e->text()];
        } catch (ValidationException|HttpExceptionInterface $e) {
            throw $e;
        } catch (Throwable $e) {
            $to = SalesForms::refused($e);

            return $back === null ? $to : $to->setTargetUrl($back);
        }

        return ($back === null ? back() : redirect()->to($back))->withInput()->withErrors([$field => $words])->with('error', $words);
    }
}
