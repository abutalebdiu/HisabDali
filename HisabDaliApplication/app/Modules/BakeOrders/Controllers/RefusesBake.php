<?php

namespace App\Modules\BakeOrders\Controllers;

use App\Modules\BakeOrders\Support\BakeOrderException;
use App\Modules\BakeSupplies\Support\SupplyException;
use App\Modules\Quotations\Support\QuotationException;
use App\Modules\Reports\Support\ReportAccess;
use App\Modules\Reports\Support\ReportRegistry;
use App\Modules\Sales\Support\SalesForms;
use App\Support\Access\CurrentBusiness;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Back to the form with the words of a refusal, those of orders, sales and stock too. Added by hand (batch 40). */
trait RefusesBake
{
    private function doing(Closure $do): RedirectResponse
    {
        try {
            return $do();
        } catch (BakeOrderException|SupplyException|QuotationException $e) {
            return back()->withInput()->withErrors([$e->field => $e->userMessage()])->with('error', $e->userMessage());
        } catch (\Throwable $e) {
            return SalesForms::refused($e);
        }
    }

    /** @return list<string> */
    private function formats(string $key, Request $request): array
    {
        return ReportAccess::exportFormats(CurrentBusiness::get(), $request->user(), ReportRegistry::find($key));
    }

    /** What the address asks to have as a file; "" when it is only a page. */
    private function export(Request $request): string
    {
        return is_string($request->query('export')) ? $request->query('export') : '';
    }
}
