<?php

namespace App\Modules\PoultryFlocks\Controllers;

use App\Models\Business;
use App\Modules\CarePlans\Support\CareException;
use App\Modules\Livestock\Support\LivestockException;
use App\Modules\LivestockBooks\Support\LivestockBooksException;
use App\Modules\Lots\Support\LotException;
use App\Modules\Operations\Support\OperationException;
use App\Modules\PoultryFlocks\Support\PoultryException;
use App\Modules\Vouchers\Support\Vouchers;
use App\Support\Access\CurrentBusiness;
use Closure;
use Illuminate\Http\RedirectResponse;

/** M57 What the pages of a poultry farm share: a refusal goes back to the form, at the field it is about. Added by hand (batch 35). */
trait PoultryPages
{
    /** @param array<string, string> $fields field of the engine => field of this form */
    private function doing(Closure $do, array $fields = []): RedirectResponse
    {
        try {
            return $do();
        } catch (PoultryException|LivestockException|LivestockBooksException|CareException $e) {
            return back()->withInput()->withErrors([$fields[$e->field] ?? $e->field => $e->userMessage()])->with('error', $e->userMessage());
        } catch (LotException $e) {
            return back()->withInput()->with('error', $e->userMessage());
        } catch (OperationException $e) {
            return back()->withInput()->with('error', $e->text());
        } catch (\Throwable $e) {
            $message = Vouchers::message($e);

            if ($message === null) {
                throw $e;
            }

            return back()->withInput()->with('error', $message);
        }
    }

    private function business(): Business
    {
        return CurrentBusiness::get();
    }
}
