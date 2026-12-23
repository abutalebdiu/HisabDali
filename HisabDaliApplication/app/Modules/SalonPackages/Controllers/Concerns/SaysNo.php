<?php

namespace App\Modules\SalonPackages\Controllers\Concerns;

use App\Modules\Appointments\Support\AppointmentException;
use App\Modules\Pos\Support\PosException;
use App\Modules\Sales\Support\SalesForms;
use App\Modules\SalonBills\Support\BillException;
use App\Modules\SalonPackages\Support\PlanException;
use Closure;
use Illuminate\Http\RedirectResponse;

/** M42.03 A refusal goes back to the form with its words, at the box it is about and on top. Added by hand (batch 26). */
trait SaysNo
{
    /** @param Closure(): RedirectResponse $do @param array<string, string> $boxes other names of boxes on this page */
    protected function trying(Closure $do, array $boxes = []): RedirectResponse
    {
        try {
            return $do();
        } catch (PlanException|BillException $e) {
            [$field, $words] = [$e->field, $e->userMessage()];
        } catch (PosException $e) {
            [$field, $words] = [$e->field(), $e->userMessage()];
        } catch (AppointmentException $e) {
            [$field, $words] = ['appointment_id', $e->userMessage()];
        } catch (\Throwable $e) {
            return SalesForms::refused($e);
        }

        $field = $boxes[$field] ?? $field;

        return back()->withInput()->withErrors([$field => $words])->with('error', $words);
    }
}
