<?php

namespace App\Modules\GarageVehicles\Controllers;

use App\Modules\GarageJobs\Support\GarageJobException;
use App\Modules\GarageVehicles\Support\GarageVehicleException;
use App\Modules\Operations\Support\OperationException;
use App\Modules\Sales\Support\SalesForms;
use App\Modules\TailorMeasures\Support\TailorException;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

/** Does it, or goes back to the page (and its form) with the words of what was refused. For the pages of the vehicles and the job cards. Added by hand (batch 47). */
trait Refuses
{
    /** @param Closure(): RedirectResponse $do */
    protected function doing(Closure $do): RedirectResponse
    {
        try {
            return $do();
        } catch (GarageVehicleException $e) {
            // The vehicle that has the number already: the form shows a link to it.
            $e->there === null || session()->flash('garage_there', (string) $e->there->getKey());
            [$field, $words] = [$e->field, $e->userMessage()];
        } catch (GarageJobException $e) {
            [$field, $words] = [$e->field, $e->userMessage()];
        } catch (TailorException $e) {
            // The customer (TailorMeasures\Support\Customers): "name" is the vehicle's own field here.
            [$field, $words] = [$e->field === 'name' ? 'owner_name' : $e->field, $e->userMessage()];
        } catch (OperationException $e) {
            [$field, $words] = ['form', $e->text()];
        } catch (ValidationException|HttpExceptionInterface $e) {
            throw $e;
        } catch (Throwable $e) {
            return SalesForms::refused($e);
        }

        return back()->withInput()->withErrors([$field => $words])->with('error', $words);
    }
}
