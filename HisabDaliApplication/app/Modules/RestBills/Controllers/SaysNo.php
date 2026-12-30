<?php

namespace App\Modules\RestBills\Controllers;

use App\Modules\Pos\Support\PosException;
use App\Modules\RestBills\Support\BillException;
use App\Modules\RestOrders\Support\OrderException;
use App\Modules\Sales\Support\SalesException;
use App\Modules\Sales\Support\SalesForms;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

/** M82.05 A refusal goes back to the form with its words, at the box it is about and on top. Added by hand (batch 46). */
trait SaysNo
{
    /** Boxes of the counter as this page calls them. */
    private const BOXES = ['bill_discount_value' => 'less_value', 'items' => 'lines'];

    /** @param Closure(): (RedirectResponse|View) $do */
    protected function trying(Closure $do): RedirectResponse|View
    {
        try {
            return $do();
        } catch (BillException|OrderException|SalesException $e) {
            [$field, $words] = [$e->field, $e->userMessage()];
        } catch (PosException $e) {
            [$field, $words] = [$e->field(), $e->userMessage()];
        } catch (\Throwable $e) {
            return SalesForms::refused($e);
        }

        return back()->withInput()->withErrors([self::BOXES[$field] ?? $field => $words])->with('error', $words);
    }
}
