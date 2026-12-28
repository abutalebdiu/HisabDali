<?php

namespace App\Modules\SchoolOrders\Controllers;

use App\Modules\Challans\Support\ChallanException;
use App\Modules\Quotations\Support\QuotationException;
use App\Modules\Reports\Support\ReportAccess;
use App\Modules\Reports\Support\ReportRegistry;
use App\Modules\Sales\Support\SalesForms;
use App\Modules\SchoolOrders\Support\SchoolException;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Back to the form with the words of a refusal, those of orders, challans, sales and stock too. Added by hand (batch 39). */
trait RefusesSchool
{
    private function doing(Closure $do): RedirectResponse
    {
        try {
            return $do();
        } catch (SchoolException|QuotationException|ChallanException $e) {
            return back()->withInput()->withErrors([$e->field => $e->userMessage()])->with('error', $e->userMessage());
        } catch (\Throwable $e) {
            return SalesForms::refused($e);
        }
    }

    private function mayManage(): bool
    {
        return Access::allows('commerce.book_shop.school.manage');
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
