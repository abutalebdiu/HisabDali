<?php

namespace App\Modules\LaundryOrders\Controllers;

use App\Modules\LaundryBills\Support\BillException;
use App\Modules\LaundryOrders\Support\OrderException;
use App\Modules\LaundryPrices\Support\LaundryException;
use App\Modules\Pos\Support\PosException;
use App\Modules\Sales\Support\SalesException;
use App\Modules\Sales\Support\SalesForms;
use Closure;
use Illuminate\Http\RedirectResponse;

/** M43.01 A refusal goes back to the form with its words, at the box it is about and on top. Added by hand (batch 27). */
trait SaysNo
{
    /** @param Closure(): RedirectResponse $do */
    protected function trying(Closure $do): RedirectResponse
    {
        try {
            return $do();
        } catch (OrderException|LaundryException|BillException|SalesException $e) {
            [$field, $words] = [$e->field, $e->userMessage()];
        } catch (PosException $e) {
            [$field, $words] = [$e->field(), $e->userMessage()];
        } catch (\Throwable $e) {
            return SalesForms::refused($e);
        }

        $field = ['bill_discount_value' => 'discount_value', 'items' => 'lines', 'payments' => 'paid', 'party_id' => 'name'][$field] ?? $field;

        return back()->withInput()->withErrors([$field => $words])->with('error', $words);
    }
}
